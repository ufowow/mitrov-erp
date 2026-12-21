<?php

namespace Tests\Feature\Stages;

use App\Models\AuditLog;
use App\Models\Material;
use App\Models\Membership;
use App\Models\Order;
use App\Models\OrderCostFact;
use App\Models\OrderItem;
use App\Models\OrderStage;
use App\Models\OrderStatus;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Services\StageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesStages;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The lifecycle of a stage (stage 10, design §3, criteria 4, 5 and 6): the
 * first start moves the order and writes off the materials, the completion
 * records the facts of the snapshot capped at three plans, the strict order
 * of the positions, the reopen gives the minutes and the facts back.
 */
class LifecycleTest extends TestCase
{
    use CreatesOrders, CreatesStages, CreatesWorkspace, RefreshDatabase;

    /** Criterion 5: the first start moves the order into «В работе» — the triggers fire. */
    public function test_the_first_start_moves_the_order_and_writes_off_the_materials(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$order, $item, $weld, $paint] = $this->routedOrder($owner, $tenant);
        $this->assertSame('new', $order->status->key);

        $this->actAsMember($owner, $tenant)->postJson("/stages/{$weld->id}/start")->assertOk();

        $order->refresh();
        $weld->refresh();

        $this->assertSame('in_progress', $order->status->key); // auto_on_first_stage_start
        $this->assertSame(OrderStage::STATUS_IN_PROGRESS, $weld->status);
        $this->assertNotNull($weld->started_at);
        // The taker of a free stage becomes its assignee (take = start to self).
        $this->assertSame($owner->id, $weld->assignee_id);

        // The write-off trigger of «В работе»: the material is written off…
        $this->assertSame(1, StockMovement::query()->count());
        // …the hours of work are in the fact, the routed operations are not (D4):
        // their facts come with the completion of the stage.
        $this->assertSame(1, OrderCostFact::query()->count());
        $this->assertSame('Работа', OrderCostFact::query()->sole()->name);
        $this->assertSame(0, OrderCostFact::query()->where('source', OrderCostFact::SOURCE_STAGE)->count());

        // The other stage of the position is untouched.
        $this->assertSame(OrderStage::STATUS_WAITING, $paint->fresh()->status);

        $started = $this->lastAudit('stage.started');

        $this->assertSame('order_stage', $started->entity);
        $this->assertSame($weld->id, $started->entity_id);
        $this->assertSame($owner->id, $started->user_id);
        $this->assertSame($order->id, $started->diff['order_id']);
        $this->assertSame($item->id, $started->diff['item_id']);
        $this->assertSame('Сварка', $started->diff['name']);
        $this->assertSame('in_progress', $started->diff['status']);
    }

    /** Criterion 5/6: the facts of the snapshot, and «Готов» when everything is closed. */
    public function test_complete_records_the_facts_of_the_snapshot_and_finishes_the_order(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$order, $item, $weld, $paint] = $this->routedOrder($owner, $tenant);

        $actor = $this->actAsMember($owner, $tenant);
        $actor->postJson("/stages/{$weld->id}/start")->assertOk();

        // Half of the planned minutes: half of the line qty of the snapshot.
        $weld->update(['started_at' => now()->subMinutes(30)]);

        $actor->postJson("/stages/{$weld->id}/complete", ['note' => 'Каркас сварен'])->assertOk();

        $weld->refresh();

        $this->assertSame(OrderStage::STATUS_DONE, $weld->status);
        $this->assertSame(30, $weld->actual_minutes);
        $this->assertSame('timer', $weld->actual_source);
        $this->assertNotNull($weld->finished_at);
        $this->assertSame('Каркас сварен', $weld->note);

        // The price and the unit of the snapshot of the order, not the live operation.
        $fact = OrderCostFact::query()->where('source', OrderCostFact::SOURCE_STAGE)->sole();

        $this->assertSame('Сварка каркаса', $fact->name);
        $this->assertSame('шт', $fact->unit);
        $this->assertSame(1.0, (float) $fact->qty); // 1 × 2 шт × (30 из 60 мин) = 1 шт
        $this->assertSame(50000, $fact->unit_price);
        $this->assertSame(50000, $fact->amount);
        $this->assertSame($item->id, $fact->order_item_id);
        $this->assertSame($owner->id, $fact->recorded_by);

        // The painting is still waiting — the order is not «Готов» yet.
        $this->assertSame('in_progress', $order->fresh()->status->key);

        $actor->postJson("/stages/{$paint->id}/start")->assertOk();
        $actor->postJson("/stages/{$paint->id}/complete")->assertOk();

        // Every stage done/skipped — the order moves to the status with the flag.
        $this->assertSame('ready', $order->fresh()->status->key);
        $this->assertSame(2, AuditLog::query()->where('action', 'stage.completed')->count());
    }

    /** Criterion 6: the actual never goes over the three plans (the forgotten stage). */
    public function test_the_actual_is_capped_at_three_plans(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld] = $this->routedOrder($owner, $tenant);

        $actor = $this->actAsMember($owner, $tenant);
        $actor->postJson("/stages/{$weld->id}/start")->assertOk();

        // Five hours against the plan of 60 minutes: the cap is 3 × 60 = 180.
        $weld->update(['started_at' => now()->subHours(5)]);

        $actor->postJson("/stages/{$weld->id}/complete")->assertOk();

        $weld->refresh();

        $this->assertSame(180, $weld->actual_minutes);
        // 1 × 2 шт × (180 из 60 мин) = 6 шт — три плана, по три раза на строку.
        $this->assertSame(6.0, (float) OrderCostFact::query()->where('source', OrderCostFact::SOURCE_STAGE)->sole()->qty);
    }

    /** The skip writes the facts by the planned minutes (design §3): the cost of the position must not sink. */
    public function test_skip_writes_the_facts_by_the_planned_minutes(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$order, , $weld] = $this->weldedOrder($owner, $tenant);

        $actor = $this->actAsMember($owner, $tenant);
        $actor->postJson("/stages/{$weld->id}/start")->assertOk();
        $this->assertSame(1, StockMovement::query()->count());

        $actor->postJson("/stages/{$weld->id}/skip", ['note' => 'Каркас пришёл вареным'])->assertOk();

        $weld->refresh();

        $this->assertSame(OrderStage::STATUS_SKIPPED, $weld->status);
        $this->assertNotNull($weld->finished_at);
        $this->assertSame('Каркас пришёл вареным', $weld->note);
        // The measured time is not written: the stage was not worked on.
        $this->assertNull($weld->actual_minutes);
        // The fact goes by the plan: the line of 2 шт in full (design §3).
        $fact = OrderCostFact::query()->where('source', OrderCostFact::SOURCE_STAGE)->sole();
        $this->assertSame(2.0, (float) $fact->qty);
        $this->assertSame($order->id, $fact->order_id);
        // The material stays written off once.
        $this->assertSame(1, StockMovement::query()->count());

        // The only stage of the order is closed — the order goes to «Готов».
        $this->assertSame('ready', $order->fresh()->status->key);

        $this->assertSame('skipped', $this->lastAudit('stage.skipped')->diff['status']);
    }

    /** The skip works from the waiting stage too: the facts go by the plan, no start needed. */
    public function test_a_waiting_stage_is_skipped_with_the_planned_facts(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$order, , $weld] = $this->weldedOrder($owner, $tenant);

        $this->actAsMember($owner, $tenant)
            ->postJson("/stages/{$weld->id}/skip")->assertOk();

        $this->assertSame(OrderStage::STATUS_SKIPPED, $weld->fresh()->status);
        $this->assertNull($weld->fresh()->started_at);
        // The line of 2 шт in full, even though nobody took the stage.
        $this->assertSame(2.0, (float) OrderCostFact::query()->where('source', OrderCostFact::SOURCE_STAGE)->sole()->qty);
        // The first exit moves the order through «В работе»: the materials go
        // off the stock even in the all-skipped flow (the review of T5).
        $this->assertSame(1, StockMovement::query()->count());
        $this->assertSame('ready', $order->fresh()->status->key);
    }

    /**
     * The stage put into work by hand (no started_at): the completion takes
     * the plan instead of the measurement — the accepted work is never left
     * without the facts (the review of T5).
     */
    public function test_the_completion_without_the_start_takes_the_planned_minutes(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, $item, $weld] = $this->weldedOrder($owner, $tenant);

        // The route of the shop floor: the stage is in work, the moment of
        // the start is lost.
        $weld->update(['status' => OrderStage::STATUS_IN_PROGRESS]);

        $this->setTenantContext($owner, $tenant);
        app(StageService::class)->complete($weld, $owner);

        $weld->refresh();

        $this->assertSame(OrderStage::STATUS_DONE, $weld->status);
        $this->assertSame(60, $weld->actual_minutes); // the plan: 2 × 30
        $this->assertSame('manual', $weld->actual_source);
        $this->assertSame(2.0, (float) OrderCostFact::query()->where('source', OrderCostFact::SOURCE_STAGE)->sole()->qty);
    }

    /**
     * The main regression of the facts (design §3): at the planned minutes
     * the fact of every operation matches the plan line for line — the sum
     * of the facts is the planned sum of the operations of the snapshot.
     */
    public function test_the_planned_completion_reproduces_the_plan_line_for_line(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$order, $item, $weld, $paint] = $this->routedOrder($owner, $tenant);

        // The plan of the routed operations of the snapshot: 2 × 50 000 + 1 × 50 000.
        $planned = collect($item->plan_lines)
            ->filter(fn (array $line): bool => ($line['minutes_per_unit'] ?? null) !== null)
            ->sum(fn (array $line): int => (int) $line['qty'] * (int) $line['unit_price']);

        $this->assertSame(150000, $planned);

        // Both completions go by the plan: the stages in work without the
        // moment of the start (the route of the shop floor, see above).
        foreach ([$weld, $paint] as $stage) {
            $stage->update(['status' => OrderStage::STATUS_IN_PROGRESS]);
            $this->setTenantContext($owner, $tenant);
            app(StageService::class)->complete($stage, $owner);
        }

        $facts = OrderCostFact::query()->where('source', OrderCostFact::SOURCE_STAGE)->get();

        $this->assertSame(2, $facts->count());
        // The qty of every operation is its plan line in full.
        $this->assertSame(2.0, (float) $facts->firstWhere('name', 'Сварка каркаса')->qty);
        $this->assertSame(1.0, (float) $facts->firstWhere('name', 'Порошковая покраска')->qty);
        // The sum of the facts is the planned sum of the operations.
        $this->assertSame(150000, (int) $facts->sum('amount'));
        $this->assertSame($order->id, $facts->first()->order_id);
    }

    /** Criterion 6 (D5): the reopen resets the marks and takes the facts back. */
    public function test_reopen_returns_the_stage_to_waiting_and_deletes_the_facts(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$order, , $weld] = $this->weldedOrder($owner, $tenant);

        $actor = $this->actAsMember($owner, $tenant);
        $actor->postJson("/stages/{$weld->id}/start")->assertOk();
        $weld->update(['started_at' => now()->subMinutes(30)]);
        $actor->postJson("/stages/{$weld->id}/complete")->assertOk();

        $this->assertSame(1, OrderCostFact::query()->where('source', OrderCostFact::SOURCE_STAGE)->count());
        $this->assertSame('ready', $order->fresh()->status->key);

        $actor->postJson("/stages/{$weld->id}/reopen")->assertOk();

        $weld->refresh();

        $this->assertSame(OrderStage::STATUS_WAITING, $weld->status);
        $this->assertNull($weld->started_at);
        $this->assertNull($weld->finished_at);
        $this->assertNull($weld->actual_minutes);
        $this->assertNull($weld->actual_source);
        $this->assertSame(0, OrderCostFact::query()->where('source', OrderCostFact::SOURCE_STAGE)->count());

        // The completion for the second time: the fact comes back once, the
        // material is not written off again.
        $actor->postJson("/stages/{$weld->id}/start")->assertOk();
        $actor->postJson("/stages/{$weld->id}/complete")->assertOk();

        $this->assertSame(1, OrderCostFact::query()->where('source', OrderCostFact::SOURCE_STAGE)->count());
        $this->assertSame(1, StockMovement::query()->count());
        $this->assertSame('ready', $order->fresh()->status->key);
        $this->assertSame('waiting', $this->lastAudit('stage.reopened')->diff['status']);
    }

    /** The reopen works from «в работе» too: the way back is always open. */
    public function test_reopen_of_a_stage_in_work_returns_it_to_waiting(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld] = $this->weldedOrder($owner, $tenant);

        $actor = $this->actAsMember($owner, $tenant);
        $actor->postJson("/stages/{$weld->id}/start")->assertOk();
        $actor->postJson("/stages/{$weld->id}/reopen")->assertOk();

        $weld->refresh();

        $this->assertSame(OrderStage::STATUS_WAITING, $weld->status);
        $this->assertNull($weld->started_at);
        $this->assertNull($weld->assignee_id);
        // The reopen touches no write-off: the material of the start stays gone.
        $this->assertSame(1, StockMovement::query()->count());
        $this->assertSame(0, OrderCostFact::query()->where('source', OrderCostFact::SOURCE_STAGE)->count());
    }

    /** Criterion 4: the strict order — the next stage waits for the previous one. */
    public function test_strict_blocks_the_next_stage_until_the_previous_is_closed(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld, $paint] = $this->routedOrder($owner, $tenant);

        $executor = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $this->attachCenterMember($weld->workCenter, $executor);
        $this->attachCenterMember($paint->workCenter, $executor);

        $actor = $this->actAsMember($executor, $tenant);

        $actor->postJson("/stages/{$weld->id}/start")->assertOk();

        // The painting does not start while the welding is in work…
        $actor->postJson("/stages/{$paint->id}/start")
            ->assertStatus(422)
            ->assertJsonValidationErrors('stage');

        // …and does not complete (the stage went to work out of the order —
        // the strict order was off then).
        $paint->update([
            'status' => OrderStage::STATUS_IN_PROGRESS,
            'started_at' => now(),
            'assignee_id' => $executor->id,
        ]);

        $actor->postJson("/stages/{$paint->id}/complete")
            ->assertStatus(422)
            ->assertJsonValidationErrors('stage')
            ->assertJsonPath('errors.stage.0', fn (string $message): bool => str_contains($message, 'Сварка'));

        // The welding is closed — the painting completes.
        $this->actAsMember($owner, $tenant)->postJson("/stages/{$weld->id}/complete")->assertOk();
        $this->actAsMember($executor, $tenant)->postJson("/stages/{$paint->id}/complete")->assertOk();

        $this->assertSame(OrderStage::STATUS_DONE, $paint->fresh()->status);
    }

    /** Criterion 4: the manage right goes around the strict order. */
    public function test_the_manage_right_bypasses_the_strict_order(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld, $paint] = $this->routedOrder($owner, $tenant);

        $foreman = $this->memberWithRole($tenant, [
            'stages.view' => 'all',
            'stages.take' => 'all',
            'stages.complete' => 'all',
            'stages.manage' => 'all',
        ]);

        $actor = $this->actAsMember($foreman, $tenant);

        $actor->postJson("/stages/{$weld->id}/start")->assertOk();

        // Without the manage right this is a 422 (see the strict test).
        $actor->postJson("/stages/{$paint->id}/start")->assertOk();

        $this->assertSame(OrderStage::STATUS_IN_PROGRESS, $paint->fresh()->status);
    }

    /**
     * The Менеджер preset manages the stages of any center without being
     * their member: the skip, the reopen — and the strict order gives way,
     * though the preset has no take right for the start itself.
     */
    public function test_the_manager_preset_manages_the_stages_of_any_center(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld, $paint] = $this->routedOrder($owner, $tenant);

        $manager = $this->addMember($tenant, $this->roleByName($tenant, 'Менеджер'));
        $actor = $this->actAsMember($manager, $tenant);

        $actor->postJson("/stages/{$paint->id}/skip")->assertOk();

        $this->assertSame(OrderStage::STATUS_SKIPPED, $paint->fresh()->status);

        $actor->postJson("/stages/{$paint->id}/reopen")->assertOk();
        $actor->postJson("/stages/{$weld->id}/skip")->assertOk();
        $actor->postJson("/stages/{$weld->id}/reopen")->assertOk();

        $this->assertSame(OrderStage::STATUS_WAITING, $weld->fresh()->status);

        // The preset has no stages.take: the start is not for the manager…
        $actor->postJson("/stages/{$paint->id}/start")->assertForbidden();

        // …but the strict order itself is lifted by the manage right.
        $this->actAsMember($owner, $tenant)->postJson("/stages/{$weld->id}/start")->assertOk();

        $this->setTenantContext($manager, $tenant);
        app(StageService::class)->start($paint->fresh(), $manager);

        $this->assertSame(OrderStage::STATUS_IN_PROGRESS, $paint->fresh()->status);
    }

    /** The 'own' scope of the stages (D6): the member of the center, not of the order. */
    public function test_the_executor_of_another_center_is_forbidden(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld, $paint] = $this->routedOrder($owner, $tenant);

        $worker = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $this->attachCenterMember($weld->workCenter, $worker);

        $actor = $this->actAsMember($worker, $tenant);

        // The own center: the start and the completion are allowed.
        $actor->postJson("/stages/{$weld->id}/start")->assertOk();

        // The foreign center: 403 on the start and on the completion.
        $actor->postJson("/stages/{$paint->id}/start")->assertForbidden();
        $actor->postJson("/stages/{$paint->id}/complete")->assertForbidden();
    }

    /** The assignment (design §5): a membership of the own workspace only. */
    public function test_assign_sets_the_assignee_of_the_own_workspace(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld] = $this->weldedOrder($owner, $tenant);

        $worker = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $membership = Membership::query()->where('user_id', $worker->id)->sole();

        $this->actAsMember($owner, $tenant)
            ->postJson("/stages/{$weld->id}/assign", ['assignee_id' => $membership->id])
            ->assertOk();

        $this->assertSame($worker->id, $weld->fresh()->assignee_id);

        $audit = $this->lastAudit('stage.assigned');

        $this->assertSame('order_stage', $audit->entity);
        $this->assertSame($weld->id, $audit->entity_id);
        $this->assertSame($worker->id, $audit->diff['assignee_id']);

        // The membership of another workspace does not pass the validation.
        [, $otherTenant] = $this->createWorkspace();
        $foreign = Membership::query()->where('tenant_id', $otherTenant->id)->sole();

        $this->actAsMember($owner, $tenant)
            ->postJson("/stages/{$weld->id}/assign", ['assignee_id' => $foreign->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('assignee_id');

        $this->assertSame($worker->id, $weld->fresh()->assignee_id);

        // The assignment is the manager's work (stages.assign).
        $this->actAsMember($worker, $tenant)
            ->postJson("/stages/{$weld->id}/assign", ['assignee_id' => $membership->id])
            ->assertForbidden();
    }

    /** The closed stage takes nobody (design §5): the work is over. */
    public function test_a_closed_stage_takes_no_assignee(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld] = $this->weldedOrder($owner, $tenant);

        // The closed stage without an assignee: the shop floor put it into
        // work by hand (see the test of the completion above).
        $weld->update(['status' => OrderStage::STATUS_IN_PROGRESS]);
        $this->setTenantContext($owner, $tenant);
        app(StageService::class)->complete($weld, $owner);

        $worker = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $membership = Membership::query()->where('user_id', $worker->id)->sole();

        $this->actAsMember($owner, $tenant)
            ->postJson("/stages/{$weld->id}/assign", ['assignee_id' => $membership->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('stage');

        $this->assertNull($weld->fresh()->assignee_id);
        $this->assertSame(0, AuditLog::query()->where('action', 'stage.assigned')->count());
    }

    /** The stages have no tenant of their own — a foreign stage is not reachable. */
    public function test_a_stage_of_another_workspace_is_not_reachable(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld] = $this->weldedOrder($owner, $tenant);

        [$stranger, $otherTenant] = $this->createWorkspace();

        $this->actAsMember($stranger, $otherTenant)->postJson("/stages/{$weld->id}/start")->assertNotFound();
        $this->assertSame(OrderStage::STATUS_WAITING, $weld->fresh()->status);
    }

    /**
     * The executor of a foreign workspace has the 'own' gate: the center of
     * the stage is invisible to him — 403, not a 500 over a null relation
     * (the review of T5).
     */
    public function test_the_foreign_executor_gets_forbidden_not_a_server_error(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld] = $this->weldedOrder($owner, $tenant);

        [$stranger, $otherTenant] = $this->createWorkspace();
        $worker = $this->addMember($otherTenant, $this->roleByName($otherTenant, 'Исполнитель'));

        $this->actAsMember($worker, $otherTenant)
            ->postJson("/stages/{$weld->id}/start")
            ->assertForbidden();

        $this->actAsMember($worker, $otherTenant)
            ->postJson("/stages/{$weld->id}/complete")
            ->assertForbidden();

        $this->assertSame(OrderStage::STATUS_WAITING, $weld->fresh()->status);
    }

    /** «Взять себе»: a free stage goes to the taker, an assigned one does not. */
    public function test_take_puts_the_free_stage_to_the_taker(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld] = $this->weldedOrder($owner, $tenant);

        $worker = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $this->attachCenterMember($weld->workCenter, $worker);

        $this->actAsMember($worker, $tenant)->postJson("/stages/{$weld->id}/take")->assertOk();

        $weld->refresh();

        $this->assertSame(OrderStage::STATUS_IN_PROGRESS, $weld->status);
        $this->assertSame($worker->id, $weld->assignee_id);
        $this->assertSame('in_progress', $weld->order->status->key); // the first start moved the order

        // A stage of another executor is not free — 422.
        $this->actAsMember($owner, $tenant)
            ->postJson("/stages/{$weld->id}/take")
            ->assertStatus(422)
            ->assertJsonValidationErrors('stage');
    }

    /** The auto transitions need the flag and never move a final status (D7). */
    public function test_the_auto_transition_needs_the_flag_and_skips_the_final_status(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$order, , $weld] = $this->weldedOrder($owner, $tenant);

        // No status of the workspace carries the flag — nothing moves.
        OrderStatus::query()->where('tenant_id', $tenant->id)->update(['auto_on_first_stage_start' => false]);

        $this->actAsMember($owner, $tenant)->postJson("/stages/{$weld->id}/start")->assertOk();
        $this->assertSame('new', $order->fresh()->status->key);

        // The shipped (final) order is not moved by the completion either.
        $shipped = $tenant->orderStatuses()->where('key', 'shipped')->firstOrFail();
        $order->update(['status_id' => $shipped->id]);

        $this->actAsMember($owner, $tenant)->postJson("/stages/{$weld->id}/complete")->assertOk();
        $this->assertSame('shipped', $order->fresh()->status->key);
    }

    /**
     * The positions of the stages repeat after a partial rebuild (the review
     * of the generation): the equal positions are ordered by id — the stage
     * with the smaller id is the previous one.
     */
    public function test_equal_positions_are_ordered_by_id(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [, , $weld, $paint] = $this->routedOrder($owner, $tenant);

        // Both stages of the position get the same position.
        OrderStage::query()->whereIn('id', [$weld->id, $paint->id])->update(['position' => 1]);

        $executor = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $this->attachCenterMember($weld->workCenter, $executor);
        $this->attachCenterMember($paint->workCenter, $executor);

        // Both in work — as after a manual mess on the shop floor.
        $weld->update(['status' => OrderStage::STATUS_IN_PROGRESS, 'started_at' => now(), 'assignee_id' => $executor->id]);
        $paint->update(['status' => OrderStage::STATUS_IN_PROGRESS, 'started_at' => now(), 'assignee_id' => $executor->id]);

        $actor = $this->actAsMember($executor, $tenant);

        // The later id waits for the earlier one.
        $actor->postJson("/stages/{$paint->id}/complete")
            ->assertStatus(422)
            ->assertJsonPath('errors.stage.0', fn (string $message): bool => str_contains($message, 'Сварка'));

        $actor->postJson("/stages/{$weld->id}/complete")->assertOk();
        $actor->postJson("/stages/{$paint->id}/complete")->assertOk();

        $this->assertSame(OrderStage::STATUS_DONE, $paint->fresh()->status);
    }

    /**
     * The order of one position with one routed stage: welding, 2 × 30 = 60
     * minutes, the material on the tech card for the write-off.
     *
     * @return array{0: Order, 1: OrderItem, 2: OrderStage}
     */
    protected function weldedOrder(User $owner, Tenant $tenant): array
    {
        $welding = $this->operation($tenant, $this->center($tenant, 'Сварка'), 'Сварка каркаса', 30);

        $product = Product::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Стол',
            'markup_percent' => 0,
        ]);
        $this->addMaterialLine($product, $this->tube($tenant)->id, 2, 0);
        $this->addOperationLine($product, $welding->id, 2, 1);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $item = $order->items()->sole();

        return [$order, $item, $item->stages()->sole()];
    }

    /**
     * The order with two routed stages: the welding (60 min) and the painting
     * (20 min), the material and the hours of work on the tech card — the
     * write-off of «В работе» has something to record.
     *
     * @return array{0: Order, 1: OrderItem, 2: OrderStage, 3: OrderStage}
     */
    protected function routedOrder(User $owner, Tenant $tenant): array
    {
        $welding = $this->operation($tenant, $this->center($tenant, 'Сварка'), 'Сварка каркаса', 30);
        $painting = $this->operation($tenant, $this->center($tenant, 'Покраска'), 'Порошковая покраска', 20);

        $product = Product::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Стол',
            'markup_percent' => 0,
        ]);
        $this->addMaterialLine($product, $this->tube($tenant)->id, 2, 0);
        $this->addOperationLine($product, $welding->id, 2, 1);
        $this->addOperationLine($product, $painting->id, 1, 2);
        $this->addWorkLine($product, $tenant, 1, 3);

        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $item = $order->items()->sole();
        $stages = $item->stages()->ordered()->get()->keyBy('name');

        return [$order, $item, $stages['Сварка'], $stages['Покраска']];
    }

    protected function tube(Tenant $tenant): Material
    {
        return Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Труба 40×40',
            'unit' => 'м',
            'price' => 100000,
            'stock_qty' => 50,
        ]);
    }
}
