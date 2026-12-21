<?php

namespace App\Http\Controllers\Concerns;

use App\Models\OrderStage;
use App\Models\Tenant;
use App\Support\StageAccess;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;

/**
 * Presentation of a stage for the board, «Мои задания» and the production
 * block of the order card (stage 10, design §6). The flags of the buttons
 * follow the gates with the record — the 'own' scope of the stages resolves
 * by the assignee or the work center (D6), the manage and assign rights are
 * not bound to the record. The work center and its memberships are expected
 * eager-loaded: the scope check then costs no query.
 */
trait PresentsStages
{
    /**
     * @return array<string, mixed>
     */
    protected function presentStage(OrderStage $stage, ?Authenticatable $user): array
    {
        $status = $stage->status;
        $userId = $user?->getAuthIdentifier();

        // A waiting stage assigned to nobody — or to the viewer — is free to
        // take: the taker becomes the assignee (design §3).
        $isFree = $stage->assignee_id === null || (int) $stage->assignee_id === (int) $userId;

        return [
            'id' => $stage->id,
            'order_id' => $stage->order_id,
            'order_number' => $stage->order?->number,
            'order_due_date' => $stage->order?->due_date?->toDateString(),
            'item_id' => $stage->order_item_id,
            'item_name' => $stage->item?->product?->name,
            'item_qty' => (float) ($stage->item?->qty ?? 0),
            'work_center_id' => $stage->work_center_id,
            'work_center_name' => $stage->workCenter?->name,
            'work_center_color' => $stage->workCenter?->color,
            'name' => $stage->name,
            'status' => $status,
            'position' => $stage->position,
            'planned_minutes' => $stage->planned_minutes,
            'actual_minutes' => $stage->actual_minutes,
            'assignee_id' => $stage->assignee_id,
            'assignee_name' => $stage->assignee?->name,
            'is_own' => $user !== null && StageAccess::allows($stage, $user),
            'can_take' => $status === OrderStage::STATUS_WAITING && $isFree
                && (bool) $user?->can('stages.take', $stage),
            'can_complete' => $status === OrderStage::STATUS_IN_PROGRESS
                && (bool) $user?->can('stages.complete', $stage),
            // The manage right: the skip of an open stage, the reopen of a
            // started or closed one.
            'can_skip' => in_array($status, [OrderStage::STATUS_WAITING, OrderStage::STATUS_IN_PROGRESS], true)
                && (bool) $user?->can('stages.manage', $stage),
            'can_reopen' => $status !== OrderStage::STATUS_WAITING
                && (bool) $user?->can('stages.manage', $stage),
            // The closed stage takes nobody (design §5): the form hides
            // itself on the done or skipped one.
            'can_assign' => in_array($status, [OrderStage::STATUS_WAITING, OrderStage::STATUS_IN_PROGRESS], true)
                && (bool) $user?->can('stages.assign'),
        ];
    }

    /**
     * The members of the workspace for the assignment select — with the
     * assign right only: the rest of the screens needs no list (the board,
     * «Мои задания» and the order card share it).
     */
    protected function membershipsOf(Tenant $tenant, ?Authenticatable $user): Collection
    {
        if (! (bool) $user?->can('stages.assign')) {
            return Collection::make();
        }

        return $tenant->memberships()->with('user')->orderBy('id')->get();
    }
}
