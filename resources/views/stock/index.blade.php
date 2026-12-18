<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ __('Склад') }}
        </h2>
    </x-slot>

    @php
        // Деньги хранятся в копейках (спека §4), количества — decimal(12,3).
        $money = fn ($kopecks) => number_format(((int) $kopecks) / 100, 2, ',', ' ') . ' ₽';
        $qty = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', ' '), '0'), ',');
        $lowIds = $low->pluck('id')->all();
        // Номенклатура правится только теми, кто видит закупочные цены: цена обязательна
        // на бэкенде, создать материал без неё нельзя.
        $nomenclature = $canEdit && $canSeeCost;
        // $editing — материал, открытый через ?edit=ID.
        // После ошибки валидации панель создания снова открыта, чтобы были видны ошибки и старый ввод.
        $creating = $editing === null && old('name') !== null && $errors->any();
        $linkButtonClass = 'inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150';
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6" x-data="{ creating: @js($creating), receiving: false }">
            @if (session('success'))
                <div class="p-4 bg-status-success/10 text-status-success rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            @if ($low->isNotEmpty())
                <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg border border-status-warning/30">
                    <h3 class="font-semibold text-lg text-status-warning">{{ __('Заканчивается') }}</h3>
                    <ul class="mt-3 space-y-1 text-sm text-status-warning">
                        @foreach ($low as $material)
                            <li>
                                {{ $material->name }} — {{ __('остаток') }} {{ $qty($material->stock_qty) }} {{ $material->unit }},
                                {{ __('минимум') }} {{ $qty($material->min_stock_qty) }} {{ $material->unit }}
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($canReceive)
                <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="font-semibold text-lg text-ink">{{ __('Приход материала') }}</h3>

                        <x-primary-button type="button" x-show="! receiving" @click="receiving = true">
                            {{ __('Приход') }}
                        </x-primary-button>
                    </div>

                    <form method="POST" action="{{ route('stock.receive') }}"
                          class="mt-4 grid gap-4 sm:grid-cols-3 sm:items-start" x-show="receiving" x-cloak
                          x-data="{
                              priceRub: @js(old('unit_price') !== null && old('unit_price') !== '' ? ((int) old('unit_price')) / 100 : ''),
                              unitIn: @js(old('input_unit', 'base')),
                              qty: null,
                              purchaseUnit: '',
                              baseUnit: '',
                              factor: 0,
                              pick(e) {
                                  const o = e.target.selectedOptions[0] || {};
                                  this.purchaseUnit = o.dataset.purchaseUnit || '';
                                  this.baseUnit = o.dataset.baseUnit || '';
                                  this.factor = parseFloat(o.dataset.factor || '0');
                                  // Смена материала сбрасывает единицу: у другого материала закупочной может не быть.
                                  this.unitIn = 'base';
                              },
                              get convertible() { return this.purchaseUnit !== '' && this.factor > 0 },
                              get hint() {
                                  return '1 ' + this.purchaseUnit + ' ≈ ' + this.factor.toLocaleString('ru-RU', { maximumFractionDigits: 6 }) + ' ' + this.baseUnit
                              },
                              get preview() {
                                  return this.unitIn === 'purchase' && this.qty > 0 && this.factor > 0
                                      ? '= ' + (this.qty * this.factor).toLocaleString('ru-RU', { maximumFractionDigits: 3 }) + ' ' + this.baseUnit
                                      : null
                              }
                          }">
                        @csrf

                        <div>
                            <x-input-label for="receive-material" :value="__('Материал')" />
                            <select id="receive-material" name="material_id" @change="pick($event)"
                                    class="block mt-1 w-full border-line-input bg-surface-card text-ink focus:border-brand focus:ring-brand rounded-md shadow-sm">
                                <option value="">{{ __('Выберите материал') }}</option>
                                @foreach ($materials as $material)
                                    <option value="{{ $material->id }}" @selected(old('material_id') == $material->id)
                                            data-base-unit="{{ $material->unit }}"
                                            @if ($material->hasPurchaseUnit()) data-purchase-unit="{{ $material->purchase_unit }}" @endif
                                            @if ($material->canConvert()) data-factor="{{ (float) $material->factor_to_base }}" @endif>
                                        {{ $material->name }} ({{ $material->unit }})
                                    </option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('material_id')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="receive-qty" :value="__('Количество')" />
                            {{-- x-model с .fill: старое значение из :value попадает в состояние, пока форма пустая --}}
                            <x-text-input id="receive-qty" name="qty" type="number" step="0.5" min="0.5"
                                          x-model.fill.number="qty" class="block mt-1 w-full" :value="old('qty')" />
                            <x-input-error :messages="$errors->get('qty')" class="mt-2" />
                            <p class="mt-1 text-xs text-ink-secondary" x-show="preview !== null" x-text="preview"></p>
                        </div>

                        {{-- Переключатель единицы ввода виден только у материалов с конвертацией (этап 15) --}}
                        <div x-show="convertible" x-cloak>
                            <x-input-label :value="__('Единица ввода')" />
                            <div class="mt-1 flex flex-col gap-1 text-sm text-ink">
                                <label class="flex items-center gap-2">
                                    <input type="radio" name="input_unit" value="base" x-model="unitIn"
                                           class="border-line-input text-brand-orange focus:ring-brand">
                                    {{ __('в расходных') }}
                                </label>
                                <label class="flex items-center gap-2">
                                    <input type="radio" name="input_unit" value="purchase" x-model="unitIn"
                                           class="border-line-input text-brand-orange focus:ring-brand">
                                    {{ __('в закупочных') }} <span x-text="purchaseUnit ? '(' + purchaseUnit + ')' : ''"></span>
                                </label>
                            </div>
                            <p class="mt-1 text-xs text-ink-secondary" x-show="unitIn === 'purchase'" x-text="hint"></p>
                        </div>

                        {{-- Ошибка вне блока переключателя: видна и когда материал без конвертации и блок скрыт --}}
                        <x-input-error :messages="$errors->get('input_unit')" class="mt-2" />

                        @if ($canSeeCost)
                            {{-- Цена за единицу приходит копейками, как и везде (спека §4, §5 правило 9);
                                 пустое поле уходит пустым — приход берёт цену справочника --}}
                            <div>
                                {{-- Базис цены следует единице ввода: «в закупочных» —
                                     цена за закупочную единицу (бэкенд делит на фактор). --}}
                                <x-input-label for="receive-price">
                                    <span x-text="unitIn === 'purchase' && purchaseUnit
                                        ? 'Цена за ' + purchaseUnit + ', ₽'
                                        : 'Цена за ' + (baseUnit || 'единицу') + ', ₽'">Цена за единицу, ₽</span>
                                </x-input-label>
                                {{-- Цена без шага 0,5 — до копеек (фидбек: округление цены убрано) --}}
                                <x-text-input id="receive-price" type="number" min="0" step="0.01"
                                              x-model.number="priceRub" class="block mt-1 w-full" />
                                <input type="hidden" name="unit_price"
                                       :value="Number(priceRub) > 0 ? Math.round(Number(priceRub) * 100) : ''">
                                <x-input-error :messages="$errors->get('unit_price')" class="mt-2" />
                            </div>

                            {{-- Скрытый ноль перед чекбоксом: без галочки уйдёт 0, с галочкой — 1 --}}
                            <input type="hidden" name="update_price" value="0">
                            <label class="flex items-center gap-2 text-sm text-ink">
                                <input type="checkbox" name="update_price" value="1" checked
                                       class="rounded border-line-input bg-surface-card text-brand-orange focus:ring-brand">
                                {{ __('Обновить цену материала') }}
                            </label>
                        @endif

                        <div class="flex items-center gap-3 sm:mt-6">
                            <x-primary-button>{{ __('Оприходовать') }}</x-primary-button>
                            <x-secondary-button type="button" @click="receiving = false">{{ __('Отмена') }}</x-secondary-button>
                        </div>
                    </form>
                </div>
            @endif

            @php($import = session('import'))

            {{-- Импорт номенклатуры из файла (спека §9, критерий 11.2): создание материалов
                 с закупочными ценами — только тем, кому цены видны (паттерн прав материалов) --}}
            @if ($nomenclature)
                <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                    <h3 class="font-semibold text-lg text-ink">{{ __('Импорт номенклатуры') }}</h3>
                    <p class="mt-1 text-sm text-ink-secondary">
                        {{ __('Столбцы: Наименование, Расходная единица, Цена ₽, Остаток, Мин. остаток, Закупочная единица (необязательно), Сколько расходных единиц в одной закупочной (необязательно); первая строка — заголовок. Поддерживаются CSV и XLSX.') }}
                    </p>

                    @if ($import)
                        @if (($import['created'] ?? 0) > 0)
                            <div class="mt-3 p-4 bg-status-success/10 text-status-success rounded-lg">
                                {{ __('Создано материалов: :n', ['n' => $import['created']]) }}
                            </div>
                        @endif

                        {{-- Ошибки строк показываются списком (спека §11.2) --}}
                        @if (! empty($import['errors']))
                            <div class="mt-3 p-4 bg-status-warning/10 text-status-warning rounded-lg">
                                <p class="font-semibold">{{ __('Строки с ошибками не записаны:') }}</p>
                                <ul class="mt-2 list-disc list-inside space-y-1 text-sm">
                                    @foreach ($import['errors'] as $error)
                                        <li>{{ __('строка :row — :message', ['row' => $error['row'], 'message' => $error['message']]) }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @endif

                    <form method="POST" action="{{ route('materials.import') }}" enctype="multipart/form-data"
                          class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center">
                        @csrf
                        <input type="file" name="file" accept=".csv,.xlsx" required
                               class="block w-full sm:w-96 text-sm text-ink-secondary file:mr-3 file:rounded-md file:border-0 file:bg-surface-hover file:bg-surface-card file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ink hover:file:bg-surface-hover" />
                        <x-primary-button>{{ __('Импортировать') }}</x-primary-button>
                        {{-- Скачиваемый шаблон (фидбек п. 7): заполнил — загрузил обратно --}}
                        <a href="{{ route('materials.import.template') }}"
                           download
                           class="text-sm text-ink-secondary underline hover:text-ink whitespace-nowrap">
                            {{ __('Скачать шаблон') }}
                        </a>
                    </form>
                    <x-input-error :messages="$errors->get('file')" class="mt-2" />
                </div>
            @endif

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h3 class="font-semibold text-lg text-ink">{{ __('Материалы') }}</h3>

                    <div class="flex flex-wrap items-center gap-2">
                        {{-- Поиск по вхождению (фидбек п. 9); Enter отправляет GET-форму --}}
                        <form method="GET" action="{{ route('stock.index') }}" class="flex">
                            <x-text-input id="material-search" name="q" type="search" :value="$searchQuery"
                                          placeholder="{{ __('Поиск') }}" class="block w-full sm:w-48" autocomplete="off" />
                        </form>

                        @if ($nomenclature && $editing === null)
                            <x-primary-button type="button" x-show="! creating" @click="creating = true">
                                {{ __('Добавить материал') }}
                            </x-primary-button>
                        @endif
                    </div>
                </div>

                @if ($canEdit && ! $canSeeCost)
                    <p class="mt-2 text-sm text-ink-secondary">
                        {{ __('Добавление и изменение материалов скрыто: закупочные цены вам не видны.') }}
                    </p>
                @endif

                @if ($editing !== null)
                    @include('stock._material-form', ['material' => $editing])
                @elseif ($nomenclature)
                    <div x-show="creating" x-cloak class="mt-4">
                        @include('stock._material-form', ['material' => null])
                    </div>
                @endif

                @if ($materials->isEmpty())
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Материалов пока нет') }}</p>
                @else
                    <ul class="mt-4 space-y-2">
                        @foreach ($materials as $material)
                            <li class="rounded-lg border border-line bg-surface-card px-4 py-3 shadow-sm transition ease-in-out duration-150 hover:border-brand-orange hover:bg-surface-hover" x-data="{ adjusting: false }">
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-medium text-ink">{{ $material->name }}</span>

                                            @php($isLow = in_array($material->id, $lowIds))
                                            @if ($isLow && (float) $material->stock_qty <= 0)
                                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-status-danger/10 text-status-danger bg-status-danger/10 text-status-danger">
                                                    {{ __('Нет на складе') }}
                                                </span>
                                            @elseif ($isLow)
                                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-status-warning/10 text-status-warning bg-status-warning/10 text-status-warning">
                                                    {{ __('Ниже минимума') }}
                                                </span>
                                            @endif
                                        </div>

                                        <div class="mt-1 text-xs text-ink-secondary">
                                            {{ __('Остаток') }}: {{ $qty($material->stock_qty) }} {{ $material->unit }}
                                            @if ((float) $material->min_stock_qty > 0)
                                                · {{ __('минимум') }} {{ $qty($material->min_stock_qty) }} {{ $material->unit }}
                                            @endif
                                            @if ($material->hasPurchaseUnit())
                                                · {{ __('закупка') }}:
                                                @if ($material->canConvert())
                                                    {{ __('1 :p ≈ :n :u', [
                                                        'p' => $material->purchase_unit,
                                                        'n' => rtrim(rtrim(number_format((float) $material->factor_to_base, 6, ',', ' '), '0'), ','),
                                                        'u' => $material->unit,
                                                    ]) }}
                                                @else
                                                    {{ $material->purchase_unit }}
                                                @endif
                                            @endif
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($canSeeCost)
                                            <span class="text-sm text-ink">{{ $money($material->price) }}</span>
                                        @endif

                                        @if ($canEdit)
                                            <x-secondary-button type="button" @click="adjusting = ! adjusting" x-show="! adjusting">
                                                {{ __('±') }}
                                            </x-secondary-button>
                                        @endif

                                        @if ($nomenclature)
                                            <a href="{{ $editing?->id === $material->id ? route('stock.index') : route('stock.index', ['edit' => $material->id]) }}"
                                               class="{{ $linkButtonClass }}">
                                                {{ $editing?->id === $material->id ? __('Закрыть') : __('Изменить') }}
                                            </a>

                                            <form method="POST" action="{{ route('materials.destroy', $material) }}"
                                                  onsubmit="return confirm('{{ __('Удалить материал «:name»?', ['name' => $material->name]) }}')">
                                                @csrf
                                                @method('DELETE')
                                                <x-danger-button>{{ __('Удалить') }}</x-danger-button>
                                            </form>
                                        @endif
                                    </div>
                                </div>

                                @if ($canEdit)
                                    <div x-show="adjusting" x-cloak class="mt-3 border-t border-line pt-3">
                                        <form method="POST" action="{{ route('stock.adjust') }}"
                                              class="flex flex-col gap-3 sm:flex-row sm:items-end">
                                            @csrf

                                            <input type="hidden" name="material_id" value="{{ $material->id }}">

                                            <div>
                                                <x-input-label for="adjust-qty-{{ $material->id }}" :value="__('Количество (±)')" />
                                                <x-text-input id="adjust-qty-{{ $material->id }}" name="qty" type="number" step="0.001"
                                                              class="block mt-1 w-28" :value="old('qty')" />
                                            </div>

                                            <div class="sm:w-64">
                                                <x-input-label for="adjust-comment-{{ $material->id }}" :value="__('Комментарий (необязательно)')" />
                                                <x-text-input id="adjust-comment-{{ $material->id }}" name="comment"
                                                              class="block mt-1 w-full" :value="old('comment')" />
                                            </div>

                                            <div class="flex items-center gap-3">
                                                <x-primary-button class="sm:mt-5">{{ __('Записать') }}</x-primary-button>
                                                <x-secondary-button type="button" @click="adjusting = false" class="sm:mt-5">{{ __('Отмена') }}</x-secondary-button>
                                            </div>
                                        </form>
                                        <x-input-error :messages="$errors->get('qty')" class="mt-2" />
                                        <x-input-error :messages="$errors->get('comment')" class="mt-2" />
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
