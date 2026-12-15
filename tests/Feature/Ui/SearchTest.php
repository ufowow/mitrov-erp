<?php

namespace Tests\Feature\Ui;

use App\Models\Client;
use App\Models\Material;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * Global search (MITROV §5): one line, the results are grouped by the types,
 * the group is shown only with the matching view right (spec §6.3) —
 * the executor without stock.view has no materials group at all.
 */
class SearchTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    public function test_owner_sees_orders_clients_products_and_materials_groups(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);
        $client = Client::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Иван Смирнов', 'phone' => '+7 900 111-22-33']);
        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]], [
            'client_id' => $client->id,
        ]);

        $this->actAsMember($owner, $tenant)
            ->get('/search?q='.urlencode('Смирнов'))
            ->assertOk()
            ->assertSee('Заказы')
            ->assertSee('Клиенты')
            ->assertSee('№'.$order->number)
            ->assertSee('Иван Смирнов');

        // Раздел «Изделия» — по имени изделия; пустые группы не показываются.
        $this->actAsMember($owner, $tenant)
            ->get('/search?q='.urlencode('Стол'))
            ->assertOk()
            ->assertSee('Изделия')
            ->assertSee('Стол');

        $this->actAsMember($owner, $tenant)
            ->get('/search?q='.urlencode('Труба'))
            ->assertOk()
            ->assertSee('Материалы')
            ->assertSee('Труба 40×40');
    }

    public function test_search_matches_partially_and_case_insensitively(): void
    {
        // Этап 13: верхний поиск — вхождения без учёта регистра («смир»
        // находит «Смирнова»), тот же движок, что у списков.
        [$owner, $tenant] = $this->createWorkspace();
        Client::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Анна Смирнова']);

        $this->actAsMember($owner, $tenant)
            ->get('/search?q='.urlencode('смир'))
            ->assertOk()
            ->assertSee('Анна Смирнова');
    }

    public function test_search_finds_by_order_number_and_by_phone(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);
        $client = Client::factory()->create(['tenant_id' => $tenant->id, 'name' => 'ООО Ромашка', 'phone' => '+7 900 555-66-77']);
        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]], [
            'client_id' => $client->id,
        ]);

        $this->actAsMember($owner, $tenant)
            ->get('/search?q='.urlencode($order->number))
            ->assertOk()
            ->assertSee('№'.$order->number);

        $this->actAsMember($owner, $tenant)
            ->get('/search?q='.urlencode('555-66-77'))
            ->assertOk()
            ->assertSee('ООО Ромашка');
    }

    public function test_executor_without_stock_right_has_no_materials_group(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);
        Material::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Труба 40×40']);
        $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);

        // Исполнитель видит свои заказы (spec §6.3), склада — нет.
        $executor = $this->memberWithRole($tenant, ['orders.view' => 'own']);

        $this->actAsMember($executor, $tenant)
            ->get('/search?q=Труба')
            ->assertOk()
            ->assertDontSee('Материалы')
            ->assertDontSee('Труба 40×40');
    }

    public function test_empty_query_shows_the_hint_and_other_tenant_data_is_not_found(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $this->actAsMember($owner, $tenant)
            ->get('/search')
            ->assertOk()
            ->assertSee('Введите запрос');

        // Изоляция мастерских (спека §13): чужой заказ не находится — по номеру
        // чужого заказа нет карточки результата, только «ничего не найдено».
        [$otherOwner, $otherTenant] = $this->createWorkspace();
        [$otherProduct] = $this->createPricedProduct($otherTenant);
        $otherOrder = $this->createOrder($otherOwner, $otherTenant, [['product_id' => $otherProduct->id, 'qty' => 1]]);

        $this->actAsMember($owner, $tenant)
            ->get('/search?q='.urlencode($otherOrder->number))
            ->assertOk()
            ->assertSee('ничего не найдено')
            ->assertDontSee('Заказ №');
    }
}
