<?php

namespace Tests\Feature\Documents;

use App\Models\Order;
use App\Services\DocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The substitution of the placeholders into the template body (see
 * DECISIONS): the sums in roubles and the balance due = total − prepayment
 * (spec §5 rule 6, criterion 11.8).
 */
class DocumentRenderTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    /**
     * Two positions of «Стол» (5750 ₽ each) and a prepayment of 5000 ₽:
     * total 11500 ₽, balance due 6500 ₽.
     */
    private function orderWithTwoItems(array $ownerAndTenant): Order
    {
        [$owner, $tenant] = $ownerAndTenant;
        [$product] = $this->createPricedProduct($tenant);

        $order = $this->createOrder($owner, $tenant, [
            ['product_id' => $product->id, 'qty' => 1],
            ['product_id' => $product->id, 'qty' => 1],
        ], ['prepayment' => 500000, 'note' => 'Доставка после 18:00']);

        $order->client->update([
            'phone' => '+7 900 000-00-00',
            'email' => 'zakaz@example.com',
        ]);

        return $order;
    }

    public function test_placeholders_are_substituted_with_the_order_data(): void
    {
        [$owner, $tenant] = $workspace = $this->createWorkspace();
        $order = $this->orderWithTwoItems($workspace);
        $template = $tenant->documentTemplates()->where('type', 'invoice')->firstOrFail();

        $html = app(DocumentService::class)->renderTemplate($template, $order);

        $this->assertStringContainsString('Счёт на оплату № '.$order->number, $html);
        $this->assertStringContainsString($tenant->name, $html);
        $this->assertStringContainsString($order->client->name, $html);
        $this->assertStringContainsString('+7 900 000-00-00', $html);
        $this->assertStringContainsString('zakaz@example.com', $html);
        $this->assertStringContainsString('Дата: '.now()->format('d.m.Y'), $html);
        $this->assertStringContainsString('Доставка после 18:00', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    public function test_sums_are_rendered_in_roubles_with_the_balance_due(): void
    {
        [$owner, $tenant] = $workspace = $this->createWorkspace();
        $order = $this->orderWithTwoItems($workspace);
        $template = $tenant->documentTemplates()->where('type', 'invoice')->firstOrFail();

        $html = app(DocumentService::class)->renderTemplate($template, $order);

        $this->assertStringContainsString('11 500,00 ₽', $html); // total
        $this->assertStringContainsString('5 000,00 ₽', $html); // prepayment
        // The balance due: total − prepayment (spec §5 rule 6, criterion 11.8).
        $this->assertStringContainsString('6 500,00 ₽', $html);
        $this->assertStringNotContainsString('11500', $html);
    }

    public function test_items_rows_become_the_rows_of_the_table(): void
    {
        [$owner, $tenant] = $workspace = $this->createWorkspace();
        $order = $this->orderWithTwoItems($workspace);
        $template = $tenant->documentTemplates()->where('type', 'act')->firstOrFail();

        $html = app(DocumentService::class)->renderTemplate($template, $order);

        $this->assertSame(2, substr_count($html, '<tr><td>Стол</td>'));
        // Every row: name, qty, unit price, row sum.
        $this->assertSame(2, substr_count(
            $html,
            '<tr><td>Стол</td><td>1</td><td class="amount">5 750,00 ₽</td><td class="amount">5 750,00 ₽</td></tr>',
        ));
        $this->assertStringContainsString('<tbody><tr><td>Стол</td>', $html);
    }

    public function test_a_fractional_qty_is_rendered_like_on_the_screens(): void
    {
        [$owner, $tenant] = $workspace = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);
        // Доли в позициях больше не создаются (штуки — целые), но остались в
        // старых заказах — рендер должен показывать их как на экранах.
        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 3]]);
        $order->items()->update(['qty' => 2.5]);
        $template = $tenant->documentTemplates()->where('type', 'act')->firstOrFail();

        $html = app(DocumentService::class)->renderTemplate($template, $order);

        $this->assertStringContainsString('<td>2,5</td>', $html);
    }

    public function test_missing_values_become_empty_strings(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);
        // The order without a client and a due date.
        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $order->update(['client_id' => null]);
        $template = $tenant->documentTemplates()->where('type', 'invoice')->firstOrFail();

        $html = app(DocumentService::class)->renderTemplate($template, $order);

        $this->assertStringNotContainsString('{{', $html);
        $this->assertStringContainsString('К оплате:', $html);
    }

    public function test_the_requisites_of_the_workshop_are_substituted(): void
    {
        [$owner, $tenant] = $workspace = $this->createWorkspace();
        $order = $this->orderWithTwoItems($workspace);

        // The requisites are filled on the settings screen (spec §8.5).
        $tenant->update(['settings' => [
            'requisites' => [
                'inn' => '770012345678',
                'kpp' => '770001001',
                'address' => '123456, г. Москва, ул. Примерная, д. 1',
                'phone' => '+7 495 000-11-22',
                'bank' => 'АО «Банк»',
                'bik' => '044525000',
                'account' => '40702810000000012345',
                'cor_account' => '30101810000000000000',
            ],
        ]]);
        $order->refresh();

        $template = $tenant->documentTemplates()->create([
            'type' => 'invoice',
            'name' => 'Счёт с реквизитами',
            'body' => 'ИНН {{tenant.inn}} КПП {{tenant.kpp}} {{tenant.address}} {{tenant.phone}}'
                .' {{tenant.bank}} БИК {{tenant.bik}} {{tenant.account}} {{tenant.cor_account}}',
            'is_default' => false,
        ]);

        $html = app(DocumentService::class)->renderTemplate($template, $order);

        $this->assertStringContainsString('ИНН 770012345678 КПП 770001001', $html);
        $this->assertStringContainsString('123456, г. Москва, ул. Примерная, д. 1', $html);
        $this->assertStringContainsString('+7 495 000-11-22', $html);
        $this->assertStringContainsString('АО «Банк» БИК 044525000 40702810000000012345', $html);
    }

    public function test_the_unfilled_requisites_become_empty_strings(): void
    {
        [$owner, $tenant] = $workspace = $this->createWorkspace();
        $order = $this->orderWithTwoItems($workspace);
        $template = $tenant->documentTemplates()->create([
            'type' => 'invoice',
            'name' => 'Счёт с шапкой',
            'body' => 'БИК {{tenant.bik}} {{tenant.account}}',
            'is_default' => false,
        ]);

        $html = app(DocumentService::class)->renderTemplate($template, $order);

        $this->assertStringNotContainsString('{{', $html);
    }

    public function test_items_rows_full_add_the_number_and_the_unit(): void
    {
        [$owner, $tenant] = $workspace = $this->createWorkspace();
        $order = $this->orderWithTwoItems($workspace);
        $template = $tenant->documentTemplates()->create([
            'type' => 'invoice',
            'name' => 'Классический счёт',
            'body' => '<tbody>{{items.rows_full}}</tbody>',
            'is_default' => false,
        ]);

        $html = app(DocumentService::class)->renderTemplate($template, $order);

        // The classic invoice: №, name, qty, unit, price, sum (spec §8.5).
        $this->assertSame(1, substr_count(
            $html,
            '<tr><td class="c">1</td><td>Стол</td><td class="r">1</td><td class="c">шт</td>'
            .'<td class="r">5 750,00 ₽</td><td class="r">5 750,00 ₽</td></tr>',
        ));
        $this->assertSame(1, substr_count(
            $html,
            '<tr><td class="c">2</td><td>Стол</td><td class="r">1</td><td class="c">шт</td>'
            .'<td class="r">5 750,00 ₽</td><td class="r">5 750,00 ₽</td></tr>',
        ));
    }

    public function test_the_prepayment_line_is_shown_only_when_there_is_one(): void
    {
        [$owner, $tenant] = $workspace = $this->createWorkspace();
        // orderWithTwoItems keeps a prepayment of 5 000 ₽ (spec §5 rule 6).
        $paid = $this->orderWithTwoItems($workspace);
        $template = $tenant->documentTemplates()->create([
            'type' => 'invoice',
            'name' => 'Счёт с предоплатой',
            'body' => '<div class="totals">{{order.prepayment_row}}</div>',
            'is_default' => false,
        ]);
        $service = app(DocumentService::class);

        $html = $service->renderTemplate($template, $paid);
        $this->assertStringContainsString(
            '<div class="row"><span>Внесена предоплата:</span><span>5 000,00 ₽</span></div>',
            $html,
        );

        // Without a prepayment there is no line at all — the invoice is not
        // decorated with «Внесена предоплата: 0,00 ₽».
        [$owner2, $tenant2] = $workspace2 = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant2);
        $unpaid = $this->createOrder($owner2, $tenant2, [['product_id' => $product->id, 'qty' => 1]]);
        $template2 = $tenant2->documentTemplates()->create([
            'type' => 'invoice',
            'name' => 'Счёт с предоплатой',
            'body' => '<div class="totals">{{order.prepayment_row}}</div>',
            'is_default' => false,
        ]);

        $html = $service->renderTemplate($template2, $unpaid);
        $this->assertStringNotContainsString('Внесена предоплата', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    public function test_items_count_and_the_total_in_words_are_substituted(): void
    {
        [$owner, $tenant] = $workspace = $this->createWorkspace();
        $order = $this->orderWithTwoItems($workspace);
        $template = $tenant->documentTemplates()->create([
            'type' => 'invoice',
            'name' => 'Счёт с прописью',
            'body' => 'Всего наименований {{items.count}}, на сумму {{order.total}}. {{order.total_words}}',
            'is_default' => false,
        ]);

        $html = app(DocumentService::class)->renderTemplate($template, $order);

        // Total 11 500 ₽ of the two positions.
        $this->assertStringContainsString('Всего наименований 2, на сумму 11 500,00 ₽.', $html);
        $this->assertStringContainsString('Одиннадцать тысяч пятьсот рублей 00 копеек', $html);
    }
}
