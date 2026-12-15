# Карточка изделия в модалке (Trello-style) — план имплементации

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Клик по строке изделия открывает карточку-модалку (просмотр + «Изменить» внутри); та же карточка открывается по имени изделия в таблице позиций заказа.

**Architecture:** Один Blade-партиал `products/_card.blade.php` (Alpine-компонент `productCard`) + JS-файл `resources/js/product-card.js`. Два новых GET-эндпоинта: JSON изделия и HTML-фрагмент редактора (существующий партиал `products._editor`). Сохранение/удаление — fetch на существующие PATCH/DELETE. Спека: `docs/superpowers/specs/2026-12-15-product-card-modal-design.md`.

**Tech Stack:** Laravel (Blade-контроллеры), Alpine.js 3, Tailwind CSS 3, PHPUnit. Никаких новых зависимостей.

## Global Constraints

- Отвечать на русском, UI-тексты через `__()` с русским литералом-ключом (как в существующем коде).
- Деньги в JSON — копейки; на клиенте делить на 100 (`toLocaleString('ru-RU')` + ` ₽`).
- Финансовые поля (`cost`, `profit`, `margin`, цены строк состава) — только при `fieldsCostVisible()` / `profitVisible()`; `present()` уже это делает — карточка рендерит только то, что пришло.
- Создание изделия (?create=1), доска заказов (orders/index), справочники, пересчёт плановых цен — не трогать.
- Коммит-сообщения в стиле репозитория: `feat(ui): …` / `refactor(products): …` по-русски, в конце `Co-Authored-By: Claude <noreply@anthropic.com>` (правило памяти: коммитить можно — план это явная просьба; каждый таск заканчивается коммитом).

---

### Task 1: JSON-эндпоинт `GET /products/{product}`

**Files:**
- Modify: `routes/web.php` (группа products, после `destroy`)
- Modify: `app/Http/Controllers/ProductController.php` (новый метод `show`)
- Create: `tests/Feature/Catalog/ProductCardTest.php`

**Interfaces:**
- Consumes: `ProductController::present(Product, ?Authenticatable): array` (существует), `CustomFields::defs(Tenant, string): Collection`, `$user->can('products.edit')`.
- Produces: `GET /products/{product}` → JSON `{ data: { ...present(), field_defs: [{key, label, type, options, required}], can_edit: bool } }`, имя роута `products.show`. Task 4/5/6 читают `data`, `data.field_defs`, `data.can_edit`.

- [ ] **Step 1: Написать падающие тесты**

Создать `tests/Feature/Catalog/ProductCardTest.php`:

```php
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
```

- [ ] **Step 2: Запустить, убедиться в падении**

Run: `./vendor/bin/phpunit tests/Feature/Catalog/ProductCardTest.php`
Expected: FAIL — 404 на `GET /products/{id}` (роута нет).

- [ ] **Step 3: Добавить роут**

В `routes/web.php` после строки `Route::delete('/products/{product}', ...)` добавить:

```php
    // The JSON of one product for the card (the modal of the products and
    // order screens); the financial fields are cut in the controller.
    Route::get('/products/{product}', [ProductController::class, 'show'])
        ->middleware('can:products.view')->name('products.show');
```

- [ ] **Step 4: Метод `show` в контроллере**

В `app/Http/Controllers/ProductController.php` после `destroy()` добавить:

```php
    /**
     * The JSON of one product for the card: the presented data plus the
     * definitions of the custom fields (their labels are needed by the
     * view mode) and the right to edit.
     */
    public function show(Request $request, Product $product): JsonResponse
    {
        $tenant = $this->requireTenant();
        $product->load(['lines.material', 'lines.operation']);
        $user = $request->user();

        $data = $this->present($product, $user);
        $data['field_defs'] = CustomFields::defs($tenant, CustomFieldDef::ENTITY_PRODUCT)
            ->map(fn (CustomFieldDef $def): array => [
                'key' => $def->key,
                'label' => $def->label,
                'type' => $def->type,
                'options' => $def->options,
                'required' => (bool) $def->required,
            ])
            ->values()
            ->all();
        $data['can_edit'] = (bool) $user?->can('products.edit');

        return response()->json(['data' => $data]);
    }
```

Импорты `CustomFieldDef`, `CustomFields`, `Material`, `Operation` в файле уже есть.

- [ ] **Step 5: Запустить тесты**

Run: `./vendor/bin/phpunit tests/Feature/Catalog/ProductCardTest.php`
Expected: PASS (3 тестов).

- [ ] **Step 6: Прогнать соседние тесты каталога**

Run: `./vendor/bin/phpunit tests/Feature/Catalog/`
Expected: PASS — роут ничего не сломал.

- [ ] **Step 7: Commit**

```bash
git add routes/web.php app/Http/Controllers/ProductController.php tests/Feature/Catalog/ProductCardTest.php
git commit -m "feat(products): JSON изделия для карточки — финансы по правам"
```

---

### Task 2: HTML-фрагмент редактора `GET /products/{product}/edit` + общий `editorData()`

**Files:**
- Modify: `routes/web.php`
- Modify: `app/Http/Controllers/ProductController.php` (новый метод `edit`, рефакторинг `index` → `editorData()`)
- Modify: `tests/Feature/Catalog/ProductCardTest.php`

**Interfaces:**
- Consumes: партиал `resources/views/products/_editor.blade.php` (ждёт `$product` в форме `present()`, `$materials`, `$operations`, `$fieldDefs`, `$defaultMarkup`, `$lowMarginThreshold`, `$canSeeCost`, `$canSeeProfit`; заметил: `_editor` использует `$money` из @php-блока `products/index` — при standalone-рендере её надо передать).
- Produces: `GET /products/{product}/edit` → HTML-фрагмент `_editor`, роут `products.edit`; protected-метод `editorData(Tenant $tenant, ?Authenticatable $user): array` — один источник данных редактора для `index()` и `edit()`.

- [ ] **Step 1: Падающие тесты**

В `ProductCardTest.php` добавить:

```php
    public function test_editor_fragment_renders_for_member_with_edit_right(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $manager = $this->addMember($tenant, $this->roleByName($tenant, 'Менеджер'));
        $material = Material::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Труба 40×40']);
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Кресло']);
        $this->addMaterialLine($product, $material->id, 2);

        foreach ([$owner, $manager] as $user) {
            $this->actAsMember($user, $tenant)
                ->get("/products/{$product->id}/edit")
                ->assertOk()
                ->assertSee('action="'.route('products.update', $product->id).'"', false)
                ->assertSee('name="name"', false)
                ->assertSee('Труба 40×40')
                // Стоимость материалов без права finance.view_cost не видна:
                // у владельца видна, у менеджера нет.
                ->assertSee('Себестоимость', $user->is($owner));
        }
    }

    public function test_editor_fragment_forbidden_without_edit_right(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $executor = $this->addMember($tenant, $this->roleByName($tenant, 'Исполнитель'));

        $this->actAsMember($executor, $tenant)->get("/products/{$product->id}/edit")->assertForbidden();
    }
```

- [ ] **Step 2: Запустить, убедиться в падении**

Run: `./vendor/bin/phpunit tests/Feature/Catalog/ProductCardTest.php`
Expected: FAIL — 404 на `/products/{id}/edit`.

- [ ] **Step 3: Роут**

В `routes/web.php` сразу после роута `products.show` из Task 1:

```php
    // The HTML fragment of the editor for the card: the same _editor partial
    // as on the screen, rendered for one product.
    Route::get('/products/{product}/edit', [ProductController::class, 'edit'])
        ->middleware('can:products.edit')->name('products.edit');
```

- [ ] **Step 4: `editorData()` + `edit()` в контроллере**

В `ProductController`:

а) Заменить в `index()` ручной набор данных редактора. Текущий кусок:

```php
        return view('products.index', [
            'items' => $products->map(fn (Product $product) => $this->present($product, $user))->all(),
            'editing' => $editing === null ? null : $this->present($editing, $user),
            'materials' => Material::query()->orderBy('name')->get(),
            'operations' => Operation::query()->where('is_active', true)->orderBy('name')->get(),
            // The custom fields of the product (spec §4.4).
            'fieldDefs' => CustomFields::defs($this->requireTenant(), CustomFieldDef::ENTITY_PRODUCT),
            'canEdit' => (bool) $user?->can('products.edit'),
            'canSeeCost' => (bool) $user?->fieldsCostVisible(),
            'canSeeProfit' => (bool) $user?->profitVisible(),
            'lowMarginThreshold' => $this->settings->lowMarginThresholdPercent(),
            'defaultMarkup' => $this->settings->defaultMarkupPercent(),
            'createMode' => (bool) $user?->can('products.edit') && $editing === null && $request->boolean('create'),
        ]);
```

заменить на (ветка `$editing` удаляется — в Task 4; сейчас оставить `editing`/`$editId` как есть, чтобы не сломать вид, но данные брать из `editorData()`):

```php
        return view('products.index', [
            'items' => $products->map(fn (Product $product) => $this->present($product, $user))->all(),
            'editing' => $editing === null ? null : $this->present($editing, $user),
            // The editor data (the reference books, the custom fields, the rights).
            ...$this->editorData($this->requireTenant(), $user),
            'canEdit' => (bool) $user?->can('products.edit'),
            'createMode' => (bool) $user?->can('products.edit') && $editing === null && $request->boolean('create'),
        ]);
```

б) Добавить protected-методы (после `index()`):

```php
    /**
     * The common data of the product editor: the reference books of the
     * materials and operations, the definitions of the custom fields, the
     * calculation settings and the rights to the financial fields — one
     * source for the screen and for the fragment of the card.
     *
     * @return array<string, mixed>
     */
    protected function editorData(Tenant $tenant, ?Authenticatable $user): array
    {
        return [
            'materials' => Material::query()->orderBy('name')->get(),
            'operations' => Operation::query()->where('is_active', true)->orderBy('name')->get(),
            // The custom fields of the product (spec §4.4).
            'fieldDefs' => CustomFields::defs($tenant, CustomFieldDef::ENTITY_PRODUCT),
            'canSeeCost' => (bool) $user?->fieldsCostVisible(),
            'canSeeProfit' => (bool) $user?->profitVisible(),
            'lowMarginThreshold' => $this->settings->lowMarginThresholdPercent(),
            'defaultMarkup' => $this->settings->defaultMarkupPercent(),
        ];
    }

    /**
     * The fragment of the editor for the card (the modal inserts it on the
     * client). `$money` is passed explicitly: on the screen it comes from
     * the @php block of products.index, the fragment is rendered alone.
     */
    public function edit(Product $product): View
    {
        $tenant = $this->requireTenant();
        $user = auth()->user();
        $product->load(['lines.material', 'lines.operation']);

        return view('products._editor', [
            'product' => $this->present($product, $user),
            ...$this->editorData($tenant, $user),
            'money' => fn ($kopecks) => number_format(((int) $kopecks) / 100, 2, ',', ' ').' ₽',
        ]);
    }
```

- [ ] **Step 5: Запустить тесты**

Run: `./vendor/bin/phpunit tests/Feature/Catalog/ProductCardTest.php && ./vendor/bin/phpunit tests/Feature/Catalog/CatalogScreensTest.php`
Expected: PASS — новые тесты зелёные, `test_product_card_opens_for_create_and_edit` (ветка `?edit=`) жив, потому что флоу ещё не удалён.

- [ ] **Step 6: Commit**

```bash
git add routes/web.php app/Http/Controllers/ProductController.php tests/Feature/Catalog/ProductCardTest.php
git commit -m "feat(products): HTML-фрагмент редактора для карточки; editorData() — общий для экрана и фрагмента"
```

---

### Task 3: `_editor` — плейсхолдеры ошибок для AJAX и «Закрыть» как событие

**Files:**
- Modify: `resources/views/products/_editor.blade.php`
- Modify: `resources/views/components/custom-field-inputs.blade.php`
- Modify: `tests/Feature/Catalog/ProductCardTest.php`

**Interfaces:**
- Consumes: разметка `x-input-error` (внутри обёртки).
- Produces: в `_editor` каждый блок ошибок обёрнут в `<div data-error-for="<ключ>">` (пустой контейнер существует всегда — точка вставки для JS из Task 5; ключи: `name`, `photo`, `description`, `materials`, `operations`, `markup_percent`, `fixed_price`, `custom_fields.<key>`); кнопка «Закрыть» диспатчит `close-product-editor` (слушает карточка из Task 4) — ветка `! $isCreate` теперь встречается только в модалке, для формы создания (?create=1) ничего не меняется, там остаётся ссылка «Отмена».

- [ ] **Step 1: Падающий тест**

В `ProductCardTest.php` добавить:

```php
    public function test_editor_fragment_has_error_slots_and_close_event(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Кресло']);

        $this->actAsMember($owner, $tenant)
            ->get("/products/{$product->id}/edit")
            ->assertOk()
            // Точки вставки ошибок валидации для AJAX-сохранения карточки.
            ->assertSee('data-error-for="name"', false)
            ->assertSee('data-error-for="materials"', false)
            ->assertSee('data-error-for="operations"', false)
            // «Закрыть» в карточке не уводит со страницы — диспатчит событие.
            ->assertSee('close-product-editor', false);
    }
```

- [ ] **Step 2: Запустить, убедиться в падении**

Run: `./vendor/bin/phpunit tests/Feature/Catalog/ProductCardTest.php --filter test_editor_fragment_has_error_slots_and_close_event`
Expected: FAIL — `data-error-for` нет в ответе.

- [ ] **Step 3: Обернуть блоки ошибок в `_editor`**

В `resources/views/products/_editor.blade.php` каждую строку вида `<x-input-error :messages="$errors->get('X')" class="mt-2" />` заменить на обёртку (X — соответствующий ключ):

```blade
                    <div data-error-for="name" class="mt-2">
                        <x-input-error :messages="$errors->get('name')" />
                    </div>
```

Заменить по списку: `name` (строка ~137), `photo` (~160), `description` (~175), `materials` (~219), `operations` (~253), `markup_percent` (~282), `fixed_price` (~291). Класс `mt-2` переносится на обёртку, чтобы отступ был и у пустого слота.

- [ ] **Step 4: Слоты ошибок в `custom-field-inputs`**

В `resources/views/components/custom-field-inputs.blade.php` последнюю строку тела цикла заменить:

```blade
            <div data-error-for="custom_fields.{{ $def->key }}" class="mt-2">
                <x-input-error :messages="$errors->get('custom_fields.'.$def->key)" />
            </div>
```

- [ ] **Step 5: «Закрыть» в `_editor` — событие вместо ссылки**

В `_editor.blade.php` (строки ~116–121) заменить:

```blade
        @if (! $isCreate)
            <a href="{{ route('products.index') }}"
               class="text-sm text-ink-secondary hover:text-ink underline">
                {{ __('Закрыть') }}
            </a>
        @endif
```

на:

```blade
        {{-- Редактор встречается вне экрана изделий только внутри карточки:
             «Закрыть» сворачивает форму обратно в просмотр, не уводя со страницы. --}}
        @if (! $isCreate)
            <button type="button" @click="$dispatch('close-product-editor')"
                    class="text-sm text-ink-secondary hover:text-ink underline">
                {{ __('Закрыть') }}
            </button>
        @endif
```

- [ ] **Step 6: Запустить тесты**

Run: `./vendor/bin/phpunit tests/Feature/Catalog/ProductCardTest.php tests/Feature/Catalog/CatalogCrudTest.php tests/Feature/Catalog/CatalogScreensTest.php`
Expected: PASS — фрагмент отдаёт слоты; форма создания (?create=1) не изменилась.

- [ ] **Step 7: Commit**

```bash
git add resources/views/products/_editor.blade.php resources/views/components/custom-field-inputs.blade.php tests/Feature/Catalog/ProductCardTest.php
git commit -m "feat(ui): слоты ошибок валидации в редакторе изделия; «Закрыть» — событие для карточки"
```

---

### Task 4: Карточка (просмотр) + подключение на странице изделий

**Files:**
- Create: `resources/js/product-card.js`
- Modify: `resources/js/app.js`
- Create: `resources/views/products/_card.blade.php`
- Modify: `resources/views/products/index.blade.php`
- Modify: `app/Http/Controllers/ProductController.php` (index: убрать `?edit=`)
- Modify: `tests/Feature/Catalog/CatalogScreensTest.php`

**Interfaces:**
- Consumes: `products.show` (Task 1), `@js($items)` и `$fieldDefs` страницы изделий; стили-токены темы (`bg-surface-card`, `text-ink`, `border-line`, `bg-status-danger` и т.п. — как в существующих видах).
- Produces: Alpine-компонент `productCard` (глобальная регистрация `Alpine.data`); события окна: вход `open-product-card {id}` и `destroy-product {id}`, выход `product-updated {product}` и `product-destroyed {id}`; разметка строки с `data-product-row` / `data-product-name` / `data-product-price`. Партиал подключается `@include('products._card', ['products' => $items, 'fieldDefs' => $fieldDefs])` — Task 6 подключит без аргументов.

- [ ] **Step 1: Обновить тесты экрана изделий (они задают целевое поведение)**

В `tests/Feature/Catalog/CatalogScreensTest.php`:

а) В `test_owner_sees_clients_stock_and_products_screens` заменить строку

```php
            ->assertSee(route('products.index', ['edit' => $product->id]));
```

на

```php
            // Карточка: строка изделия кликабельна, кнопки «Изменить» больше нет.
            ->assertSee('data-product-row', false)
            ->assertSee('open-product-card', false)
            ->assertDontSee(route('products.index', ['edit' => $product->id]), false);
```

б) В `test_product_card_opens_for_create_and_edit` вторую часть (`?edit=`) заменить — флоу уходит, остаётся только создание:

```php
        // Редактирование теперь в карточке (ProductCardTest); на экране — только создание.
        $this->actAsMember($owner, $tenant)
            ->get('/products')
            ->assertOk()
            ->assertSee('Кресло')
            ->assertDontSee('name="labor_hours"', false);
```

(первая часть теста с `?create=1` остаётся без изменений).

- [ ] **Step 2: Запустить, убедиться в падении**

Run: `./vendor/bin/phpunit tests/Feature/Catalog/CatalogScreensTest.php`
Expected: FAIL — `data-product-row` нет, `?edit=`-ссылка есть.

- [ ] **Step 3: JS-компонент `resources/js/product-card.js`**

```js
// Карточка изделия (Trello-style): просмотр и редактирование в модалке.
// Открытие — событие окна open-product-card {id}; если данные изделия уже
// есть на странице (products), view рендерится без запроса, иначе — fetch.
// Сохранение и удаление — fetch на существующие PATCH/DELETE (wantsJson).
export default function productCard(config) {
    return {
        isOpen: false,
        mode: 'view', // 'view' | 'edit'
        product: null,
        fieldDefs: config.fieldDefs ?? [],
        products: config.products ?? [],
        texts: config.texts ?? {},
        editHtml: '',
        loading: false,
        busy: false,
        error: '',
        saveError: '',

        money(kopecks) {
            return kopecks == null
                ? '—'
                : (kopecks / 100).toLocaleString('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₽';
        },

        qty(value) {
            return Number(value).toLocaleString('ru-RU', { maximumFractionDigits: 3 });
        },

        headers() {
            return {
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.head.querySelector('meta[name=csrf-token]').content,
            };
        },

        // detail: {id} — со страницы изделий id ищется в предзагруженных данных.
        openCard(detail) {
            const id = detail?.id ?? detail?.product?.id;
            if (id == null) return;

            const local = this.products.find((p) => p.id === id);
            if (local) {
                this.show(local);
                return;
            }

            this.loading = true;
            fetch('/products/' + id, { headers: this.headers() })
                .then((res) => (res.ok ? res.json() : Promise.reject(res.status)))
                .then((data) => this.show(data.data))
                .catch(() => { this.error = this.texts.openError; })
                .finally(() => { this.loading = false; });
        },

        show(product) {
            this.product = product;
            // Определения своих полей приходят с JSON (orders/show) или заданы на странице.
            if (Array.isArray(product.field_defs) && product.field_defs.length > 0) {
                this.fieldDefs = product.field_defs;
            }
            this.error = '';
            this.saveError = '';
            this.editHtml = '';
            this.mode = 'view';
            this.isOpen = true;
        },

        close() {
            this.isOpen = false;
            this.closeEditor();
        },

        customValue(def) {
            const value = this.product?.custom_fields?.[def.key];
            if (def.type === 'bool') return value ? 'Да' : 'Нет';
            return value == null || value === '' ? '—' : String(value);
        },

        // Наценка или фиксированная цена — по режиму цены изделия.
        priceModeLabel() {
            if (this.product == null) return '';
            return this.product.price_mode === 'fixed'
                ? 'Фиксированная цена'
                : 'Наценка ' + (this.product.markup_percent ?? 0) + ' %';
        },

        // Фокус-цикл внутри модалки (по образцу components/modal.blade.php).
        focusables() {
            const selector = 'a, button, input:not([type=\'hidden\']), textarea, select, [tabindex]:not([tabindex=\'-1\'])';
            return [...this.$root.querySelectorAll(selector)].filter((el) => !el.hasAttribute('disabled'));
        },
        nextFocusable() {
            const list = this.focusables();
            return list[(list.indexOf(document.activeElement) + 1) % list.length] ?? list[0];
        },
        prevFocusable() {
            const list = this.focusables();
            const index = Math.max(0, list.indexOf(document.activeElement)) - 1;
            return list[index] ?? list[list.length - 1];
        },

        // «Изменить»: HTML-фрагмент редактора в модалку (products.edit).
        async openEditor() {
            if (this.product == null) return;
            this.loading = true;
            try {
                const res = await fetch('/products/' + this.product.id + '/edit', {
                    headers: { Accept: 'text/html', ...this.headers() },
                });
                if (! res.ok) throw new Error();
                this.editHtml = await res.text();
                this.saveError = '';
                this.mode = 'edit';
            } catch {
                this.error = this.texts.editError;
            } finally {
                this.loading = false;
            }
        },

        closeEditor() {
            this.mode = 'view';
            this.editHtml = '';
            this.saveError = '';
        },

        // Submit формы редактора перехватывается: обычный POST уводил бы со
        // страницы, карточка сохраняет fetch'ем и остаётся открытой.
        async save(event) {
            const form = event.target;
            form.querySelectorAll('[data-error-for]').forEach((el) => { el.innerHTML = ''; });
            this.saveError = '';
            this.busy = true;
            try {
                // В FormData лежит _method=PATCH (форма редактора) — Laravel сделает update.
                const res = await fetch(form.action, { method: 'POST', headers: this.headers(), body: new FormData(form) });
                if (res.status === 422) {
                    const data = await res.json();
                    this.injectErrors(form, data.errors ?? {});
                    return;
                }
                if (! res.ok) throw new Error();

                const data = await res.json();
                this.product = data.data;
                this.closeEditor();
                // Список изделий обновляет строку (имя/цена) без перезагрузки.
                window.dispatchEvent(new CustomEvent('product-updated', { detail: this.product }));
            } catch {
                this.saveError = this.texts.saveError;
            } finally {
                this.busy = false;
            }
        },

        // Точный ключ валидации (materials.0.material_id) — в свой слот,
        // иначе — в слот базового поля (materials).
        injectErrors(form, errors) {
            for (const [key, messages] of Object.entries(errors)) {
                const slot = form.querySelector('[data-error-for="' + key + '"]')
                    ?? form.querySelector('[data-error-for="' + key.split('.')[0] + '"]');
                if (slot) slot.innerHTML = messages.map((m) => '<p class="text-sm text-status-danger">' + m + '</p>').join('');
            }
        },

        // Удаление: вызывается и кнопкой в карточке, и кнопкой в строке списка
        // (строка шлёт событие destroy-product).
        async destroy(id) {
            id = id ?? this.product?.id;
            if (id == null) return;
            const name = this.product?.id === id ? (this.product?.name ?? '') : '';
            if (! window.confirm((this.texts.confirmDelete ?? 'Удалить :name?').replace(':name', name))) return;

            this.busy = true;
            try {
                const res = await fetch('/products/' + id, { method: 'DELETE', headers: this.headers() });
                if (! res.ok) throw new Error();
                window.dispatchEvent(new CustomEvent('product-destroyed', { detail: { id } }));
                this.close();
            } catch {
                this.error = this.texts.deleteError;
            } finally {
                this.busy = false;
            }
        },
    };
}
```

Все методы компонента (`openEditor`, `save`, `injectErrors`, `destroy`) входят в Task 4 сразу: кнопка «Изменить» в карточке и кнопка «Удалить» в строке списка появляются в этом же таске — висячих вызовов не остаётся. Task 5 добавляет только JSON-тесты PATCH/DELETE и кнопку «Удалить» в теле карточки.

- [ ] **Step 4: Зарегистрировать в `app.js`**

`resources/js/app.js` привести к виду:

```js
import './bootstrap';

import Alpine from 'alpinejs';

import productCard from './product-card';

window.Alpine = Alpine;

Alpine.data('productCard', productCard);

Alpine.start();
```

- [ ] **Step 5: Партиал `resources/views/products/_card.blade.php`**

```blade
{{-- Карточка изделия (Trello-style): затемнение, Esc и клик по фону закрывают.
     $products — данные карточек, когда они уже есть на странице (products.index);
     на orders/show включается без аргументов — данные приносит products.show. --}}

<div x-data="productCard({
        products: @js($products ?? []),
        fieldDefs: @js($fieldDefs ?? []),
        texts: {
            openError: @js(__('Не удалось открыть изделие. Обновите страницу и попробуйте ещё раз.')),
            editError: @js(__('Не удалось открыть форму редактирования.')),
            saveError: @js(__('Не удалось сохранить. Обновите страницу и попробуйте ещё раз.')),
            deleteError: @js(__('Не удалось удалить изделие.')),
            confirmDelete: @js(__('Удалить :what «:name»?', ['what' => mb_lcfirst(term('product', 'Изделие'))])),
        },
     })"
     x-on:open-product-card.window="openCard($event.detail)"
     x-on:close-product-editor.window="closeEditor()"
     x-on:keydown.escape.window="isOpen = false"
     x-on:keydown.tab.prevent="$event.shiftKey || nextFocusable().focus()"
     x-on:keydown.shift.tab.prevent="prevFocusable().focus()">
    <div x-show="isOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:px-0">
        <div x-show="isOpen" class="fixed inset-0 bg-surface-app/75"
             x-on:click="close()"
             x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">
        </div>

        <div x-show="isOpen" class="relative mx-auto mb-6 w-full max-w-2xl rounded-lg bg-surface-card shadow-xl"
             x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-4"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0 translate-y-4">

            {{-- Шапка: название и крестик --}}
            <div class="flex items-start justify-between gap-3 border-b border-line px-5 py-4">
                <h3 class="min-w-0 truncate font-semibold text-lg text-ink" x-text="product?.name ?? '…'"></h3>
                <button type="button" x-on:click="close()" class="shrink-0 text-ink-secondary hover:text-ink" title="{{ __('Закрыть') }}">
                    ✕
                </button>
            </div>

            <p x-show="loading" x-cloak class="px-5 py-3 text-sm text-ink-secondary">{{ __('Загружаем…') }}</p>

            {{-- Просмотр --}}
            <template x-if="product && mode === 'view'">
                <div class="px-5 py-4">
                    <div class="flex items-start gap-4">
                        <img x-show="product.photo_url" :src="product.photo_url" alt=""
                             class="h-24 w-24 shrink-0 rounded-md border border-line object-cover" />
                        <div x-show="! product.photo_url"
                             class="flex h-24 w-24 shrink-0 items-center justify-center rounded-md border border-dashed border-line-input text-ink-secondary">
                            <x-nav-icon name="products" class="h-6 w-6" />
                        </div>

                        <div class="min-w-0 space-y-1">
                            <div class="text-xl font-semibold text-ink" x-text="money(product.price)"></div>
                            <div class="text-sm text-ink-secondary" x-text="priceModeLabel()"></div>

                            {{-- Финансы — только если прислали (права спеки §6.3) --}}
                            <div class="text-sm text-ink-secondary" x-show="product.cost != null">
                                {{ __('Себестоимость') }}: <span class="text-ink" x-text="money(product.cost)"></span>
                            </div>
                            <div class="text-sm text-ink-secondary" x-show="product.profit != null">
                                {{ __('Прибыль') }}: <span class="text-ink" x-text="money(product.profit)"></span>
                                · {{ __('Маржа') }}: <span class="text-ink" x-text="product.margin != null ? (product.margin * 100).toFixed(1) + ' %' : '—'"></span>
                            </div>
                        </div>
                    </div>

                    <p x-show="product.description" class="mt-4 whitespace-pre-line text-sm text-ink" x-text="product.description"></p>

                    {{-- Свои поля (спека §4.4) --}}
                    <template x-if="fieldDefs.length > 0">
                        <dl class="mt-4 space-y-1 text-sm">
                            <template x-for="def in fieldDefs" :key="def.key">
                                <div class="flex items-baseline justify-between gap-3">
                                    <dt class="text-ink-secondary" x-text="def.label"></dt>
                                    <dd class="text-ink" x-text="customValue(def)"></dd>
                                </div>
                            </template>
                        </dl>
                    </template>

                    {{-- Состав --}}
                    <template x-if="product.materials && product.materials.length > 0">
                        <div class="mt-4">
                            <h4 class="text-sm font-semibold text-ink-secondary">{{ __('Материалы') }}</h4>
                            <ul class="mt-1 space-y-0.5 text-sm text-ink">
                                <template x-for="(row, index) in product.materials" :key="index">
                                    <li>
                                        <span x-text="row.name"></span>
                                        — <span x-text="qty(row.qty)"></span> <span class="text-ink-secondary" x-text="row.unit"></span>
                                        <span x-show="row.cost != null" class="text-ink-secondary" x-text="'· ' + money(row.cost)"></span>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </template>

                    <template x-if="product.operations && product.operations.length > 0">
                        <div class="mt-4">
                            <h4 class="text-sm font-semibold text-ink-secondary">{{ __('Операции') }}</h4>
                            <ul class="mt-1 space-y-0.5 text-sm text-ink">
                                <template x-for="(row, index) in product.operations" :key="index">
                                    <li>
                                        <span x-text="row.name"></span>
                                        — <span x-text="qty(row.qty)"></span> <span class="text-ink-secondary" x-text="row.unit"></span>
                                        <span x-show="row.cost != null" class="text-ink-secondary" x-text="'· ' + money(row.cost)"></span>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </template>

                    {{-- Действия — только с правом products.edit (пришло в can_edit) --}}
                    <div class="mt-6 flex flex-wrap items-center gap-3" x-show="product.can_edit">
                        <button type="button" x-on:click="openEditor()"
                                class="inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150">
                            {{ __('Изменить') }}
                        </button>
                    </div>
                </div>
            </template>

            {{-- Редактирование: фрагмент с сервера + баннер ошибки сохранения --}}
            <template x-if="mode === 'edit'">
                <div class="px-5 py-4">
                    <p x-show="saveError" x-text="saveError" x-cloak class="mb-3 rounded-lg bg-status-danger/10 p-3 text-sm text-status-danger"></p>
                    <div x-html="editHtml" @submit.capture.prevent="save($event)"></div>
                </div>
            </template>
        </div>
    </div>

    {{-- Ошибки открытия/удаления: страница не перезагружается, сообщаем тостом --}}
    <div x-show="error" x-text="error" x-cloak
         class="fixed right-4 bottom-4 z-[60] rounded-lg bg-status-danger px-4 py-2 text-sm text-white shadow-lg"></div>
</div>
```

Методы `openEditor`/`save`/`injectErrors`/`destroy` уже определены в `product-card.js` (Step 3) — висячих вызовов нет.

- [ ] **Step 6: Страница изделий — кликабельные строки, без «Изменить», данные карточек**

В `resources/views/products/index.blade.php`:

а) @php-блок: `$creating` упростить и убрать упоминания `$editing`:

```php
        // $creating — панель создания: ?create=1 из контроллера или снова открыта
        // после ошибки валидации, чтобы были видны ошибки и старый ввод.
        $creating = $createMode || (old('name') !== null && $errors->any());
```

(из комментария убрать строку про `?edit=ID`).

б) Блок редактора сверху заменить:

```blade
            @if ($canEdit && $creating)
                @include('products._editor', ['product' => null, 'fieldDefs' => $fieldDefs])
            @endif
```

в) Кнопка «Добавить» — убрать условие `$editing === null`:

```blade
                    @if ($canEdit && ! $creating)
```

г) Список — обернуть в Alpine с обработчиками обновления/удаления строк; строка кликабельна, кнопка «Изменить» удалена, «Удалить» — событие на карточку. Заменить `<ul>…</ul>` на:

```blade
                    <ul class="mt-4 divide-y divide-line"
                        x-data="{
                            money(kopecks) {
                                return (kopecks / 100).toLocaleString('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₽';
                            },
                            updateRow(product) {
                                const el = this.$root.querySelector('[data-product-row=\'' + product.id + '\']');
                                if (! el) return;
                                el.querySelector('[data-product-name]').textContent = product.name;
                                el.querySelector('[data-product-price]').textContent = this.money(product.price);
                            },
                            removeRow(id) {
                                const el = this.$root.querySelector('[data-product-row=\'' + id + '\']');
                                if (el) el.remove();
                            },
                        }"
                        x-on:product-updated.window="updateRow($event.detail)"
                        x-on:product-destroyed.window="removeRow($event.detail.id)">
                        @foreach ($items as $item)
                            <li data-product-row="{{ $item['id'] }}"
                                @click="$dispatch('open-product-card', { id: {{ $item['id'] }} })"
                                class="flex cursor-pointer flex-col gap-3 py-4 lg:flex-row lg:items-center lg:justify-between hover:bg-surface-hover/50 transition ease-in-out duration-150">
                                <div class="flex min-w-0 items-center gap-3">
                                    @if ($item['photo_url'])
                                        <img src="{{ $item['photo_url'] }}" alt="{{ $item['name'] }}"
                                             class="h-12 w-12 shrink-0 rounded-md border border-line object-cover" />
                                    @else
                                        <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-md border border-dashed border-line-input bg-surface-hover bg-surface-card text-ink-secondary">
                                            <x-nav-icon name="products" class="h-5 w-5" />
                                        </div>
                                    @endif

                                    <div class="min-w-0">
                                        <span data-product-name class="font-medium text-ink">{{ $item['name'] }}</span>
                                        <div class="mt-0.5 text-sm text-ink-secondary">
                                            <span data-product-price>{{ $money($item['price']) }}</span>
                                        </div>
                                    </div>
                                </div>

                                @if ($canEdit)
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button type="button"
                                                @click="$dispatch('destroy-product', { id: {{ $item['id'] }} }); $event.stopPropagation()"
                                                class="{{ $linkButtonClass }}">
                                            {{ __('Удалить') }}
                                        </button>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
```

д) В конец контента (после закрывающего `</div>` карточки списка, перед концом `max-w-7xl`) подключить карточку:

```blade
            {{-- Карточка изделия: открытие по клику на строку (данные уже на странице) --}}
            @include('products._card', ['products' => $items, 'fieldDefs' => $fieldDefs])
```

е) Верхний `@if ($editing !== null) … @elseif …` блок (строки 27–31 исходного файла) удалить целиком.

- [ ] **Step 7: Контроллер — убрать флоу `?edit=`**

В `ProductController::index()` удалить строки:

```php
        $editId = $request->integer('edit');
        $editing = $editId > 0 ? $products->firstWhere('id', $editId) : null;
```

и из массива view — ключ `'editing' => …`; в `createMode` убрать `$editing === null &&`.

- [ ] **Step 8: Запустить тесты**

Run: `./vendor/bin/phpunit tests/Feature/Catalog/`
Expected: PASS.

- [ ] **Step 9: Commit**

```bash
git add resources/js/product-card.js resources/js/app.js resources/views/products/_card.blade.php resources/views/products/index.blade.php app/Http/Controllers/ProductController.php tests/Feature/Catalog/CatalogScreensTest.php
git commit -m "feat(ui): карточка изделия — клик по строке открывает модалку с инфо и редактором"
```

---

### Task 5: JSON-контракт сохранения/удаления + кнопка «Удалить» в карточке

**Files:**
- Modify: `resources/views/products/_card.blade.php`
- Modify: `tests/Feature/Catalog/ProductCardTest.php`

**Interfaces:**
- Consumes: методы `save`/`destroy` из Task 4, слоты `data-error-for` (Task 3), существующие `PATCH /products/{product}` и `DELETE /products/{product}` (JSON при `Accept: application/json`).
- Produces: зафиксированные тестами контракты: `PATCH` JSON → `{data: {...present()}}`, `422` → `{errors}`, `DELETE` JSON → `{data: {deleted: true}}`.

- [ ] **Step 1: JSON-тесты PATCH/DELETE**

В `ProductCardTest.php` добавить:

```php
    public function test_product_updates_and_deletes_via_json(): void
    {
        [$owner, $tenant] = $this->createWorkspace();
        $product = Product::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Кресло']);

        // Успешное сохранение — карточка ждёт представленное изделие.
        $data = $this->actAsMember($owner, $tenant)
            ->patchJson("/products/{$product->id}", ['name' => 'Кресло «Классика»', 'price_mode' => 'fixed', 'fixed_price' => 1250000])
            ->assertOk()
            ->json('data');

        $this->assertSame('Кресло «Классика»', $data['name']);
        $this->assertSame(1250000, $data['price']);

        // Ошибка валидации — карточка вставляет сообщения под поля.
        $this->actAsMember($owner, $tenant)
            ->patchJson("/products/{$product->id}", ['name' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);

        // Удаление — строка списка исчезает по событию карточки.
        $this->actAsMember($owner, $tenant)
            ->deleteJson("/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.deleted', true);
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }
```

- [ ] **Step 2: Запустить тест**

Run: `./vendor/bin/phpunit tests/Feature/Catalog/ProductCardTest.php --filter test_product_updates_and_deletes_via_json`
Expected: PASS — эндпоинты уже отдают JSON (`wantsJson`); фиксированная цена без наценки возвращается как `price` (`CostCalculator` возвращает `fixed_price` при `price_mode = fixed`). Если FAIL — фиксировать фактическую причину и чинить эндпоинт, а не тест.

- [ ] **Step 3: Кнопка «Удалить» в карточке**

В `_card.blade.php` блок действий просмотра дополнить (после кнопки «Изменить»):

```blade
                        <button type="button" x-on:click="destroy()"
                                class="inline-flex items-center px-4 py-2 bg-transparent border border-status-danger/40 rounded-lg font-semibold text-sm text-status-danger hover:bg-status-danger/10 focus:outline-none focus:ring-2 focus:ring-status-danger/40 transition ease-in-out duration-150">
                            {{ __('Удалить') }}
                        </button>
```

- [ ] **Step 4: Запустить тесты**

Run: `./vendor/bin/phpunit tests/Feature/Catalog/`
Expected: PASS.

- [ ] **Step 5: Ручная проверка фронтенда**

```bash
npm run dev & php artisan serve
```

Чек-лист (браузер):
1. Изделия → клик по строке: модалка с фото/ценой/составом; без перезагрузки.
2. «Изменить»: форма в модалке; изменить имя, сохранить: карточка — просмотр с новым именем, строка в списке обновилась, flash-перезагрузки нет.
3. Сохранить с пустым именем: сообщение под полем, ввод не потерян.
4. «Удалить» в строке: confirm → строка исчезла.
5. Проверить у пользователя без `products.view_cost` (Менеджер): себестоимости в карточке нет.

- [ ] **Step 6: Commit**

```bash
git add resources/views/products/_card.blade.php tests/Feature/Catalog/ProductCardTest.php
git commit -m "test(products): JSON-контракт PATCH/DELETE для карточки; кнопка «Удалить» в карточке"
```

---

### Task 6: Карточка со страницы заказа (orders/show)

**Files:**
- Modify: `resources/views/orders/show.blade.php`
- Modify: `tests/Feature/Orders/OrderScreensTest.php`

**Interfaces:**
- Consumes: партиал `products._card` без аргументов (Task 4), событие `open-product-card {id}`, право `canProducts` (уже в view).
- Produces: имя изделия в таблице позиций — кнопка с `data-product-card="<id>"`.

- [ ] **Step 1: Обновить тест (целевое поведение)**

В `tests/Feature/Orders/OrderScreensTest.php` в `test_order_card_links_positions_to_the_product_card` заменить:

```php
        // Из позиции — переход в карточку изделия (?edit=ID), назад — «Закрыть» в редакторе (спека §8.1).
        $this->actAsMember($owner, $tenant)
            ->get("/orders/{$order->id}")
            ->assertOk()
            ->assertSee(route('products.index', ['edit' => $product->id]), false)
            ->assertSee($product->name);

        // Исполнителю изделия не видны (products.view) — имя без ссылки.
        $this->actAsMember($executor, $tenant)
            ->get("/orders/{$order->id}")
            ->assertOk()
            ->assertDontSee(route('products.index', ['edit' => $product->id]), false)
            ->assertSee($product->name);
```

на:

```php
        // Из позиции — карточка изделия в модалке (fetch products.show), без ухода со страницы.
        $this->actAsMember($owner, $tenant)
            ->get("/orders/{$order->id}")
            ->assertOk()
            ->assertSee('data-product-card="'.$product->id.'"', false)
            ->assertSee('open-product-card', false)
            ->assertSee($product->name);

        // Исполнителю изделия не видны (products.view) — имя без кнопки.
        $this->actAsMember($executor, $tenant)
            ->get("/orders/{$order->id}")
            ->assertOk()
            ->assertDontSee('data-product-card', false)
            ->assertSee($product->name);
```

- [ ] **Step 2: Запустить, убедиться в падении**

Run: `./vendor/bin/phpunit tests/Feature/Orders/OrderScreensTest.php --filter test_order_card_links_positions_to_the_product_card`
Expected: FAIL — `data-product-card` в view нет.

- [ ] **Step 3: Заменить ссылку кнопкой**

В `resources/views/orders/show.blade.php` (строки ~136–146) заменить:

```blade
                                        <td class="py-2 pr-4">
                                            {{-- Переход в карточку изделия и назад («Закрыть» в редакторе), спека §8.1 --}}
                                            @if ($canProducts)
                                                <a href="{{ route('products.index', ['edit' => $item['product_id']]) }}"
                                                   class="text-brand-orange hover:underline whitespace-nowrap">
                                                    {{ $item['product_name'] }}
                                                </a>
                                            @else
                                                {{ $item['product_name'] }}
                                            @endif
                                        </td>
```

на:

```blade
                                        <td class="py-2 pr-4">
                                            {{-- Карточка изделия в модалке (fetch products.show), без ухода со страницы --}}
                                            @if ($canProducts)
                                                <button type="button"
                                                        data-product-card="{{ $item['product_id'] }}"
                                                        @click="$dispatch('open-product-card', { id: {{ $item['product_id'] }} })"
                                                        class="text-brand-orange hover:underline whitespace-nowrap">
                                                    {{ $item['product_name'] }}
                                                </button>
                                            @else
                                                {{ $item['product_name'] }}
                                            @endif
                                        </td>
```

- [ ] **Step 4: Подключить карточку на странице**

В `orders/show.blade.php` перед закрывающим `</div>` блока `max-w-7xl` (после секции «Документы») добавить:

```blade
            {{-- Карточка изделия: открытие по имени позиции (данные приносит products.show) --}}
            @include('products._card')
```

- [ ] **Step 5: Запустить тесты заказов и каталога**

Run: `./vendor/bin/phpunit tests/Feature/Orders/ tests/Feature/Catalog/`
Expected: PASS.

- [ ] **Step 6: Ручная проверка**

Чек-лист: страница заказа → клик по имени изделия → карточка открылась fetch'ем (в Network — `/products/{id}`), «Изменить» открывает форму в той же модалке, сохранение обновляет карточку; исполнитель карточки не видит кнопок «Изменить»/«Удалить»; доска заказов работает как раньше (drag-n-drop не сломан).

- [ ] **Step 7: Commit**

```bash
git add resources/views/orders/show.blade.php tests/Feature/Orders/OrderScreensTest.php
git commit -m "feat(orders): имя позиции открывает карточку изделия в модалке"
```

---

## Финальная верификация (после Task 6)

1. `./vendor/bin/phpunit` — весь набор зелёный.
2. `npm run build` — прод-сборка фронтенда собирается (новый `product-card.js` попадает в бандл).
3. Прогнать чек-листы ручной проверки Task 5 и Task 6.
4. `git status` — чисто.
