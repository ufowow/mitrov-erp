<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PresentsStages;
use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\Membership;
use App\Models\OrderStage;
use App\Models\Permission;
use App\Models\Scopes\BelongsToTenantScope;
use App\Models\Tenant;
use App\Models\WorkCenter;
use App\Services\StageService;
use App\Support\TenantContext;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The lifecycle actions of a stage (stage 10, design §3) and the screens:
 * the board by the work centers (§6, criterion 10) and «Мои задания»
 * (criterion 11). The 'own' scope of stages.view filters the board here —
 * like the lists of orders and tasks.
 */
class StageController extends Controller
{
    use PresentsStages, ResolvesWorkspace;

    public function __construct(
        protected TenantContext $context,
        protected StageService $stages,
    ) {}

    /**
     * The board (design §6, criterion 10): the columns are the active work
     * centers, the cards are the open stages of the orders that are not in a
     * final status yet; the closed ones live in the section below the grid.
     * ?mine=1 narrows the work of everybody to the own one.
     */
    public function index(Request $request): View
    {
        $tenant = $this->requireTenant();

        $user = $request->user();
        $scope = $user?->scopeFor('stages.view');

        abort_if($scope === null, 403);

        $base = OrderStage::query()
            ->with(['order.status', 'item.product', 'workCenter.memberships', 'assignee'])
            ->whereHas('order', fn (Builder $query) => $this->whereOpenOrders($query, $tenant))
            // The 'own' scope (D6): the assignee or a member of the center —
            // the same predicate the gate checks. ?mine=1 narrows it for
            // the users with the 'all' scope too.
            ->when($scope === Permission::SCOPE_OWN || $request->boolean('mine'), function (Builder $query) use ($tenant, $user): void {
                $query->where(function (Builder $inner) use ($tenant, $user): void {
                    $inner->where('assignee_id', $user->getKey())
                        ->orWhereIn('work_center_id', $this->centerIdsOf($tenant, $user));
                });
            });

        $open = (clone $base)
            ->whereIn('status', [OrderStage::STATUS_WAITING, OrderStage::STATUS_IN_PROGRESS])
            ->ordered()
            ->get();

        $closed = (clone $base)
            ->whereIn('status', [OrderStage::STATUS_DONE, OrderStage::STATUS_SKIPPED])
            ->orderByDesc('id')
            ->get();

        // The columns in the routing order of the centers (design §1); the
        // own-scope viewer — and ?mine=1 — sees only the columns of his
        // centers, the foreign work stays out of sight (D6).
        $own = $scope === Permission::SCOPE_OWN || $request->boolean('mine');
        $centers = $tenant->workCenters()
            ->where('is_active', true)
            ->orderBy('position')
            ->orderBy('id')
            ->when($own, fn (Builder $query) => $query->whereIn('id', $this->centerIdsOf($tenant, $user)))
            ->get();

        $columns = $centers
            ->map(fn (WorkCenter $center) => [
                'center' => $center,
                'stages' => $this->presentAll($this->sortByWork(
                    $open->where('work_center_id', $center->id)->values(),
                ), $user),
            ])
            ->all();

        // The open stages outside the columns: the stage assigned to me in a
        // center of somebody else (D6) must not sink — a column of its own.
        $outside = $open->whereNotIn('work_center_id', $centers->modelKeys())->values();

        if ($outside->isNotEmpty()) {
            $columns[] = [
                'center' => null,
                'stages' => $this->presentAll($this->sortByWork($outside), $user),
            ];
        }

        return view('stages.index', [
            'columns' => $columns,
            'hasCenters' => $tenant->workCenters()->where('is_active', true)->exists(),
            'closed' => $this->presentAll($closed, $user),
            'memberships' => $this->membershipsOf($tenant, $user),
            'mine' => $request->boolean('mine'),
        ]);
    }

    /**
     * «Мои задания» (design §6, criterion 11): the stages assigned to me and
     * the free ones of my centers whose routing order lets them start.
     */
    public function my(Request $request): View
    {
        $tenant = $this->requireTenant();

        $user = $request->user();

        abort_if($user?->scopeFor('stages.view') === null, 403);

        $mine = OrderStage::query()
            ->with(['order.status', 'item.product', 'workCenter.memberships', 'assignee'])
            ->where(function (Builder $query) use ($tenant, $user): void {
                // Assigned to me while the work is open; a closed stage is
                // the business of the order card.
                $query->where('assignee_id', $user->getKey())
                    ->whereIn('status', [OrderStage::STATUS_WAITING, OrderStage::STATUS_IN_PROGRESS])
                    ->whereHas('order', fn (Builder $inner) => $this->whereOpenOrders($inner, $tenant));
            })
            ->orWhere(function (Builder $query) use ($tenant, $user): void {
                // The free work of my centers, offered in the routing order.
                $query->whereNull('assignee_id')
                    ->where('status', OrderStage::STATUS_WAITING)
                    ->whereIn('work_center_id', $this->centerIdsOf($tenant, $user))
                    ->whereHas('order', fn (Builder $inner) => $this->whereOpenOrders($inner, $tenant));
            })
            ->ordered()
            ->get()
            // Criterion 11: a free stage appears when the previous ones are
            // closed (the same rule the start enforces).
            ->filter(fn (OrderStage $stage) => (int) $stage->assignee_id === (int) $user->getKey()
                || $this->stages->previousClosed($stage));

        return view('stages.my', [
            'stages' => $this->presentAll($this->sortByWork($mine), $user),
            'memberships' => $this->membershipsOf($tenant, $user),
        ]);
    }

    public function take(Request $request, OrderStage $stage): JsonResponse|RedirectResponse
    {
        $this->resolveStage($stage);

        $stage = $this->stages->take($stage, $request->user());

        return $this->saved($request, $stage, 'Этап взят в работу.');
    }

    public function start(Request $request, OrderStage $stage): JsonResponse|RedirectResponse
    {
        $this->resolveStage($stage);

        $stage = $this->stages->start($stage, $request->user());

        return $this->saved($request, $stage, 'Этап начат.');
    }

    public function complete(Request $request, OrderStage $stage): JsonResponse|RedirectResponse
    {
        $this->resolveStage($stage);

        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $stage = $this->stages->complete($stage, $request->user(), $data['note'] ?? null);

        return $this->saved($request, $stage, 'Этап завершён.');
    }

    public function skip(Request $request, OrderStage $stage): JsonResponse|RedirectResponse
    {
        $this->resolveStage($stage);

        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $stage = $this->stages->skip($stage, $request->user(), $data['note'] ?? null);

        return $this->saved($request, $stage, 'Этап пропущен.');
    }

    public function reopen(Request $request, OrderStage $stage): JsonResponse|RedirectResponse
    {
        $this->resolveStage($stage);

        $stage = $this->stages->reopen($stage, $request->user());

        return $this->saved($request, $stage, 'Этап возвращён в работу.');
    }

    /**
     * The assignment (design §5): the id of a membership of the own
     * workspace — a foreign one does not pass the validation.
     */
    public function assign(Request $request, OrderStage $stage): JsonResponse|RedirectResponse
    {
        $tenant = $this->resolveStage($stage);

        $data = $request->validate([
            'assignee_id' => ['required', Rule::exists('memberships', 'id')->where('tenant_id', $tenant->id)],
        ]);

        $assignee = Membership::query()->findOrFail((int) $data['assignee_id']);

        $stage = $this->stages->assign($stage, $request->user(), $assignee);

        return $this->saved($request, $stage, 'Исполнитель назначен.');
    }

    /**
     * The stages have no tenant of their own (design §1): the workspace comes
     * through the order, a stage of another workspace is not reachable. The
     * order is fetched over the tenant scope — a foreign context filters it
     * out before the comparison.
     */
    protected function resolveStage(OrderStage $stage): Tenant
    {
        $tenant = $this->requireTenant();

        $orderTenantId = $stage->order()
            ->withoutGlobalScope(BelongsToTenantScope::class)
            ->value('tenant_id');

        abort_unless((int) $orderTenantId === (int) $tenant->id, 404);

        return $tenant;
    }

    /**
     * JSON for the API consumers, back to the screen the form was sent from
     * (the board, «Мои задания» or the order card) with a flash message.
     */
    protected function saved(Request $request, OrderStage $stage, string $message): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['data' => [
                'id' => $stage->id,
                'status' => $stage->status,
                'actual_minutes' => $stage->actual_minutes,
                'assignee_id' => $stage->assignee_id,
            ]]);
        }

        return redirect()->back(302, [], route('stages.index'))->with('success', __($message));
    }

    /**
     * The orders that are still on the shop floor: the workspace's ones that
     * are not in a final status (design §6) — the shipped orders leave the
     * board.
     */
    protected function whereOpenOrders(Builder $query, Tenant $tenant): void
    {
        $query->where('orders.tenant_id', $tenant->id)
            ->whereHas('status', fn (Builder $builder) => $builder->where('is_final', false));
    }

    /**
     * The work centers of the user's membership — the source of the 'own'
     * scope of the stages (D6) on the query level.
     *
     * @return list<int>
     */
    protected function centerIdsOf(Tenant $tenant, ?Authenticatable $user): array
    {
        if ($user === null) {
            return [];
        }

        return $tenant->workCenters()
            ->whereHas('memberships', fn (Builder $query) => $query->where('memberships.user_id', $user->getAuthIdentifier()))
            ->pluck('id')
            ->map(fn (mixed $id) => (int) $id)
            ->all();
    }

    /**
     * The members of the workspace for the assignment select — with the
     * assign right only: the rest of the screens needs no list.
     */
    protected function membershipsOf(Tenant $tenant, ?Authenticatable $user): Collection
    {
        if (! (bool) $user?->can('stages.assign')) {
            return Collection::make();
        }

        return $tenant->memberships()->with('user')->orderBy('id')->get();
    }

    /**
     * The queue order of the cards (design §6): the term of the order first
     * (undated last), then the number, then the routing order of the stages.
     */
    protected function sortByWork(Collection $stages): Collection
    {
        return $stages->sort(function (OrderStage $a, OrderStage $b): int {
            return [
                $a->order?->due_date?->toDateString() ?? '9999-12-31',
                $a->order?->number ?? '',
                $a->position,
                $a->id,
            ] <=> [
                $b->order?->due_date?->toDateString() ?? '9999-12-31',
                $b->order?->number ?? '',
                $b->position,
                $b->id,
            ];
        })->values();
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function presentAll(Collection $stages, ?Authenticatable $user): array
    {
        return $stages->map(fn (OrderStage $stage) => $this->presentStage($stage, $user))->all();
    }
}
