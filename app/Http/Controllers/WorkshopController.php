<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Services\WorkCenterLoadService;
use App\Support\TenantContext;
use App\Support\TenantSettings;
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
        ]);
    }
}
