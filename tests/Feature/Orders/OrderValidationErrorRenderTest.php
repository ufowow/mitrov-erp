<?php

namespace Tests\Feature\Orders;

use App\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The re-render of the orders screen after the invalid submission: the screen
 * opens with the panel and the errors, and the messages are human-readable —
 * no technical keys like «items.0.product_id» (spec §8.1).
 */
class OrderValidationErrorRenderTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    public function test_invalid_submission_re_renders_the_screen(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);

        // Без клиента: валидация падает, экран должен перерисоваться с ошибками.
        $this->actAsMember($owner, $tenant)
            ->post('/orders', [
                'items' => [['product_id' => $product->id, 'qty' => '1']],
            ], ['referer' => route('orders.index')])
            ->assertSessionHasErrors('client_id');

        $this->actAsMember($owner, $tenant)
            ->get('/orders')
            ->assertOk()
            ->assertSee('Выберите клиента.')
            ->assertDontSee('items.0.product_id');
    }

    public function test_workspace_without_statuses_shows_the_reason(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $client = Client::factory()->create(['tenant_id' => $tenant->id]);
        [$product] = $this->createPricedProduct($tenant);
        // Мастерская без статусов (старые мастерские до этапа статусов):
        // валидный payload всё равно не создаёт заказ.
        $tenant->orderStatuses()->delete();

        $this->actAsMember($owner, $tenant)
            ->post('/orders', [
                'client_id' => $client->id,
                'items' => [['product_id' => $product->id, 'qty' => '1']],
            ], ['referer' => route('orders.index')])
            ->assertSessionHasErrors('status_id');

        $this->actAsMember($owner, $tenant)
            ->get('/orders')
            ->assertOk()
            ->assertSee('В мастерской нет статусов заказов.');

        $this->assertSame(0, $tenant->orders()->count());
    }

    public function test_invalid_items_re_renders_the_screen(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $this->actAsMember($owner, $tenant)
            ->post('/orders', [
                'client_id' => Client::factory()->create(['tenant_id' => $tenant->id])->id,
                'items' => [['product_id' => '', 'qty' => '1']],
            ], ['referer' => route('orders.index')])
            ->assertSessionHasErrors();

        $this->actAsMember($owner, $tenant)
            ->get('/orders')
            ->assertOk()
            // Человеческая формулировка вместо «The items.0.product_id field is required.»
            ->assertSee('Выберите изделие в позиции.')
            ->assertDontSee('items.0');
    }

    public function test_a_fractional_qty_of_a_position_is_rejected(): void
    {
        // Штуки изделия — целые (фидбек): «1.002» в форме больше не проходит.
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);

        $this->actAsMember($owner, $tenant)
            ->post('/orders', [
                'client_id' => Client::factory()->create(['tenant_id' => $tenant->id])->id,
                'items' => [['product_id' => $product->id, 'qty' => '1.002']],
            ], ['referer' => route('orders.index')])
            ->assertSessionHasErrors('items.0.qty');

        $this->actAsMember($owner, $tenant)
            ->get('/orders')
            ->assertOk()
            ->assertSee('должно быть целым числом.');

        $this->assertSame(0, $tenant->orders()->count());
    }
}
