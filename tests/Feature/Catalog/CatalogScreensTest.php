<?php

namespace Tests\Feature\Catalog;

use App\Models\Client;
use App\Models\Material;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesOrders;
use Tests\Concerns\CreatesWorkspace;
use Tests\TestCase;

/**
 * HTML screens of the catalog (spec §8.2, §8.3): the owner sees everything,
 * the storekeeper sees the stock without purchase prices, the worker has no
 * products screen; mutations work from the HTML forms too.
 */
class CatalogScreensTest extends TestCase
{
    use CreatesOrders, CreatesWorkspace, RefreshDatabase;

    public function test_owner_sees_clients_stock_and_products_screens(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $client = Client::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Иван Петров']);
        $material = Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Труба 40×40',
            'unit' => 'м',
            'price' => 25000,
            'stock_qty' => 1,
            'min_stock_qty' => 5,
        ]);
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Кресло']);

        $this->actAsMember($owner, $tenant)
            ->get('/clients')
            ->assertOk()
            ->assertSee('Клиенты')
            ->assertSee('Иван Петров')
            ->assertSee('Добавить')
            // Правка клиента — из карточки (?edit собирается на клиенте).
            ->assertSee('/clients?edit=', false);

        $this->actAsMember($owner, $tenant)
            ->get('/stock')
            ->assertOk()
            ->assertSee('Заканчивается')
            ->assertSee('Ниже минимума')
            ->assertSee('Приход')
            ->assertSee('Труба 40×40')
            ->assertSee('Добавить материал')
            ->assertSee('name="price"', false)
            ->assertSee('name="material_id"', false);

        $this->actAsMember($owner, $tenant)
            ->get('/products')
            ->assertOk()
            ->assertSee('Изделия')
            ->assertSee('Кресло')
            ->assertSee('Добавить изделие')
            // Карточка: строка изделия кликабельна, кнопки «Изменить» больше нет.
            ->assertSee('data-product-row', false)
            ->assertSee('open-product-card', false)
            ->assertDontSee(route('products.index', ['edit' => $product->id]), false);
    }

    public function test_price_labels_name_the_unit_basis(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Труба 40×40',
            'unit' => 'м',
            'purchase_unit' => 'т',
            'factor_to_base' => 434.782,
            'price' => 10000, // 100 ₽ за расходную (м)
        ]);

        $this->actAsMember($owner, $tenant)
            ->get('/stock')
            ->assertOk()
            // Базис ввода цены — выбирается: закупают партиями (фидбек 2026-12-18),
            // сервер получает цену уже за расходную единицу.
            ->assertSee('Цена закупки, ₽')
            ->assertSee('name="price_basis"', false)
            ->assertSee('за закупочную')
            ->assertSee('за расходную')
            // У материала с конвертацией по умолчанию закупочный базис.
            ->assertSee("basis === 'purchase'", false)
            // Цена прихода: базис следует единице ввода (расходные/закупочные).
            ->assertSee("'Цена за ' + purchaseUnit + ', ₽'", false)
            ->assertSee("'Цена за ' + (baseUnit || 'единицу') + ', ₽'", false);
    }

    public function test_product_card_opens_for_create_and_edit(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $material = Material::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Труба 40×40']);
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Кресло']);
        $this->addMaterialLine($product, $material->id, 2);
        $this->addWorkLine($product, $tenant, 2);

        $this->actAsMember($owner, $tenant)
            ->get('/products?create=1')
            ->assertOk()
            ->assertSee('Новое изделие')
            ->assertSee('type="range"', false)
            // Явные индексы в именах полей (materials[0][material_id]) — авто-индекс
            // [] разъезжал пары «материал + количество» и ломал создание (см. CatalogCrudTest).
            ->assertSee('materials[${index}][material_id]', false)
            ->assertSee('operations[${index}][operation_id]', false)
            // Часов работы как отдельного поля больше нет (дополнение №1 §1.4).
            ->assertDontSee('name="labor_hours"', false);

        // Редактирование теперь в карточке (ProductCardTest); на экране — только создание.
        $this->actAsMember($owner, $tenant)
            ->get('/products')
            ->assertOk()
            ->assertSee('Кресло')
            ->assertDontSee('name="labor_hours"', false);
    }

    public function test_storekeeper_sees_stock_without_purchase_prices(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $member = $this->addMember($tenant, $this->roleByName($tenant, 'Кладовщик'));
        Material::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Труба 40',
            'unit' => 'м',
            'price' => 25000,
            'stock_qty' => 1,
            'min_stock_qty' => 5,
        ]);

        $this->actAsMember($member, $tenant)
            ->get('/stock')
            ->assertOk()
            ->assertSee('Труба 40')
            ->assertSee('Ниже минимума')
            ->assertSee('Приход')
            ->assertDontSee('name="price"', false);

        // Without finance rights the nomenclature editing is hidden as well.
        $this->actAsMember($member, $tenant)->get('/stock')->assertDontSee('Добавить материал');

        // Products are outside the storekeeper's scope (no products.view).
        $this->actAsMember($member, $tenant)->get('/products')->assertForbidden();
        $this->actAsMember($member, $tenant)->get('/clients')->assertForbidden();
    }

    public function test_worker_without_products_view_gets_forbidden_on_products(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $member = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));

        $this->actAsMember($member, $tenant)->get('/products')->assertForbidden();
        $this->actAsMember($member, $tenant)->get('/stock')->assertForbidden();
    }

    public function test_client_is_created_from_html_form(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $this->actAsMember($owner, $tenant)->get('/clients');

        $this->actAsMember($owner, $tenant)
            ->post('/clients', ['name' => 'Иван Петров', 'phone' => '+7 900 000-00-00'])
            ->assertRedirect('/clients')
            ->assertSessionHas('success');

        $client = Client::query()->where('tenant_id', $tenant->id)->sole();
        $this->assertSame('+7 900 000-00-00', $client->phone);

        $this->actAsMember($owner, $tenant)
            ->get('/clients')
            ->assertOk()
            ->assertSee('Иван Петров')
            ->assertSee('создан');
    }

    public function test_client_row_opens_the_view_modal(): void
    {
        // Фидбек п. 8: клик по строке клиента — просмотр в модалке с заметкой;
        // «Изменить» и «Удалить» — внутри модалки (route с плейсхолдером :id,
        // конкретный id подставляется на клиенте), кнопок в строках нет.
        [$owner, $tenant] = $this->createWorkspace();
        $client = Client::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Иван Петров',
            'phone' => '+7 900 123-45-67',
            'note' => 'Позвонить перед отгрузкой',
        ]);

        $this->actAsMember($owner, $tenant)
            ->get('/clients')
            ->assertOk()
            // Строка кликабельна, модалка слушает событие.
            ->assertSee("open-client-card', {$client->id}", false)
            ->assertSee('x-on:open-client-card.window', false)
            // Данные клиента едут в модалку со страницы, заметка тоже
            // (кириллица в payload экранирована @js — проверяем поле note).
            ->assertSee('+7 900 123-45-67', false)
            ->assertSee('note', false)
            // Кнопка «Изменить» в модалке ведёт на страницу правки (?edit собирается на клиенте).
            ->assertSee("/clients?edit=' + current.id", false)
            // Удаление — тоже в модалке, форма DELETE с плейсхолдером вместо id.
            ->assertSee(route('clients.destroy', ':id'), false)
            // В строках списка кнопок нет: конкретный URL удаления не встречается.
            ->assertDontSee(route('clients.destroy', $client), false);
    }

    public function test_stock_forms_use_half_unit_steps_for_price_and_quantities(): void
    {
        // Фидбек пп. 1–2: количества с шагом 0,5; цены — до копеек (округление цены убрано);
        // доли (мин. остаток, партия) остаются мелкими.
        [$owner, $tenant] = $this->createWorkspace();
        Material::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Труба 40×40', 'unit' => 'м']);

        $this->actAsMember($owner, $tenant)
            ->get('/stock')
            ->assertOk()
            ->assertSee('id="receive-qty" name="qty" type="number" step="0.5"', false)
            ->assertSee('id="receive-price" type="number" min="0" step="0.01"', false)
            ->assertSee('id="material-price" type="number" min="0" step="0.01"', false)
            // Доли: минимальный остаток и размер партии.
            ->assertSee('name="min_stock_qty" type="number" min="0" step="0.001"', false)
            ->assertSee('name="lot_size" type="number" min="0" step="0.001"', false);
    }

    public function test_material_is_created_from_html_form(): void
    {
        [$owner, $tenant] = $this->createWorkspace();

        $this->actAsMember($owner, $tenant)->get('/stock');

        // The price is entered in rubles and arrives as kopecks (spec §4).
        $this->actAsMember($owner, $tenant)
            ->post('/materials', [
                'name' => 'Труба 40×40',
                'unit' => 'м',
                'price' => 25000,
                'min_stock_qty' => 5,
                'lot_size' => 6,
            ])
            ->assertRedirect('/materials')
            ->assertSessionHas('success');

        $material = Material::query()->where('tenant_id', $tenant->id)->sole();
        $this->assertSame(25000, $material->price);
        $this->assertSame(0.0, (float) $material->stock_qty);
        $this->assertSame(0, $material->movements()->count());
    }

    public function test_product_with_composition_is_created_from_html_form(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $material = Material::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Труба 40×40']);

        $this->actAsMember($owner, $tenant)->get('/products?create=1');

        $work = $this->workOperation($tenant);

        $this->actAsMember($owner, $tenant)
            ->post('/products', [
                'name' => 'Кресло',
                'markup_percent' => 30,
                'materials' => [['material_id' => $material->id, 'qty' => '2']],
                'operations' => [['operation_id' => $work->id, 'qty' => '2']],
            ])
            ->assertRedirect('/products')
            ->assertSessionHas('success');

        $product = Product::query()->where('tenant_id', $tenant->id)->sole();
        $this->assertSame([$material->id], $product->materialLines()->pluck('material_id')->all());
        $this->assertSame(2.0, (float) $product->materialLines()->first()->qty);
        $this->assertSame([$work->id], $product->operationLines()->pluck('operation_id')->all());
    }
}
