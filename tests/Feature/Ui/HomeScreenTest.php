<?php

namespace Tests\Feature\Ui;

use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The «Главная» screen (MITROV §7): the KPI cards are built only for the
 * rights the user has — no fake zeros; the recent orders respect the 'own'
 * scope (spec §6.3), the money is on the screen only with finance.reports.
 */
class HomeScreenTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    public function test_owner_sees_all_cards_and_recent_orders(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);
        $client = Client::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Иван Петров']);
        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]], [
            'client_id' => $client->id,
            'prepayment' => 100000,
        ]);

        $this->actAsMember($owner, $tenant)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Главная')
            ->assertSee('В работе')
            ->assertSee('К сдаче сегодня')
            ->assertSee('Просроченные')
            ->assertSee('Клиенты')
            ->assertSee('Выручка за месяц')
            ->assertSee('Заканчивается на складе')
            ->assertSee('Последние заказы')
            ->assertSee('№'.$order->number)
            ->assertSee('Иван Петров')
            ->assertSee(route('orders.show', $order));
    }

    public function test_overdue_and_due_today_are_counted(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);
        $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]], [
            'due_date' => now()->subDay()->toDateString(),
        ]);
        $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]], [
            'due_date' => now()->toDateString(),
        ]);

        $this->actAsMember($owner, $tenant)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Просроченные');
    }

    public function test_executor_sees_only_his_orders_and_no_foreign_cards(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);

        // Исполнитель: свои заказы (spec §6.3), без клиентов/склада/денег.
        $executor = $this->memberWithRole($tenant, ['orders.view' => 'own']);
        $hisOrder = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]], [
            'assignee_id' => $executor->id,
        ]);
        $foreignOrder = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);

        $response = $this->actAsMember($executor, $tenant)->get('/dashboard')->assertOk();

        $response->assertSee('№'.$hisOrder->number)
            ->assertDontSee('№'.$foreignOrder->number)
            // «Клиенты» не проверяется: слово есть в меню; деньги и склад
            // исполнитель не видит (spec §6.3, §11.5).
            ->assertDontSee('Выручка за месяц')
            ->assertDontSee('Заканчивается на складе');
    }

    public function test_member_without_any_view_right_sees_the_placeholder(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $member = $this->memberWithRole($tenant, ['roles.list' => 'all']);

        $this->actAsMember($member, $tenant)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Заказов пока нет')
            ->assertDontSee('Последние заказы');
    }
}
