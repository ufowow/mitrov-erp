<?php

namespace Tests\Feature\Purchase;

use App\Models\Material;
use App\Models\Product;
use App\Services\OrderService;
use App\Services\PurchaseNeedService;
use App\Support\PurchaseNeedRow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * Потребность = Σ(qty позиции × qty состава) − склад, минимум 0, в закупочных
 * единицах без округления (этап 16, спека «Расчёт PurchaseNeedService»).
 */
class PurchaseNeedServiceTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    /** Материал с конвертацией (труба: метры → тонны). */
    private function convertingMaterial(): array
    {
        [$user, $tenant] = $this->createWorkspace();

        $material = Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Труба 40×40',
            'unit' => 'м',
            'purchase_unit' => 'т',
            'factor_to_base' => 434.782,
            'stock_qty' => 2,
        ]);

        return [$user, $tenant, $material];
    }

    public function test_aggregates_positions_and_converts_minus_stock(): void
    {
        [$user, $tenant, $material] = $this->convertingMaterial();

        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $this->addMaterialLine($product, $material->id, 4);
        $this->addMaterialLine($product, $material->id, 1, 1); // вторая строка того же материала

        $order = $this->createOrder($user, $tenant, [['product_id' => $product->id, 'qty' => 2]]);
        $this->setTenantContext($user, $tenant);

        $need = app(PurchaseNeedService::class)->forOrder($order);

        $this->assertCount(1, $need->rows);
        $row = $need->rows[0];
        $this->assertInstanceOf(PurchaseNeedRow::class, $row);
        $this->assertSame(10.0, $row->need);          // (4 + 1) × 2
        $this->assertSame(2.0, $row->stock);
        $this->assertEqualsWithDelta(8 / 434.782, $row->purchaseQty, 1e-9); // без округления
        $this->assertSame('т', $row->purchaseUnit);
    }

    public function test_stock_that_covers_the_need_leaves_no_row(): void
    {
        [$user, $tenant, $material] = $this->convertingMaterial();

        $material->update(['stock_qty' => 100]);

        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $this->addMaterialLine($product, $material->id, 4);

        $order = $this->createOrder($user, $tenant, [['product_id' => $product->id, 'qty' => 2]]);
        $this->setTenantContext($user, $tenant);

        $need = app(PurchaseNeedService::class)->forOrder($order);

        $this->assertTrue($need->isEmpty());
    }

    public function test_material_without_conversion_goes_to_unconvertible(): void
    {
        [$user, $tenant] = $this->createWorkspace();

        $material = Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Клей',
            'unit' => 'л',
            'stock_qty' => 1,
        ]);

        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $this->addMaterialLine($product, $material->id, 5);

        $order = $this->createOrder($user, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $this->setTenantContext($user, $tenant);

        $need = app(PurchaseNeedService::class)->forOrder($order);

        $this->assertCount(0, $need->rows);
        $this->assertCount(1, $need->unconvertible);
        $this->assertSame($material->id, $need->unconvertible[0][0]->id);
        $this->assertEqualsWithDelta(4.0, $need->unconvertible[0][1], 1e-9); // 5 − 1
    }

    public function test_empty_composition_is_empty(): void
    {
        [$user, $tenant] = $this->createWorkspace();

        // POST /orders требует минимум одну позицию — заказ без состава создаётся сервисом.
        // (Ключ items обязателен по контракту OrderService::create — передаём пустой список.)
        $this->setTenantContext($user, $tenant);
        $order = app(OrderService::class)->create($tenant, $user, ['items' => []]);

        $this->assertTrue(app(PurchaseNeedService::class)->forOrder($order)->isEmpty());
    }
}
