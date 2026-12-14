<?php

namespace Tests\Feature\Orders;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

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
            ->assertOk();
    }

    public function test_invalid_items_re_renders_the_screen(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $this->actAsMember($owner, $tenant)
            ->post('/orders', [
                'client_id' => \App\Models\Client::factory()->create(['tenant_id' => $tenant->id])->id,
                'items' => [['product_id' => '', 'qty' => '1']],
            ], ['referer' => route('orders.index')])
            ->assertSessionHasErrors();

        $this->actAsMember($owner, $tenant)
            ->get('/orders')
            ->assertOk();
    }
}
