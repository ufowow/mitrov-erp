<?php

namespace Tests\Feature\Purchase;

use App\Models\DocumentTemplate;
use App\Models\Material;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/** Блок «Закупка» карточки заказа и генерация заявки (этап 16, спека «Экран»). */
class PurchaseRequestScreenTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    private function orderWithLowStock(): array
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

        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $this->addMaterialLine($product, $material->id, 4);

        $order = $this->createOrder($user, $tenant, [['product_id' => $product->id, 'qty' => 2]]);

        return [$user, $tenant, $order];
    }

    public function test_card_shows_the_purchase_table(): void
    {
        [$user, $tenant, $order] = $this->orderWithLowStock();

        $this->actAsMember($user, $tenant)
            ->get("/orders/{$order->id}")
            ->assertOk()
            ->assertSee('Закупка')
            ->assertSee('Труба 40×40')
            ->assertSee('Закупить')
            ->assertSee('т'); // закупочная единица
    }

    public function test_card_says_nothing_to_buy_when_the_stock_covers(): void
    {
        [$user, $tenant] = $this->createWorkspace();

        $material = Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Труба 40×40',
            'unit' => 'м',
            'purchase_unit' => 'т',
            'factor_to_base' => 434.782,
            'stock_qty' => 100,
        ]);

        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $this->addMaterialLine($product, $material->id, 4);

        $order = $this->createOrder($user, $tenant, [['product_id' => $product->id, 'qty' => 2]]);

        $this->actAsMember($user, $tenant)
            ->get("/orders/{$order->id}")
            ->assertOk()
            ->assertSee(__('Закупать нечего — склад покрывает потребность.'));
    }

    public function test_card_warns_about_a_material_without_the_conversion(): void
    {
        [$user, $tenant] = $this->createWorkspace();

        $material = Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Клей',
            'unit' => 'л',
            'stock_qty' => 0,
        ]);

        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $this->addMaterialLine($product, $material->id, 5);

        $order = $this->createOrder($user, $tenant, [['product_id' => $product->id, 'qty' => 1]]);

        $this->actAsMember($user, $tenant)
            ->get("/orders/{$order->id}")
            ->assertOk()
            ->assertSee(__('У :name нет закупочной единицы с коэффициентом — закупка считается вручную.', ['name' => 'Клей']));
    }

    public function test_generation_creates_the_zak_document(): void
    {
        [$user, $tenant, $order] = $this->orderWithLowStock();

        $this->actAsMember($user, $tenant)
            ->post("/orders/{$order->id}/purchase-request")
            ->assertRedirect("/orders/{$order->id}")
            ->assertSessionHas('success');

        $this->assertDatabaseHas('documents', [
            'order_id' => $order->id,
            'type' => DocumentTemplate::TYPE_PURCHASE_REQUEST,
            'number' => 'ЗАК-000001',
        ]);
    }

    public function test_generation_without_the_right_is_forbidden(): void
    {
        [$user, $tenant, $order] = $this->orderWithLowStock();
        $viewer = $this->memberWithRole($tenant, ['orders.view' => 'all']);

        $this->actAsMember($viewer, $tenant)
            ->post("/orders/{$order->id}/purchase-request")
            ->assertForbidden();
    }

    public function test_generation_without_a_template_is_a_validation_error(): void
    {
        [$user, $tenant, $order] = $this->orderWithLowStock();

        $tenant->documentTemplates()
            ->where('type', DocumentTemplate::TYPE_PURCHASE_REQUEST)
            ->delete();

        $this->actAsMember($user, $tenant)
            ->post("/orders/{$order->id}/purchase-request")
            ->assertRedirect("/orders/{$order->id}")
            ->assertSessionHasErrors('template_id');
    }
}
