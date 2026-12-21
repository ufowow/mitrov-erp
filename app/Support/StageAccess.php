<?php

namespace App\Support;

use App\Models\OrderStage;
use App\Models\User;

/**
 * The 'own' scope of the order stages (stage 10, D6): not a column of the
 * record, but the assignee of the stage or a member of its work center
 * (membership_work_centers). The lists and the filters use the same
 * predicate (design §5).
 */
class StageAccess
{
    /** The user may act on the stage within the 'own' scope. */
    public static function allows(OrderStage $stage, User $user): bool
    {
        return ($stage->assignee_id !== null && (int) $stage->assignee_id === (int) $user->getKey())
            || self::isMember($stage, $user);
    }

    /** The user is a member of the work center of the stage. */
    public static function isMember(OrderStage $stage, User $user): bool
    {
        // The center of a foreign workspace is invisible behind the tenant
        // scope: without the fallback the gate dies with 500 instead of 403.
        return $stage->work_center_id !== null
            && $stage->workCenter?->memberships()
                ->where('memberships.user_id', $user->getKey())
                ->exists() === true;
    }
}
