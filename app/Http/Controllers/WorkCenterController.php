<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Models\Tenant;
use App\Models\WorkCenter;
use App\Services\WorkCenterService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Work centers of the workshop (stage 10, design §6): the settings screen
 * with the CRUD and the membership of the employees. The whole screen needs
 * workcenters.manage; the editing goes through ?edit=ID — the modal of the
 * operations screen (feedback p. 18).
 */
class WorkCenterController extends Controller
{
    use ResolvesWorkspace;

    public function __construct(
        protected TenantContext $context,
        protected WorkCenterService $workCenters,
    ) {}

    public function index(Request $request): View
    {
        $tenant = $this->requireTenant();

        $centers = WorkCenter::query()
            ->withCount('memberships')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $editId = $request->integer('edit');

        return view('work-centers.index', [
            'centers' => $centers,
            // Сотрудники мастерской — чекбоксы участников в модалке правки.
            'memberships' => $tenant->memberships()->with('user')->orderBy('id')->get(),
            // $editing — участок, открытый через ?edit=ID. После ошибки валидации
            // панель создания снова открыта, чтобы были видны ошибки и старый ввод.
            'editing' => $editId > 0 ? $centers->firstWhere('id', $editId) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->requireTenant();

        try {
            $center = $this->workCenters->create($tenant, $this->attributes($request, $tenant));
        } catch (ValidationException $e) {
            // Ошибка валидации — снова на экране, панель создания открыта
            // со старым вводом (не на «/» из-за пустого back()).
            return redirect()->route('workcenters.index')->withInput()->withErrors($e->errors());
        }

        return redirect()->route('workcenters.index')
            ->with('success', __('Участок «:name» создан.', ['name' => $center->name]));
    }

    public function update(Request $request, WorkCenter $workCenter): RedirectResponse
    {
        $tenant = $this->requireTenant();

        try {
            $attributes = $this->attributes($request, $tenant, $workCenter);
        } catch (ValidationException $e) {
            // Фидбек п. 18: форма правки в модалке — с ошибками открываем её же
            // (?edit=ID), старый ввод сохраняется.
            return redirect()->route('workcenters.index', ['edit' => $workCenter->id])
                ->withInput()
                ->withErrors($e->errors());
        }

        $this->workCenters->update($workCenter, $attributes);

        return redirect()->route('workcenters.index')
            ->with('success', __('Участок «:name» сохранён.', ['name' => $workCenter->name]));
    }

    public function destroy(Request $request, WorkCenter $workCenter): RedirectResponse
    {
        $this->requireTenant();

        try {
            $this->workCenters->destroy($workCenter);
        } catch (ValidationException $e) {
            return redirect()->route('workcenters.index')->withErrors($e->errors());
        }

        return redirect()->route('workcenters.index')
            ->with('success', __('Участок «:name» удалён.', ['name' => $workCenter->name]));
    }

    /**
     * The membership of the employees (design §6): a separate form of the edit
     * modal, the checkboxes are the members.
     */
    public function syncMembers(Request $request, WorkCenter $workCenter): RedirectResponse
    {
        $this->requireTenant();

        $data = $request->validate([
            'members' => ['nullable', 'array'],
            'members.*' => ['integer'],
        ]);

        $this->workCenters->syncMembers($workCenter, $data['members'] ?? []);

        return redirect()->route('workcenters.index')
            ->with('success', __('Участники участка «:name» сохранены.', ['name' => $workCenter->name]));
    }

    /**
     * The color falls back to the column default; a new center is active by
     * default (the checkbox of the activity is in the edit modal only).
     *
     * @return array<string, mixed>
     */
    protected function attributes(Request $request, Tenant $tenant, ?WorkCenter $center = null): array
    {
        $data = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('work_centers', 'name')
                    ->where('tenant_id', $tenant->id)
                    ->ignore($center?->id),
            ],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'workers_count' => ['required', 'integer', 'min:1', 'max:1000'],
            'hours_per_day' => ['required', 'numeric', 'min:0.5', 'max:24'],
            'working_days' => ['required', 'array', 'min:1'],
            'working_days.*' => ['integer', 'min:1', 'max:7'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.unique' => __('Участок с таким названием уже есть.'),
            'working_days.required' => __('Отметьте хотя бы один рабочий день.'),
        ]);

        return [
            'name' => $data['name'],
            'color' => $data['color'] ?? '#64748b',
            'workers_count' => (int) $data['workers_count'],
            'hours_per_day' => (float) $data['hours_per_day'],
            'working_days' => array_map('intval', $data['working_days']),
            'is_active' => (bool) ($data['is_active'] ?? $center?->is_active ?? true),
        ];
    }
}
