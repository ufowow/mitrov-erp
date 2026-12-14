<?php

namespace Tests\Feature\Catalog;

use App\Models\Material;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The JSON of the product card (the modal opens from the products screen
 * without a page reload and from the order screen with a fetch) and the
 * HTML fragment of the editor: financial fields — by the rights (spec §6.3).
 */
class ProductCardTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    public function test_owner_json_contains_financial_fields_and_edit_right(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $material = Material::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Труба 40×40']);
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Кресло']);
        $this->addMaterialLine($product, $material->id, 2);
        $this->addWorkLine($product, $tenant, 2);

        $data = $this->actAsMember($owner, $tenant)
            ->getJson("/products/{$product->id}")
            ->assertOk()
            ->json('data');

        $this->assertSame('Кресло', $data['name']);
        $this->assertSame('Труба 40×40', $data['materials'][0]['name']);
        // Владелец видит финансы и может редактировать.
        $this->assertArrayHasKey('cost', $data);
        $this->assertArrayHasKey('profit', $data);
        $this->assertTrue($data['can_edit']);
    }

    public function test_manager_json_hides_financial_fields(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $manager = $this->addMember($tenant, $this->roleByName($tenant, 'Менеджер'));
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Кресло']);

        $data = $this->actAsMember($manager, $tenant)
            ->getJson("/products/{$product->id}")
            ->assertOk()
            ->json('data');

        // products.view есть, products.view_cost и finance.view_profit нет (спека §6.3).
        $this->assertArrayNotHasKey('cost', $data);
        $this->assertArrayNotHasKey('profit', $data);
        $this->assertTrue($data['can_edit']);
    }

    public function test_worker_and_storekeeper_get_forbidden(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $executor = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));
        $storekeeper = $this->addMember($tenant, $this->roleByName($tenant, 'Кладовщик'));

        $this->actAsMember($executor, $tenant)->getJson("/products/{$product->id}")->assertForbidden();
        $this->actAsMember($storekeeper, $tenant)->getJson("/products/{$product->id}")->assertForbidden();
    }
}
