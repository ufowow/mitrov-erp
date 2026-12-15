<?php

namespace Tests\Feature\Search;

use App\Models\Client;
use App\Models\Material;
use App\Models\Operation;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The partial-match search of the lists (feedback item 9, plan stage 13):
 * the `q` parameter filters each list by a part of the text, the wildcards
 * of the input are literals (the LIKE pattern is escaped).
 */
class ListSearchTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    public function test_orders_search_matches_the_number_and_the_client_name_partially(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);
        $ivanov = Client::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Иванов Алексей']);
        $smirnov = Client::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Пётр Смирнов']);
        $first = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]], ['client_id' => $ivanov->id]);
        $second = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]], ['client_id' => $smirnov->id]);

        // Часть имени клиента.
        $this->actAsMember($owner, $tenant)
            ->getJson('/orders?q=мирн')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.number', $second->number);

        // Часть номера («000001» → «002»).
        $this->actAsMember($owner, $tenant)
            ->getJson('/orders?q='.mb_substr($second->number, -3))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.number', $second->number);

        // На экране — строка поиска со сохранённым запросом.
        $this->actAsMember($owner, $tenant)
            ->get('/orders?q=мирн')
            ->assertOk()
            ->assertSee('id="order-search"', false)
            ->assertSee('value="мирн"', false);
    }

    public function test_clients_search_matches_the_name_partially(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        Client::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Иванов Алексей', 'phone' => '+7 900 111-11-11']);
        Client::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Анна Смирнова', 'phone' => '+7 900 222-22-22']);

        $this->actAsMember($owner, $tenant)
            ->get('/clients?q=смир')
            ->assertOk()
            ->assertSee('Анна Смирнова')
            ->assertDontSee('Иванов Алексей')
            ->assertSee('value="смир"', false);
    }

    public function test_products_search_matches_the_name_partially(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        Product::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Кресло кожаное']);
        Product::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Стол дубовый']);

        $this->actAsMember($owner, $tenant)
            ->get('/products?q=дуб')
            ->assertOk()
            ->assertSee('Стол дубовый')
            ->assertDontSee('Кресло кожаное');
    }

    public function test_materials_search_matches_the_name_partially_and_escapes_wildcards(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Труба 40×40 стальная',
            'unit' => 'м',
            'price' => 25000,
            'stock_qty' => 10,
        ]);
        Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Профиль алюминиевый',
            'unit' => 'м',
            'price' => 30000,
            'stock_qty' => 10,
        ]);

        $this->actAsMember($owner, $tenant)
            ->get('/stock?q=сталь')
            ->assertOk()
            ->assertSee('Труба 40×40 стальная')
            ->assertDontSee('Профиль алюминиевый');

        // Подчёркивание в запросе — литерал, а не wildcard LIKE: «Труба_40»
        // не должно превращаться в «Труба<любой символ>40» и находить лишнее.
        Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Нитро_лак',
            'unit' => 'л',
            'price' => 10000,
            'stock_qty' => 10,
        ]);
        Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Нитро лак',
            'unit' => 'л',
            'price' => 10000,
            'stock_qty' => 10,
        ]);

        $this->actAsMember($owner, $tenant)
            ->get('/stock?q='.urlencode('Нитро_лак'))
            ->assertOk()
            ->assertSee('Нитро_лак')
            ->assertDontSee('Нитро лак');
    }

    public function test_operations_search_matches_the_name_partially(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        Operation::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Покраска', 'unit' => 'шт']);
        Operation::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Сборка', 'unit' => 'шт']);

        $this->actAsMember($owner, $tenant)
            ->get('/operations?q=крас')
            ->assertOk()
            ->assertSee('Покраска')
            ->assertDontSee('Сборка');
    }
}
