<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\OrderStage;
use App\Models\Tenant;
use App\Models\WorkCenter;
use App\Support\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Work centers of the workshop (stage 10, design §1): the CRUD behind the
 * settings screen and the membership of the employees in them — the source
 * of the 'own' scope of the stages (D6).
 */
class WorkCenterService
{
    public function __construct(protected AuditLogger $audit) {}

    public function create(Tenant $tenant, array $attributes): WorkCenter
    {
        $center = WorkCenter::query()->create($attributes + ['tenant_id' => $tenant->id]);

        $this->audit->log('workcenter.created', 'work_center', $center->id, ['name' => $center->name]);

        return $center;
    }

    public function update(WorkCenter $center, array $attributes): WorkCenter
    {
        $center->update($attributes);

        $this->audit->log('workcenter.updated', 'work_center', $center->id, ['name' => $center->name]);

        return $center;
    }

    /**
     * The center is deleted with its membership links; the operations keep the
     * foreign key nullable, so a reference from an operation only detaches it.
     * The stages of the orders block the deletion: they carry the history of
     * the shop floor.
     */
    public function destroy(WorkCenter $center): void
    {
        if (OrderStage::query()->where('work_center_id', $center->id)->exists()) {
            throw ValidationException::withMessages([
                'work_center' => __('У участка есть этапы заказов — сначала уберите этапы.'),
            ]);
        }

        $center->delete();

        $this->audit->log('workcenter.deleted', 'work_center', $center->id, ['name' => $center->name]);
    }

    /**
     * The members of the center: only the memberships of the own workspace —
     * a foreign id does not belong to this workshop and is cut off.
     *
     * @param  list<int>  $membershipIds
     */
    public function syncMembers(WorkCenter $center, array $membershipIds): void
    {
        $ids = Membership::query()
            ->where('tenant_id', $center->tenant_id)
            ->whereIn('id', $membershipIds)
            ->pluck('id')
            ->all();

        $center->memberships()->sync($ids);

        $this->audit->log('workcenter.members_synced', 'work_center', $center->id, [
            'name' => $center->name,
            'members' => count($ids),
        ]);
    }
}
