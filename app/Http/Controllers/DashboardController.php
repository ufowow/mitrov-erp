<?php

namespace App\Http\Controllers;

use App\Services\HomeService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * «Главная» (MITROV §7): the KPI cards and the recent orders instead of the
 * redirect to the orders list — the orders screen stays a separate item.
 */
class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        TenantContext $context,
        HomeService $home,
    ): RedirectResponse|View {
        $membershipCount = $request->user()->memberships()->count();

        if ($membershipCount === 0) {
            return redirect()->route('tenants.create');
        }

        if (! $context->tenantId()) {
            if ($membershipCount === 1) {
                $membership = $request->user()->memberships()
                    ->with(['tenant', 'role.rolePermissions'])
                    ->first();
                $context->setMembership($membership);
                $request->session()->put('tenant_id', $membership->tenant_id);
            } else {
                return redirect()->route('tenant.select');
            }
        }

        return view('home', $home->home($request->user(), $context->tenant()));
    }
}
