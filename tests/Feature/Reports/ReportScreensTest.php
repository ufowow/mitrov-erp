<?php

namespace Tests\Feature\Reports;

use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * The HTML screen of the profit report (spec §8.5, criterion 11.9): the period
 * presets, the summary, the orders with their margins and the breakdown of the
 * expanded order. The money is rendered from the keys the server put into the
 * response — without the right a key is absent at all (spec §6.3, criterion
 * 11.5, see DECISIONS 37/45).
 */
class ReportScreensTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    /**
     * Two orders of the previous week: a profitable one and a zero-margin one
     * with the suggested price of rule 4 (spec §5). Today is 2026-12-09, so
     * the default period «прошлая неделя» is 2026-11-30…2026-12-06.
     *
     * @return array{0: User, 1: Tenant, 2: Order, 3: Order}
     */
    protected function periodFixture(): array
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);
        $cheap = $this->cheapProduct($tenant);

        $this->travelTo(Carbon::parse('2026-12-03 12:00:00'));
        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $lowOrder = $this->createOrder($owner, $tenant, [['product_id' => $cheap->id, 'qty' => 1]]);
        $this->travelTo(Carbon::parse('2026-12-09 12:00:00'));

        return [$owner, $tenant, $order, $lowOrder];
    }

    public function test_the_owner_sees_the_period_the_summary_and_the_orders(): void
    {
        [$owner, $tenant, $order, $lowOrder] = $this->periodFixture();

        $this->actAsMember($owner, $tenant)
            ->get('/reports')
            ->assertOk()
            ->assertSee('Прибыль')
            ->assertSee('Отчёт за период')
            // The last week is the default of the screen: Nov, 30 — Dec, 6.
            ->assertSee('30.11.2026')
            ->assertSee('06.12.2026')
            ->assertSee('Заказов')
            ->assertSee('Выручка')
            ->assertSee('10 150,00') // revenue of the period
            ->assertSee('8 800,00') // cost of the period
            ->assertSee('1 350,00') // profit of the period
            ->assertSee('13,3 %') // margin of the period
            ->assertSee($order->number)
            ->assertSee($lowOrder->number)
            ->assertSee('5 750,00'); // total of the order
    }

    public function test_presets_switch_the_period(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 12:00:00'));
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);
        // The order of today: of this month, but neither the last week nor the last month.
        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);

        $response = $this->actAsMember($owner, $tenant)->get('/reports?preset=this_month')->assertOk();

        $response->assertSee('01.12.2026')
            ->assertSee('31.12.2026')
            ->assertSee($order->number)
            ->assertSee('5 750,00');
        $this->assertMatchesRegularExpression('#preset=this_month"[^>]*bg-brand-orange#', $response->getContent());

        $response = $this->actAsMember($owner, $tenant)->get('/reports?preset=last_month')->assertOk();

        $response->assertSee('01.11.2026')
            ->assertSee('30.11.2026')
            ->assertSee('Заказов в периоде нет');
        $this->assertMatchesRegularExpression('#preset=last_month"[^>]*bg-brand-orange#', $response->getContent());
    }

    public function test_the_custom_period_takes_dates_from_the_form(): void
    {
        [$owner, $tenant, $order] = $this->periodFixture();

        $response = $this->actAsMember($owner, $tenant)
            ->get('/reports?preset=custom&from=2026-12-03&to=2026-12-03')
            ->assertOk();

        $response->assertSee('Свой период')
            ->assertSee('03.12.2026')
            ->assertSee('Применить')
            ->assertSee('value="2026-12-03"', false)
            ->assertSee($order->number)
            ->assertSee('5 750,00');
        $this->assertMatchesRegularExpression('#preset=custom[^"]*"[^>]*bg-brand-orange#', $response->getContent());

        // Фидбек п. 10: чип «Свой период» раскрывает форму дат на любом пресете —
        // поля и «Применить» в разметке страницы сразу.
        $this->actAsMember($owner, $tenant)
            ->get('/reports')
            ->assertOk()
            ->assertSee('id="period-from" name="from" type="date"', false)
            ->assertSee('x-on:click.prevent="customOpen = ! customOpen"', false)
            ->assertSee('x-show="customOpen"', false);

        // The dates are required: back with the error (the form of the screen).
        $this->actAsMember($owner, $tenant)
            ->get('/reports?preset=custom', ['referer' => route('reports.index')])
            ->assertRedirect(route('reports.index'))
            ->assertSessionHasErrors('from');
    }

    public function test_the_low_margin_order_is_highlighted_with_the_suggested_price(): void
    {
        [$owner, $tenant] = $this->periodFixture();

        $this->actAsMember($owner, $tenant)
            ->get('/reports')
            ->assertOk()
            ->assertSee('Предложение: цена с наценкой 30 %: 5 750,00 ₽')
            ->assertSee('text-status-danger', false); // the margin of the order is highlighted
    }

    public function test_a_member_without_finance_rights_sees_no_cost_and_no_profit(): void
    {
        [$owner, $tenant] = $this->periodFixture();
        // finance.reports without the financial rights: the screen is open, the money is not.
        $member = $this->memberWithRole($tenant, ['orders.view' => 'all', 'finance.reports' => 'all']);

        $this->actAsMember($member, $tenant)
            ->get('/reports')
            ->assertOk()
            ->assertSee('10 150,00') // revenue
            ->assertSee('5 750,00') // total of the order (orders.view «all»)
            ->assertDontSee('8 800,00') // cost of the period
            ->assertDontSee('1 350,00') // profit
            ->assertDontSee('13,3 %')
            ->assertDontSee('Себестоимость')
            ->assertDontSee('Маржа')
            ->assertDontSee('Предложение');
    }

    public function test_a_member_with_view_cost_but_without_view_profit_sees_no_profit(): void
    {
        [$owner, $tenant] = $this->periodFixture();
        // The manager of the preset (§6.4) has no finance rights at all and gets
        // 403 — the report with the cost but without finance.view_profit is the
        // closest role the screen can render.
        $member = $this->memberWithRole($tenant, [
            'orders.view' => 'all',
            'finance.reports' => 'all',
            'finance.view_cost' => 'all',
        ]);

        $this->actAsMember($member, $tenant)
            ->get('/reports')
            ->assertOk()
            ->assertSee('Себестоимость')
            ->assertSee('8 800,00') // cost of the period
            ->assertDontSee('1 350,00') // profit
            ->assertDontSee('13,3 %')
            ->assertDontSee('Маржа')
            ->assertDontSee('Предложение');
    }

    public function test_the_screen_is_closed_without_finance_reports(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        // The presets of the spec without finance.reports (§6.3, §6.4).
        foreach (['Исполнитель', 'Менеджер', 'Кладовщик'] as $presetName) {
            $member = $this->addMember($tenant, $this->roleByName($tenant, $presetName));
            $this->actAsMember($member, $tenant)->get('/reports')->assertForbidden();
        }
    }

    public function test_the_breakdown_opens_in_a_modal_and_the_data_comes_by_json(): void
    {
        // Фидбек п. 5: клик по строке заказа открывает разбивку в модалке —
        // страница не перезагружается, данные приходят JSON'ом (?order=ID).
        [$owner, $tenant, $order] = $this->periodFixture();

        $this->actAsMember($owner, $tenant)
            ->get('/reports')
            ->assertOk()
            // Строка кликабельна и тянет данные без перезагрузки.
            ->assertSee('open('.$order->id.')', false)
            ->assertSee('fetch(', false)
            ->assertSee('/reports?preset=', false)
            ->assertSee('$dispatch(\'open-modal\', \'report-order\')', false);

        // Данные разбивки — JSON с того же маршрута (тот же payload, что у API).
        $breakdown = $this->actAsMember($owner, $tenant)
            ->get('/reports?order='.$order->id, ['Accept' => 'application/json'])
            ->assertOk()
            ->json('breakdown');

        $this->assertSame($order->number, $breakdown['number']);
        $this->assertSame('Стол', $breakdown['items'][0]['product_name']);
        $this->assertSame(575000, $breakdown['total']); // line total and the total of the order
        $this->assertSame(440000, $breakdown['items'][0]['line_cost']); // line cost of the order
        $this->assertSame(135000, $breakdown['items'][0]['line_profit']); // line profit of the order
        $this->assertSame(0.235, round($breakdown['margin'], 3)); // margin of the order
    }

    public function test_the_top_of_the_products_shows_the_sums_of_the_period(): void
    {
        // Этап 14: агрегат позиций заказов — «Стол» 5 750 ₽, «Стол по себестоимости» 4 400 ₽.
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);
        $cheap = $this->cheapProduct($tenant);

        $this->travelTo(Carbon::parse('2026-12-03 12:00:00'));
        $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $this->createOrder($owner, $tenant, [['product_id' => $cheap->id, 'qty' => 1]]);
        $this->travelTo(Carbon::parse('2026-12-09 12:00:00'));

        $response = $this->actAsMember($owner, $tenant)->get('/reports')->assertOk();

        $content = $response->getContent();
        $tablePos = mb_strpos($content, 'Топ изделий');
        $this->assertNotFalse($tablePos);

        // Спойлер (фидбек): секция свёрнута, пока изделие не выбрано.
        $this->assertStringContainsString('<details id="top-products"', $content);
        $this->assertDoesNotMatchRegularExpression('#<details[^>]*\sopen[^>]*>#', $content);

        // Обе позиции блока с суммами позиций; лидер раньше (сортировка по сумме).
        $table = mb_substr($content, $tablePos);
        $this->assertStringContainsString('5 750,00', $table);
        $this->assertStringContainsString('4 400,00', $table);
        $this->assertLessThan(mb_strpos($table, 'Стол по себестоимости'), mb_strpos($table, 'Стол</a>'));

        // Клик по имени ведёт на продажи одного изделия с тем же периодом.
        $this->assertStringContainsString('product='.$product->id, $table);
    }

    public function test_the_product_filter_of_the_deep_link_shows_the_single_product(): void
    {
        // Этап 14: кнопка «Продажи» в карточке изделия ведёт сюда с ?product=ID.
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);
        $cheap = $this->cheapProduct($tenant);

        $this->travelTo(Carbon::parse('2026-12-03 12:00:00'));
        $order = $this->createOrder($owner, $tenant, [['product_id' => $product->id, 'qty' => 1]]);
        $cheapOrder = $this->createOrder($owner, $tenant, [['product_id' => $cheap->id, 'qty' => 1]]);
        $this->travelTo(Carbon::parse('2026-12-09 12:00:00'));

        $filtered = $this->actAsMember($owner, $tenant)
            ->get('/reports?product='.$product->id)
            ->assertOk()
            ->assertSee('Продажи: Стол')
            ->assertSee('5 750,00')
            ->assertSee('Показать все изделия')
            // Фидбек: сброс фильтра без перезагрузки — fetch той же страницы,
            // спойлер не закрывается (меняются только внутренности блоков).
            ->assertSee('x-on:click.prevent="showAll($event)"', false)
            ->assertSee('getElementById(\'report-orders\')', false)
            // Пресеты периода сохраняют фильтр изделия.
            ->assertSee('preset=this_month&amp;product='.$product->id, false)
            // Список заказов фильтруется по изделию (фидбек): только заказы с ним.
            ->assertSee($order->number)
            ->assertDontSee($cheapOrder->number)
            ->assertDontSee('Стол по себестоимости');

        // Спойлер раскрыт под фильтром, секция выбранного изделия открыта.
        $this->assertMatchesRegularExpression('#<details id="top-products"[^>]*\sopen[^>]*>#', $filtered->getContent());

        // Сброс фильтра возвращает топ и все заказы периода.
        $this->actAsMember($owner, $tenant)
            ->get('/reports?preset=custom&from=2026-12-01&to=2026-12-31')
            ->assertOk()
            ->assertSee('Топ изделий')
            ->assertSee('Стол по себестоимости')
            ->assertSee($cheapOrder->number);
    }

    public function test_a_product_of_another_workspace_is_not_found(): void
    {
        // Изоляция (spec §13): чужое изделие в deep link не открывается.
        [$owner, $tenant] = $this->createWorkspace();
        [, $otherTenant] = $this->createWorkspace();
        [$otherProduct] = $this->createPricedProduct($otherTenant);

        $this->actAsMember($owner, $tenant)
            ->get('/reports?product='.$otherProduct->id)
            ->assertNotFound();
    }

    public function test_the_sales_button_of_the_product_card_follows_the_finance_right(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        [$product] = $this->createPricedProduct($tenant);

        // Владелец с finance.reports: карточка получает флаг кнопки.
        $this->actAsMember($owner, $tenant)
            ->getJson('/products/'.$product->id)
            ->assertOk()
            ->assertJsonPath('data.can_see_sales', true);

        // Исполнитель с products.view, но без finance.reports — флага нет.
        $executor = $this->memberWithRole($tenant, ['products.view' => 'all', 'orders.view' => 'own']);

        $this->actAsMember($executor, $tenant)
            ->getJson('/products/'.$product->id)
            ->assertOk()
            ->assertJsonPath('data.can_see_sales', false);
    }

    public function test_the_reports_navigation_is_active(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $response = $this->actAsMember($owner, $tenant)->get('/reports')->assertOk();

        $response->assertSee(route('reports.index'));

        // The item of the mobile menu «Прибыль» is marked as the current one
        // (MITROV §2: the accent of the active item is the brand orange).
        $this->assertMatchesRegularExpression('#href="[^"]*reports"[^>]*text-brand-orange#', $response->getContent());
    }
}
