<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PresentsMaterials;
use App\Http\Controllers\Concerns\ResolvesWorkspace;
use App\Http\Controllers\Concerns\SearchesLists;
use App\Models\Material;
use App\Services\StockService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Stock screen and movements (spec §8.3): balances with the low-stock
 * indicator, incoming deliveries and manual adjustments.
 */
class StockController extends Controller
{
    use PresentsMaterials, ResolvesWorkspace, SearchesLists;

    public function __construct(
        protected TenantContext $context,
        protected StockService $stock,
    ) {}

    /**
     * Balances plus the «Заканчивается» block. Purchase prices follow the same
     * rule as on materials.index (spec §6.3).
     */
    public function index(Request $request): JsonResponse|View
    {
        $tenant = $this->requireTenant();

        // Поиск по вхождению (фидбек п. 9).
        $search = $this->searchTerm($request);
        $materials = Material::query()
            ->when($search !== null, fn (Builder $builder) => $this->applySearch($builder, 'name', $this->likePattern($search)))
            ->orderBy('name')
            ->get();

        if ($request->wantsJson()) {
            return response()->json([
                'data' => $materials->map(fn (Material $material) => $this->presentMaterial($material, $request->user()))->all(),
                'low' => $this->stock->lowMaterials($tenant)
                    ->map(fn (Material $material) => $this->presentMaterial($material, $request->user()))
                    ->all(),
            ]);
        }

        $editId = $request->integer('edit');

        return view('stock.index', [
            'materials' => $materials,
            'searchQuery' => $search,
            'low' => $this->stock->lowMaterials($tenant),
            'editing' => $editId > 0 ? $materials->firstWhere('id', $editId) : null,
            'canEdit' => (bool) $request->user()?->can('stock.edit'),
            'canReceive' => (bool) $request->user()?->can('stock.receive'),
            'canSeeCost' => (bool) $request->user()?->fieldsCostVisible(),
        ]);
    }

    /**
     * Incoming delivery of a material (reason `purchase`, spec §5 rule 9):
     * the quantity and the price per unit; the toggle «Обновить цену
     * материала» (on by default) moves the reference price to the price of
     * the delivery. Without a price (an old client) the movement costs the
     * current reference price.
     */
    public function receive(Request $request): JsonResponse|RedirectResponse
    {
        $tenant = $this->requireTenant();

        $data = $request->validate([
            'material_id' => ['required', Rule::exists('materials', 'id')->where('tenant_id', $tenant->id)],
            'qty' => ['required', 'numeric', 'gt:0'],
            'unit_price' => ['nullable', 'integer', 'min:0'],
            'update_price' => ['nullable', 'boolean'],
            'input_unit' => ['nullable', Rule::in(['base', 'purchase'])],
        ]);

        $material = Material::query()->findOrFail($data['material_id']);
        $qty = (float) $data['qty'];
        $inPurchase = ($data['input_unit'] ?? 'base') === 'purchase';

        // The purchase input (stage 15): convert to the base unit before the
        // service — every movement, price and balance stays in base units.
        if ($inPurchase) {
            if (! $material->canConvert()) {
                throw ValidationException::withMessages([
                    'input_unit' => __('У материала нет закупочной единицы с коэффициентом — введите количество в «:unit».', ['unit' => $material->unit]),
                ]);
            }

            $qty = $material->toBase($qty, $material->purchase_unit);

            // The price per purchase unit becomes the price per base unit (kopecks).
            if (isset($data['unit_price'])) {
                $data['unit_price'] = (int) round($data['unit_price'] / (float) $material->factor_to_base);
            }
        }

        $movement = $this->stock->receive(
            $material,
            $qty,
            $request->user()?->id,
            isset($data['unit_price']) ? (int) $data['unit_price'] : null,
            (bool) ($data['update_price'] ?? true),
        );

        if ($request->wantsJson()) {
            return response()->json([
                'data' => $this->presentMaterial($material, $request->user()),
                'movement' => ['id' => $movement->id, 'qty' => $qty, 'reason' => $movement->reason, 'unit_cost' => (int) $movement->unit_cost],
            ]);
        }

        return redirect()->route('stock.index')->with('success', __('Приход «:qty :unit» по материалу «:name» записан.', [
            'qty' => rtrim(rtrim(number_format((float) $request->input('qty'), 3, ',', ' '), '0'), ','),
            'unit' => $inPurchase ? $material->purchase_unit : $material->unit,
            'name' => $material->name,
        ]));
    }

    /**
     * Manual movement (reason `manual`), qty may be negative; the balance
     * cannot go below zero (spec §4.2).
     */
    public function manualAdjust(Request $request): JsonResponse|RedirectResponse
    {
        $tenant = $this->requireTenant();

        $data = $request->validate([
            'material_id' => ['required', Rule::exists('materials', 'id')->where('tenant_id', $tenant->id)],
            'qty' => ['required', 'numeric'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        $material = Material::query()->findOrFail($data['material_id']);
        $qty = (float) $data['qty'];

        $movement = $this->stock->manual($material, $qty, $request->user()?->id, $data['comment'] ?? null);

        if ($request->wantsJson()) {
            return response()->json([
                'data' => $this->presentMaterial($material, $request->user()),
                'movement' => ['id' => $movement->id, 'qty' => $qty, 'reason' => $movement->reason],
            ]);
        }

        return redirect()->route('stock.index')->with('success', __('Движение по материалу «:name» записано.', ['name' => $material->name]));
    }
}
