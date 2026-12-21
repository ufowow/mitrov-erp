<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\Membership;
use App\Models\OrderStage;
use App\Models\Scopes\BelongsToTenantScope;
use App\Models\Tenant;
use App\Services\StageService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The lifecycle actions of a stage (stage 10, design §3): take, start,
 * complete, skip, reopen and the assignment. The board itself and the block
 * of the order card are the next task — the actions return to the board.
 */
class StageController extends Controller
{
    use ResolvesWorkspace;

    public function __construct(
        protected TenantContext $context,
        protected StageService $stages,
    ) {}

    /**
     * The board of the stages is the next task of the stage 10 plan; the
     * route is here already because the lifecycle actions return to it.
     */
    public function index(): never
    {
        abort(404);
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
     * JSON for the API consumers, back to the board with a flash for the screens.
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

        return redirect()->route('stages.index')->with('success', __($message));
    }
}
