<?php

namespace Tests\Concerns;

use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\Operation;
use App\Models\Product;
use App\Models\ProductLine;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkCenter;

/**
 * Fixtures of the stages (stage 10): the centers, the routed operations and
 * the products with the tech card of them — shared by the generation and the
 * lifecycle tests.
 */
trait CreatesStages
{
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

    /**
     * The worker joins the center: the source of the 'own' scope of the
     * stages (D6) — the member of the center may act on its stages.
     */
    protected function attachCenterMember(WorkCenter $center, User $user): void
    {
        $membership = $center->tenant->memberships()
            ->where('user_id', $user->getKey())
            ->sole();

        $center->memberships()->attach($membership->id);
    }

    /** The last entry of the journal by the action. */
    protected function lastAudit(string $action): AuditLog
    {
        return AuditLog::query()
            ->where('action', $action)
            ->orderByDesc('id')
            ->firstOrFail();
    }
}
