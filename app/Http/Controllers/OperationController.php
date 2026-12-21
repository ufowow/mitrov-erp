<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Http\Controllers\Concerns\SearchesLists;
use App\Models\Operation;
use App\Models\PriceChange;
use App\Models\Tenant;
use App\Models\WorkCenter;
use App\Services\PriceChangeService;
use App\Support\TenantContext;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Operations of the workspace (spec §4.2, addendum №1 §1): the reference used
 * by the product composition. JSON for the API; HTML shows the operations
 * screen, where the nomenclature is maintained. The price is financial data
 * (addendum №1 §1.7): it is omitted from the response without finance.view_cost
 * or products.view_cost (spec §6.3).
 */
class OperationController extends Controller
{
    use ResolvesWorkspace, SearchesLists;

    public function __construct(
        protected TenantContext $context,
        protected PriceChangeService $priceChanges,
    ) {}

    public function index(Request $request): JsonResponse|View
    {
        $tenant = $this->requireTenant();

        // Поиск по вхождению (фидбек п. 9).
        $search = $this->searchTerm($request);
        $operations = Operation::query()
            // Имя участка в JSON (этап 10): участок и норма — не финансы.
            ->with('workCenter')
            ->when($search !== null, fn (Builder $builder) => $this->applySearch($builder, 'name', $this->likePattern($search)))
            ->orderBy('name')
            ->get();

        if ($request->wantsJson()) {
            return response()->json([
                'data' => $operations->map(fn (Operation $operation) => $this->present($operation, $request->user()))->all(),
            ]);
        }

        $editId = $request->integer('edit');

        return view('operations.index', [
            'operations' => $operations,
            'searchQuery' => $search,
            // Активные участки для селекта «Участок» в форме операции (этап 10):
            // и панель создания, и модалки правки получают их этим же способом.
            'workCenters' => WorkCenter::query()
                ->where('tenant_id', $tenant->id)
                ->where('is_active', true)
                ->orderBy('position')
                ->orderBy('id')
                ->get(),
            // $editing — операция, открытая через ?edit=ID. После ошибки валидации
            // панель создания снова открыта, чтобы были видны ошибки и старый ввод.
            'editing' => $editId > 0 ? $operations->firstWhere('id', $editId) : null,
            'canEdit' => (bool) $request->user()?->can('operations.edit'),
            'canSeeCost' => (bool) $request->user()?->fieldsCostVisible(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $tenant = $this->requireTenant();

        $operation = Operation::create($this->attributes($request, $tenant));

        return $this->saved($request, $operation, 'Операция «:name» создана.', 201);
    }

    public function update(Request $request, Operation $operation): JsonResponse|RedirectResponse
    {
        $tenant = $this->requireTenant();

        try {
            $attributes = $this->attributes($request, $tenant);
        } catch (ValidationException $e) {
            // Фидбек п. 18: форма правки в модалке — с ошибками открываем её же
            // (?edit=ID), старый ввод сохраняется.
            if ($request->wantsJson()) {
                throw $e;
            }

            return redirect()->route('operations.index', ['edit' => $operation->id])
                ->withInput()
                ->withErrors($e->errors());
        }

        $oldPrice = (int) $operation->price;

        $operation->update($attributes);

        // A manual price change goes to the journal (spec §5 rule 7, rule 9);
        // saving the same value is not an event.
        $this->priceChanges->record($operation, $oldPrice, (int) $attributes['price'], PriceChange::SOURCE_MANUAL, $request->user()?->id);

        return $this->saved($request, $operation, 'Операция «:name» сохранена.');
    }

    /**
     * The system operation «Работа» cannot be deleted: the hours of work of
     * the tech cards refer to it (addendum №1 §1.4).
     */
    public function destroy(Request $request, Operation $operation): JsonResponse|RedirectResponse
    {
        $this->requireTenant();

        if ($operation->is_system) {
            throw ValidationException::withMessages([
                'operation' => __('Системную операцию «Работа» удалить нельзя.'),
            ]);
        }

        $operation->delete();

        if ($request->wantsJson()) {
            return response()->json(['data' => ['id' => $operation->id, 'deleted' => true]]);
        }

        return redirect()->route('operations.index')->with('success', __('Операция «:name» удалена.', ['name' => $operation->name]));
    }

    /**
     * The price is entered in rubles and arrives as kopecks (spec §4), like on
     * the stock screen. The work center comes only from the own workspace and
     * the norm only together with it (stage 10, design §1): an operation with
     * a center but no norm is valid (the stage has no minutes), a norm without
     * a center is not.
     *
     * @return array<string, float|int|string|null>
     */
    protected function attributes(Request $request, Tenant $tenant): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:255'],
            'price' => ['required', 'integer', 'min:0'],
            'kind' => ['nullable', Rule::in([Operation::KIND_INTERNAL, Operation::KIND_EXTERNAL])],
            'note' => ['nullable', 'string', 'max:500'],
            'work_center_id' => ['nullable', 'integer', Rule::exists('work_centers', 'id')->where('tenant_id', $tenant->id)],
            'minutes_per_unit' => [
                'nullable', 'numeric', 'gte:0.001', 'max:100000',
                // prohibited_if здесь нельзя: пустой селект приходит пустой строкой.
                Rule::prohibitedIf(fn (): bool => blank($request->input('work_center_id'))),
            ],
        ], [
            'minutes_per_unit.prohibited' => __('Норма времени задаётся вместе с участком.'),
        ], [
            'work_center_id' => __('участок'),
            'minutes_per_unit' => __('норма времени'),
        ]);

        return [
            'name' => $data['name'],
            'unit' => $data['unit'],
            'price' => (int) $data['price'],
            'kind' => $data['kind'] ?? Operation::KIND_INTERNAL,
            'note' => $data['note'] ?? null,
            'work_center_id' => $data['work_center_id'] ?? null,
            'minutes_per_unit' => isset($data['minutes_per_unit']) ? (float) $data['minutes_per_unit'] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function present(Operation $operation, ?Authenticatable $user): array
    {
        $data = [
            'id' => $operation->id,
            'name' => $operation->name,
            'unit' => $operation->unit,
            'kind' => $operation->kind,
            'note' => $operation->note,
            'is_active' => $operation->is_active,
            'is_system' => $operation->is_system,
            // Участок и норма — не финансы: исполнителю этапов нужен план
            // времени (этап 10); цену по-прежнему видят не все (spec §6.3).
            'work_center_id' => $operation->work_center_id,
            'minutes_per_unit' => $operation->minutes_per_unit,
        ];

        // The name goes with the loaded relation only — the callers that need
        // it eager-load the center (the index screen); without a center there
        // is no name to show, the id stays the null it is.
        $center = $operation->relationLoaded('workCenter') ? $operation->workCenter : null;

        if ($center !== null) {
            $data['work_center_name'] = $center->name;
        }

        if ($user?->fieldsCostVisible()) {
            $data['price'] = $operation->price;
        }

        return $data;
    }

    /**
     * JSON payload after a mutation, or back to the screen with a flash message.
     */
    protected function saved(Request $request, Operation $operation, string $message, int $status = 200): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json(['data' => $this->present($operation, $request->user())], $status);
        }

        return redirect()->route('operations.index')->with('success', __($message, ['name' => $operation->name]));
    }
}
