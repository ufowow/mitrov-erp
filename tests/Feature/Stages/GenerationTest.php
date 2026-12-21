<?php

namespace Tests\Feature\Stages;

use App\Models\AuditLog;
use App\Models\Operation;
use App\Models\OrderStage;
use App\Models\Product;
use App\Models\ProductLine;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkCenter;
use App\Services\StageGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The stages are generated from the plan snapshot (stage 10, design §2,
 * criteria 1, 2, 3 and 12): the operation lines with a center and a norm are
 * grouped by the center, an accepted order is not moved by the tech card,
 * the started stages survive the recalculation.
 */
class GenerationTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    /** Criterion 1: 0.05 min per cm of cut × 340 cm = 17 minutes of the stage. */
    public function test_the_laser_norm_of_the_preset_gives_the_stage_minutes(): void
    {
        [$owner, $tenant] = $this->workspaceWithPreset();
        $product = $tenant->products()->sole();

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $item = $order->items()->sole();

        $stages = $item->stages()->orderBy('position')->get();

        // The «Работа» hours have no center: two operations — two stages.
        $this->assertSame(2, $stages->count());

        $laser = $stages->firstWhere('name', 'Лазер');

        $this->assertSame(17, $laser->planned_minutes);
        $this->assertSame(1, $laser->position); // the first line of the group
        $this->assertSame(OrderStage::STATUS_WAITING, $laser->status);
        $this->assertSame($order->id, $laser->order_id);

        $this->assertSame(20, $stages->last()->planned_minutes);
        $this->assertSame(2, $stages->last()->position);

        // The preview of the same snapshot gives the same numbers and saves
        // nothing: 17 and 20 minutes, nothing else on the shop floor.
        $preview = app(StageGenerationService::class)->forItem($item);

        $this->assertSame([17, 20], array_map(fn (OrderStage $stage) => $stage->planned_minutes, $preview));
        $this->assertFalse($preview[0]->exists);
    }

    /** Criterion 2: the operations of one center are summed into one stage. */
    public function test_two_operations_of_one_center_make_one_stage(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $center = $this->center($tenant, 'Сварка');
        $product = $this->product($tenant, [
            [$this->operation($tenant, $center, 'Сварка каркаса', 30), 1],
            [$this->operation($tenant, $center, 'Сварка двери', 20), 2],
        ]);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);

        $stage = $order->items()->sole()->stages()->sole();

        $this->assertSame($center->id, $stage->work_center_id);
        $this->assertSame('Сварка', $stage->name);
        $this->assertSame(70, $stage->planned_minutes); // 30 + 2 × 20
    }

    /** The planned minutes follow the qty of the position: 0.05 × 340 × 2 = 34. */
    public function test_planned_minutes_scale_with_the_qty_of_the_position(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $product = $this->product($tenant, [
            [$this->operation($tenant, $this->center($tenant, 'Лазер'), 'Резка', 0.05, 'см'), 340],
        ]);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 2]]);

        $this->assertSame(34, $order->items()->sole()->stages()->sole()->planned_minutes);
    }

    /** A line without a center or without a norm gives no minutes at all. */
    public function test_lines_without_a_center_or_a_norm_make_no_stage(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $product = $this->product($tenant, [
            // The hours of work without a section…
            [$this->operation($tenant, null, 'Работа сторонняя', null), 2],
            // …and the section without a norm (the review of T2: no stage).
            [$this->operation($tenant, $this->center($tenant, 'Сварка'), 'Сварка каркаса', null), 1],
        ]);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);

        $this->assertSame(0, $order->items()->sole()->stages()->count());
        // Nothing generated — nothing written into the journal.
        $this->assertSame(0, AuditLog::query()->where('action', 'order.stages_regenerated')->count());
    }

    /** The legacy workspace: the products without centers — no stages, as before. */
    public function test_orders_of_products_without_centers_have_no_stages(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);
        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 3]]);

        $this->assertSame(0, $order->items()->sole()->stages()->count());

        // The recalculation of such an order does not invent the stages.
        $this->actAsMember($owner, $tenant)->postJson("/orders/{$order->id}/recalc-plan")->assertOk();
        $this->assertSame(0, $order->items()->sole()->stages()->count());
    }

    /** Criterion 3: the tech card edited later moves an accepted order only by hand. */
    public function test_rebuilt_recreates_the_stages_by_the_new_norms(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $welding = $this->operation($tenant, $this->center($tenant, 'Сварка'), 'Сварка каркаса', 30);
        $product = $this->product($tenant, [[$welding, 2]]);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $stage = $order->items()->sole()->stages()->sole();
        $this->assertSame(60, $stage->planned_minutes);

        // The norm of the tech card changed after the acceptance: the stage
        // of the order stays by the snapshot (rule 1 of the plan).
        $welding->update(['minutes_per_unit' => 99]);
        $this->assertSame(60, $stage->fresh()->planned_minutes);

        // …the recalculation rebuilds it: 99 × 2 = 198 minutes.
        $this->actAsMember($owner, $tenant)->postJson("/orders/{$order->id}/recalc-plan")->assertOk();

        $rebuilt = $order->items()->sole()->stages()->sole();

        $this->assertSame(198, $rebuilt->planned_minutes);
        $this->assertNotSame($stage->id, $rebuilt->id); // the old stage is gone
        $this->assertSame('rebuilt', $this->lastStageAudit()->diff['mode']);
    }

    /**
     * Criterion 12: a partially started position loses only the waiting stages
     * — the started one is kept, the disappeared center is gone, the new one
     * arrives.
     */
    public function test_partial_keeps_the_started_stage_and_rebuilds_the_waiting(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $weld = $this->center($tenant, 'Сварка');
        $paint = $this->center($tenant, 'Покраска');
        $fitting = $this->center($tenant, 'Сборка');
        $polish = $this->center($tenant, 'Шлифовка');

        $welding = $this->operation($tenant, $weld, 'Сварка каркаса', 30);
        $painting = $this->operation($tenant, $paint, 'Порошковая покраска', 20);
        $assembly = $this->operation($tenant, $fitting, 'Примерка', 10);
        $product = $this->product($tenant, [[$welding, 1], [$painting, 1], [$assembly, 1]]);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $item = $order->items()->sole();

        $stages = $item->stages()->get()->keyBy('name');
        $started = $stages['Сварка'];

        // The stage taken into work by hand (the lifecycle is task 5).
        $started->update([
            'status' => OrderStage::STATUS_IN_PROGRESS,
            'started_at' => now(),
            'assignee_id' => $owner->id,
        ]);

        // The section leaves the workshop, the norms move, a new operation of
        // a new center joins the tech card.
        $fitting->delete();
        $welding->update(['minutes_per_unit' => 60]);
        $painting->update(['minutes_per_unit' => 40]);
        $grinding = $this->operation($tenant, $polish, 'Шлифовка', 5);
        $product->lines()->create([
            'line_type' => ProductLine::TYPE_OPERATION,
            'operation_id' => $grinding->id,
            'qty' => 1,
            'position' => 3,
        ]);

        $this->actAsMember($owner, $tenant)->postJson("/orders/{$order->id}/recalc-plan")->assertOk();

        $fresh = $item->stages()->get()->keyBy('name');

        // The started stage: the same row, the old plan, the assignee in place.
        $this->assertSame($started->id, $fresh['Сварка']->id);
        $this->assertSame(OrderStage::STATUS_IN_PROGRESS, $fresh['Сварка']->status);
        $this->assertSame(30, $fresh['Сварка']->planned_minutes);
        $this->assertSame($owner->id, $fresh['Сварка']->assignee_id);

        // The waiting stage is rebuilt by the new norm — a new row.
        $this->assertSame(40, $fresh['Покраска']->planned_minutes);
        $this->assertNotSame($stages['Покраска']->id, $fresh['Покраска']->id);

        // The disappeared center lost its stage, the new center arrived.
        $this->assertFalse($fresh->has('Сборка'));
        $this->assertSame(5, $fresh['Шлифовка']->planned_minutes);

        $audit = $this->lastStageAudit();

        $this->assertSame('partial', $audit->diff['mode']);
        $this->assertSame(['Покраска', 'Шлифовка'], $audit->diff['work_centers']);
        // The gone center is not «unknown»: the fresh snapshot has already
        // lost the center of its line — the group is not dangling, it is gone.
        $this->assertSame(0, $audit->diff['skipped_unknown_centers']);
    }

    /**
     * A center with a kept (not waiting) stage gets no second stage: the
     * unique (order, item, work center) holds on the partial rebuild.
     */
    public function test_partial_does_not_duplicate_the_center_of_a_kept_stage(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $welding = $this->operation($tenant, $this->center($tenant, 'Сварка'), 'Сварка каркаса', 30);
        $product = $this->product($tenant, [[$welding, 1]]);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $item = $order->items()->sole();
        $stage = $item->stages()->sole();
        $stage->update(['status' => OrderStage::STATUS_DONE, 'actual_minutes' => 25]);

        $this->actAsMember($owner, $tenant)->postJson("/orders/{$order->id}/recalc-plan")->assertOk();

        $kept = $item->stages()->get();

        $this->assertSame(1, $kept->count());
        $this->assertSame($stage->id, $kept->sole()->id);
        $this->assertSame(OrderStage::STATUS_DONE, $kept->sole()->status);
        $this->assertSame('partial', $this->lastStageAudit()->diff['mode']);
        $this->assertSame([], $this->lastStageAudit()->diff['work_centers']);
    }

    /**
     * The manually added stage of a center outside the tech card (a delivery,
     * say) also makes the rebuild partial — and survives it.
     */
    public function test_a_manually_added_stage_makes_the_rebuild_partial(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $weld = $this->center($tenant, 'Сварка');
        $delivery = $this->center($tenant, 'Доставка');
        $welding = $this->operation($tenant, $weld, 'Сварка каркаса', 30);
        $product = $this->product($tenant, [[$welding, 1]]);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $item = $order->items()->sole();

        $extra = OrderStage::factory()->forItem($item)->forCenter($delivery)->create([
            'status' => OrderStage::STATUS_SKIPPED,
            'position' => 1,
        ]);

        $welding->update(['minutes_per_unit' => 45]);

        $this->actAsMember($owner, $tenant)->postJson("/orders/{$order->id}/recalc-plan")->assertOk();

        $fresh = $item->stages()->get()->keyBy('name');

        // The manual stage is kept: it does not come from the snapshot.
        $this->assertSame($extra->id, $fresh['Доставка']->id);
        $this->assertSame(OrderStage::STATUS_SKIPPED, $fresh['Доставка']->status);
        // The stage of the tech card is rebuilt by the new norm.
        $this->assertSame(45, $fresh['Сварка']->planned_minutes);
        $this->assertSame('partial', $this->lastStageAudit()->diff['mode']);
        $this->assertSame(['Сварка'], $this->lastStageAudit()->diff['work_centers']);
    }

    /**
     * The center deleted after the acceptance: the group of the frozen
     * snapshot is skipped, the number goes into the audit of the regeneration
     * (the review of T2 — never a stage with a dangling id).
     */
    public function test_a_center_deleted_after_the_creation_is_skipped_and_audited(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $weld = $this->center($tenant, 'Сварка');
        $fitting = $this->center($tenant, 'Сборка');
        $product = $this->product($tenant, [
            [$this->operation($tenant, $weld, 'Сварка каркаса', 30), 1],
            [$this->operation($tenant, $fitting, 'Примерка', 10), 1],
        ]);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $item = $order->items()->sole();
        $this->assertSame(2, $item->stages()->count());

        // The screen refuses to delete a center with stages (the review of T2),
        // so the row is removed directly — the cleanup of the workshop. The
        // snapshot in the hands of the regeneration still names the gone center.
        $fitting->delete();

        $this->setTenantContext($owner, $tenant);

        $this->assertSame('rebuilt', app(StageGenerationService::class)->regenerate($item));

        $stage = $item->stages()->sole();

        $this->assertSame($weld->id, $stage->work_center_id);

        $audit = $this->lastStageAudit();

        $this->assertSame('order', $audit->entity);
        $this->assertSame($order->id, $audit->entity_id);
        $this->assertSame($owner->id, $audit->user_id);
        $this->assertSame('rebuilt', $audit->diff['mode']);
        $this->assertSame(1, $audit->diff['skipped_unknown_centers']);
        $this->assertSame(['Сварка'], $audit->diff['work_centers']);
    }

    /**
     * The dangling center is logged even when it is the only change: the
     * counter exists for the case when the whole snapshot points to the gone
     * centers (the review of T4) — a silent regeneration hides the problem.
     */
    public function test_a_regeneration_of_only_dangling_centers_is_audited(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $weld = $this->center($tenant, 'Сварка');
        $fitting = $this->center($tenant, 'Сборка');
        $product = $this->product($tenant, [
            [$this->operation($tenant, $weld, 'Сварка каркаса', 30), 1],
            [$this->operation($tenant, $fitting, 'Примерка', 10), 1],
        ]);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $item = $order->items()->sole();

        $weld->delete();
        $fitting->delete();

        $this->setTenantContext($owner, $tenant);

        $this->assertSame('rebuilt', app(StageGenerationService::class)->regenerate($item));

        $this->assertSame(0, $item->stages()->count());

        $audit = $this->lastStageAudit();

        $this->assertSame(2, $audit->diff['skipped_unknown_centers']);
        $this->assertSame([], $audit->diff['work_centers']);
    }

    /**
     * The workspace of the metalworking preset (spec §7): the owner with his
     * membership and the samples of the industry — the centers and the «Стол».
     *
     * @return array{0: User, 1: Tenant}
     */
    protected function workspaceWithPreset(string $name = 'Цех', string $preset = 'metalworking'): array
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/tenants', ['name' => $name, 'industry_preset' => $preset])
            ->assertRedirect();

        return [$user, Tenant::query()->where('name', $name)->sole()];
    }

    protected function center(Tenant $tenant, string $name): WorkCenter
    {
        return WorkCenter::query()->create(['tenant_id' => $tenant->id, 'name' => $name]);
    }

    /**
     * An operation of the tech card, routed to the center with the norm; the
     * nulls give the operation of the legacy kind — without a stage.
     */
    protected function operation(Tenant $tenant, ?WorkCenter $center, string $name, ?float $minutes, string $unit = 'шт'): Operation
    {
        return $tenant->operations()->create([
            'name' => $name,
            'unit' => $unit,
            'price' => 50000,
            'kind' => Operation::KIND_INTERNAL,
            'is_active' => true,
            'work_center_id' => $center?->id,
            'minutes_per_unit' => $minutes,
        ]);
    }

    /**
     * The product with the given operations: [operation, qty] pairs, one line
     * each, the positions in the order given.
     *
     * @param  list<array{0: Operation, 1: float}>  $lines
     */
    protected function product(Tenant $tenant, array $lines): Product
    {
        $product = Product::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Стол',
            'markup_percent' => 0,
        ]);

        foreach ($lines as $position => [$operation, $qty]) {
            $product->lines()->create([
                'line_type' => ProductLine::TYPE_OPERATION,
                'operation_id' => $operation->id,
                'qty' => $qty,
                'position' => $position,
            ]);
        }

        return $product;
    }

    /** The last entry of the regeneration (the creation wrote its own one). */
    protected function lastStageAudit(): AuditLog
    {
        return AuditLog::query()
            ->where('action', 'order.stages_regenerated')
            ->orderByDesc('id')
            ->firstOrFail();
    }
}
