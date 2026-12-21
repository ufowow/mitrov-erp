<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\OrderStage;
use App\Services\WorkCenterLoadService;
use App\Support\TenantContext;
use App\Support\TenantSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

/**
 * The workshop screen (stage 10, design §6): the load of the centers of the
 * shop floor — the minutes left, the percent against the horizon and the
 * date the queue clears. The load is a financial-free picture of the
 * capacities — the single right is capacity.view.
 */
class WorkshopController extends Controller
{
    use ResolvesWorkspace;

    public function __construct(
        protected TenantContext $context,
        protected WorkCenterLoadService $load,
        protected TenantSettings $settings,
    ) {}

    public function index(): View
    {
        $tenant = $this->requireTenant();

        return view('workshop.index', [
            // The payloads of the active centers (cached for a minute, §4.3).
            'centers' => $this->load->forTenant($tenant),
            'horizon' => $this->settings->loadHorizonDays($tenant),
            // The norm is missing: the stage counts into nothing — the shop
            // floor sees the warning (design §4, spec addendum §4.3).
            'withoutNorm' => OrderStage::query()
                ->where('planned_minutes', 0)
                ->whereIn('status', [OrderStage::STATUS_WAITING, OrderStage::STATUS_IN_PROGRESS])
                ->whereHas('order', fn (Builder $query) => $query
                    ->where('tenant_id', $tenant->id)
                    ->whereHas('status', fn (Builder $inner) => $inner->where('is_final', false)))
                ->count(),
        ]);
    }
}
