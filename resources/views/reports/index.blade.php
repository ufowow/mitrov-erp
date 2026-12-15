<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ __('Прибыль') }}
        </h2>
    </x-slot>

    @php
        // Деньги приходят копейками (спека §4), маржа — доля (0,2 = 20 %).
        $money = fn ($kopecks) => number_format(((int) $kopecks) / 100, 2, ',', ' ') . ' ₽';
        $marginPct = fn ($margin) => number_format(((float) $margin) * 100, 1, ',', ' ') . ' %';
        $created = fn (?string $date) => $date === null ? '—' : date('d.m.Y', strtotime($date));
        $qty = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', ' '), '0'), ',');
        // Наценка подписи предложения (спека §5, правило 4): «30 %» вместо «30,00 %».
        $markupPct = rtrim(rtrim(number_format((float) $defaultMarkup, 2, ',', ' '), '0'), ',');
        // Разбивка заказа открывается модалкой по клику на строку (фидбек п. 5) —
        // данные приходят JSON'ом с того же маршрута (?order=ID).
        $breakdownUrl = route('reports.index', ['preset' => $preset, 'from' => $period['from'], 'to' => $period['to']]);
        // Колонки денег рендерятся по наличию ключей в данных: контроллер не кладёт
        // их в ответ без прав (критерий 11.5, DECISIONS 37/45). Права одни на все
        // строки, поэтому достаточно первой.
        $firstOrder = $orders[0] ?? null;
        $hasTotals = is_array($firstOrder) && array_key_exists('total', $firstOrder);
        $hasMargins = is_array($firstOrder) && array_key_exists('margin', $firstOrder);
        $columns = 4 + ($hasTotals ? 1 : 0) + ($hasMargins ? 1 : 0);
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if ($errors->any())
                <div class="p-4 bg-status-danger/10 text-status-danger rounded-lg">
                    <ul class="list-disc list-inside space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Блок «Отчёт за период» (спека §8.5): пресеты и свой период. Фидбек п. 10:
                 чип «Свой период» раскрывает форму дат (не ссылка с падающей валидацией). --}}
            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg"
                 x-data="{ customOpen: @js($preset === 'custom' || $errors->has('from') || $errors->has('to')) }">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-semibold text-lg text-ink">{{ __('Отчёт за период') }}</h3>

                    <p class="text-sm text-ink-secondary">
                        {{ __(':from — :to', ['from' => $created($period['from']), 'to' => $created($period['to'])]) }}
                    </p>
                </div>

                <div class="mt-4 flex flex-wrap items-center gap-2">
                    @foreach ($presets as $key => $label)
                        {{-- Фильтр изделия (этап 14) сохраняется при смене периода --}}
                        @if ($key === 'custom')
                            {{-- Чип «Свой период» — ссылка с датами (глубокая ссылка работает),
                                 клик не уводит со страницы, а раскрывает форму --}}
                            <a href="{{ route('reports.index', ['preset' => 'custom', 'from' => $period['from'], 'to' => $period['to'], 'product' => $product?->id]) }}"
                               x-on:click.prevent="customOpen = ! customOpen"
                               class="inline-flex items-center rounded-md px-3 py-1.5 text-sm font-medium transition ease-in-out duration-150
                                      {{ $preset === 'custom'
                                          ? 'bg-brand-orange text-[#171717]'
                                          : 'bg-surface-hover text-ink hover:bg-surface-hover' }}">
                                {{ $label }}
                            </a>
                        @else
                            <a href="{{ route('reports.index', ['preset' => $key, 'product' => $product?->id]) }}"
                               class="inline-flex items-center rounded-md px-3 py-1.5 text-sm font-medium transition ease-in-out duration-150
                                      {{ $preset === $key
                                          ? 'bg-brand-orange text-[#171717]'
                                          : 'bg-surface-hover text-ink hover:bg-surface-hover' }}">
                                {{ $label }}
                            </a>
                        @endif
                    @endforeach
                </div>

                {{-- Форма дат: скрыта, пока «Свой период» не выбран; ошибки валидации раскрывают --}}
                <form method="GET" action="{{ route('reports.index') }}"
                      x-show="customOpen" x-cloak
                      class="mt-4 flex flex-wrap items-end gap-3">
                    <input type="hidden" name="preset" value="custom">
                    @if ($product !== null)
                        <input type="hidden" name="product" value="{{ $product->id }}">
                    @endif

                    <div>
                        <x-input-label for="period-from" :value="__('С')" />
                        <x-text-input id="period-from" name="from" type="date" class="block mt-1 w-40" :value="old('from', $period['from'])" />
                        <x-input-error :messages="$errors->get('from')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="period-to" :value="__('по')" />
                        <x-text-input id="period-to" name="to" type="date" class="block mt-1 w-40" :value="old('to', $period['to'])" />
                        <x-input-error :messages="$errors->get('to')" class="mt-2" />
                    </div>

                    <x-primary-button class="mb-0.5">{{ __('Применить') }}</x-primary-button>
                </form>
            </div>

            {{-- Сводка периода: себестоимость и прибыль приходят только с правами (спека §6.3) --}}
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
                <div class="p-4 bg-surface-card shadow sm:rounded-lg">
                    <div class="text-xs text-ink-secondary">{{ __('Заказов') }}</div>
                    <div class="mt-1 text-2xl font-semibold text-ink">{{ $summary['orders_count'] }}</div>
                </div>

                <div class="p-4 bg-surface-card shadow sm:rounded-lg">
                    <div class="text-xs text-ink-secondary">{{ __('Выручка') }}</div>
                    <div class="mt-1 text-xl sm:text-2xl font-semibold text-ink">{{ $money($summary['revenue']) }}</div>
                </div>

                @if (array_key_exists('cost', $summary))
                    <div class="p-4 bg-surface-card shadow sm:rounded-lg">
                        <div class="text-xs text-ink-secondary">{{ __('Себестоимость') }}</div>
                        <div class="mt-1 text-xl sm:text-2xl font-semibold text-ink">{{ $money($summary['cost']) }}</div>
                    </div>
                @endif

                @if (array_key_exists('profit', $summary))
                    <div class="p-4 bg-surface-card shadow sm:rounded-lg">
                        <div class="text-xs text-ink-secondary">{{ __('Прибыль') }}</div>
                        <div class="mt-1 text-xl sm:text-2xl font-semibold text-ink">{{ $money($summary['profit']) }}</div>
                    </div>
                @endif

                @if (array_key_exists('margin', $summary) && $summary['margin'] !== null)
                    <div class="p-4 bg-surface-card shadow sm:rounded-lg">
                        <div class="text-xs text-ink-secondary">{{ __('Маржа') }}</div>
                        <div class="mt-1 text-xl sm:text-2xl font-semibold text-ink">{{ $marginPct($summary['margin']) }}</div>
                    </div>
                @endif
            </div>

            {{-- Топ изделий за период (этап 14, фидбек п. 20): агрегат позиций заказов.
                 Суммы по изделиям складываются в выручку сводки (тот же период и цены позиций).
                 Фидбек: секция под спойлером — свёрнута, пока не выбрано изделие; «Показать все
                 изделия» снимает фильтр без перезагрузки (fetch той же страницы, подменяются
                 только внутренности спойлера и карточки заказов — открытость сохраняется). --}}
            <details id="top-products"
                     class="group p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg"
                     @if ($product !== null) open @endif
                     x-data="{
                        busy: false,
                        async showAll($event) {
                            $event.preventDefault();
                            if (this.busy) return;
                            this.busy = true;
                            try {
                                const url = new URL(window.location.href);
                                url.searchParams.delete('product');
                                window.history.replaceState(null, '', url);

                                const res = await fetch(url.href, { headers: { 'Accept': 'text/html' } });
                                if (! res.ok) throw new Error('HTTP ' + res.status);
                                const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
                                const top = doc.getElementById('top-products');
                                const orders = doc.getElementById('report-orders');
                                if (! top || ! orders) throw new Error('нет блоков отчёта');

                                // Меняем только содержимое: свой <details> с открытым
                                // состоянием и id остаются на месте.
                                document.getElementById('top-products').innerHTML = top.innerHTML;
                                document.getElementById('report-orders').innerHTML = orders.innerHTML;
                            } catch (e) {
                                console.error('Не удалось снять фильтр изделия:', e);
                                window.location.reload(); // запасной путь — полная перезагрузка
                            } finally {
                                this.busy = false;
                            }
                        },
                     }">
                <summary class="flex flex-wrap items-center justify-between gap-3 cursor-pointer select-none list-none [&::-webkit-details-marker]:hidden">
                    <div class="flex items-center gap-2">
                        <span class="text-sm text-ink-secondary transition-transform group-open:rotate-90" aria-hidden="true">▸</span>

                        <h3 class="font-semibold text-lg text-ink">
                            @if ($product !== null)
                                {{ __('Продажи: :name', ['name' => $product->name]) }}
                            @else
                                {{ __('Топ изделий') }}
                            @endif
                        </h3>
                    </div>

                    @if ($product !== null)
                        {{-- Сброс фильтра изделия без перезагрузки (x-data выше); href — запасной путь --}}
                        <a href="{{ route('reports.index', ['preset' => $preset, 'from' => $period['from'], 'to' => $period['to']]) }}"
                           x-on:click.prevent="showAll($event)"
                           class="text-sm text-ink-secondary hover:text-ink underline">
                            {{ __('Показать все изделия') }}
                        </a>
                    @endif
                </summary>

                @if (empty($productStats))
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Продаж изделий в периоде нет') }}</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs text-ink-secondary">
                                    <th class="py-2 pl-0 pr-4 font-medium">{{ term('product', 'Изделие') }}</th>
                                    <th class="py-2 px-4 font-medium">{{ __('Продано, шт') }}</th>
                                    <th class="py-2 pr-0 pl-4 font-medium text-right">{{ __('Сумма') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($productStats as $row)
                                    <tr class="align-top">
                                        <td class="py-3 pl-0 pr-4 font-medium text-ink">
                                            @if ($product === null)
                                                {{-- Клик — продажи одного изделия, период сохраняется (этап 14);
                                                     список заказов ниже фильтруется по этому изделию --}}
                                                <a href="{{ route('reports.index', ['preset' => $preset, 'from' => $period['from'], 'to' => $period['to'], 'product' => $row['product_id']]) }}"
                                                   class="hover:text-brand-orange hover:underline">
                                                    {{ $row['name'] }}
                                                </a>
                                            @else
                                                {{ $row['name'] }}
                                            @endif
                                        </td>
                                        <td class="py-3 px-4 text-ink">{{ $qty($row['qty']) }}</td>
                                        <td class="py-3 pr-0 pl-4 whitespace-nowrap text-right text-ink">{{ $money($row['amount']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </details>

            {{-- Заказы периода с маржой (спека §8.5). Клик по строке — разбивка в модалке --}}
            {{-- (фидбек п. 5), данные приходят JSON'ом без перезагрузки страницы. --}}
            <div id="report-orders" class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg"
                 x-data="{
                    // x-modal не наследует состояние страницы (Breeze-компонент со своим
                    // x-data) — все данные разбивки живут в модалке ниже; страница только
                    // открывает её и просит загрузку событием.
                    open(orderId) {
                        this.$dispatch('open-modal', 'report-order');
                        this.$dispatch('report-order-load', orderId);
                    },
                 }">
                <h3 class="font-semibold text-lg text-ink">{{ __('Заказы периода') }}</h3>

                @if (empty($orders))
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Заказов в периоде нет') }}</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs text-ink-secondary">
                                    {{-- Фидбек п. 19: колонки разрежены симметричным px-4, крайние прижаты к краям --}}
                                    <th class="py-2 pl-0 pr-4 font-medium">{{ __('Номер') }}</th>
                                    <th class="py-2 px-4 font-medium">{{ __('Клиент') }}</th>
                                    <th class="py-2 px-4 font-medium">{{ __('Статус') }}</th>
                                    <th class="py-2 px-4 font-medium">{{ __('Создан') }}</th>
                                    @if ($hasTotals)
                                        <th class="py-2 px-4 font-medium text-right">{{ __('Сумма') }}</th>
                                    @endif
                                    @if ($hasMargins)
                                        <th class="py-2 pr-0 pl-4 font-medium text-right">{{ __('Маржа') }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($orders as $row)
                                    @php($low = array_key_exists('is_low_margin', $row) && $row['is_low_margin'])
                                    <tr tabindex="0" role="button"
                                        @click="open({{ $row['id'] }})"
                                        @keydown.enter.self.prevent="open({{ $row['id'] }})"
                                        title="{{ __('Показать разбивку') }}"
                                        class="align-top cursor-pointer transition ease-in-out duration-150 hover:bg-surface-hover">
                                        <td class="py-3 pl-0 pr-4 whitespace-nowrap font-medium text-ink">{{ $row['number'] }}</td>
                                        <td class="py-3 px-4 text-ink">{{ $row['client'] ?? __('без клиента') }}</td>
                                        <td class="py-3 px-4">
                                            @if ($row['status'] !== null)
                                                <x-order-status-badge :status="$row['status']" />
                                            @endif
                                        </td>
                                        <td class="py-3 px-4 whitespace-nowrap text-ink">{{ $created($row['created_at']) }}</td>

                                        @if ($hasTotals)
                                            <td class="py-3 px-4 whitespace-nowrap text-right text-ink">
                                                {{ array_key_exists('total', $row) ? $money($row['total']) : '—' }}
                                            </td>
                                        @endif

                                        @if ($hasMargins)
                                            <td class="py-3 pr-0 pl-4 whitespace-nowrap text-right {{ $low ? 'font-medium text-status-danger' : 'text-ink' }}">
                                                {{ $row['margin'] === null ? '—' : $marginPct($row['margin']) }}
                                            </td>
                                        @endif
                                    </tr>

                                    {{-- Правило 4 (спека §5): цена с наценкой рядом с низкомаржинальным заказом --}}
                                    @if ($low && array_key_exists('suggested_price', $row))
                                        <tr class="bg-status-warning/10">
                                            <td colspan="{{ $columns }}" class="py-2 pr-4 text-xs text-status-warning">
                                                {{ __('Предложение: цена с наценкой :markup %: :price', ['markup' => $markupPct, 'price' => $money($row['suggested_price'])]) }}
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Разбивка заказа — модалка по клику на строку (фидбек п. 5). Состояние —
                 своё (x-modal не наследует скоуп страницы): загрузка по событию
                 report-order-load, панель открыта сразу со спиннером, ошибка — в панели --}}
            <x-modal name="report-order" maxWidth="2xl">
                <div x-cloak
                     x-data="{
                        modal: null,
                        error: '',
                        money(kop) {
                            const [int, frac] = ((Number(kop) || 0) / 100).toFixed(2).split('.');
                            return int.replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ',' + frac + ' ₽';
                        },
                        marginPct(margin) {
                            return ((Number(margin) || 0) * 100).toFixed(1).replace('.', ',') + ' %';
                        },
                        qtyFmt(value) {
                            return Number(value).toFixed(3).replace(/0+$/, '').replace(/\.$/, '').replace('.', ',');
                        },
                        createdDate(iso) {
                            return iso === null || iso === undefined ? '—' : iso.split('-').reverse().join('.');
                        },
                        signedMoney(value) {
                            return (Number(value) >= 0 ? '+' : '−') + this.money(Math.abs(Number(value)));
                        },
                        // Факт появляется у заказа после списания — видимость по данным ответа
                        get hasFacts() { return this.modal !== null && 'fact_cost' in this.modal; },
                        async load(orderId) {
                            this.error = '';
                            this.modal = null;
                            try {
                                const res = await fetch('{{ $breakdownUrl }}&order=' + orderId, {
                                    headers: { 'Accept': 'application/json' },
                                });
                                if (!res.ok) throw new Error('HTTP ' + res.status);
                                const data = await res.json();
                                if (! data.breakdown) throw new Error('пустая разбивка');
                                this.modal = data.breakdown;
                            } catch (e) {
                                console.error('Разбивка заказа не открылась:', e);
                                this.error = @js(__('Не удалось открыть разбивку. Обновите страницу и попробуйте ещё раз.'));
                            }
                        },
                     }"
                     x-on:report-order-load.window="load($event.detail)">
                    {{-- Пока разбивка грузится (или не загрузилась) — панель не пустая --}}
                    <div x-show="modal === null" class="px-5 py-5 text-sm">
                        <p x-show="! error" class="flex items-center gap-2 text-ink-secondary">
                            <span class="h-4 w-4 shrink-0 animate-spin rounded-full border-2 border-line border-t-brand-orange" aria-hidden="true"></span>
                            {{ __('Загрузка разбивки…') }}
                        </p>
                        <p x-show="error" x-text="error" x-cloak class="text-status-danger"></p>
                    </div>

                    <template x-if="modal !== null">
                        <div>
                            {{-- Шапка: номер и статус, клиент и дата, крестик (фидбек п. 20) --}}
                            <div class="flex items-start justify-between gap-3 border-b border-line px-5 py-4">
                                <div class="min-w-0">
                                    <h3 class="font-semibold text-lg text-ink">
                                        {{ __('Разбивка заказа') }} <span x-text="modal.number"></span>
                                    </h3>

                                    <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-ink-secondary">
                                        <template x-if="modal.status !== null">
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium"
                                                  :style="'background-color: ' + modal.status.color + '1a; color: ' + modal.status.color"
                                                  x-text="modal.status.name"></span>
                                        </template>

                                        <span x-text="modal.client ?? '{{ __('без клиента') }}'"></span>
                                        <span class="mx-1">·</span>
                                        <span>{{ __('создан') }}: <span x-text="createdDate(modal.created_at)"></span></span>
                                    </div>
                                </div>

                                <button type="button" x-on:click="$dispatch('close-modal', 'report-order')"
                                        class="shrink-0 text-ink-secondary hover:text-ink" title="{{ __('Закрыть') }}">
                                    ✕
                                </button>
                            </div>

                            <div class="space-y-5 px-5 py-4">
                                {{-- Итоги заказа: блоки рендерятся по правам на сервере (11.5 —
                                     слова и данные не попадают в ответ); «Факт» — по данным ответа --}}
                                <section>
                                    <h4 class="text-sm font-semibold text-ink-secondary">{{ __('Итоги') }}</h4>

                                    <div class="mt-2 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                        @if ($hasTotals)
                                            <div class="p-3 bg-surface-hover/50 rounded-lg">
                                                <div class="text-xs text-ink-secondary">{{ __('Выручка') }}</div>
                                                <div class="mt-1 text-lg font-semibold text-ink" x-text="money(modal.total)"></div>
                                            </div>
                                        @endif

                                        @if ($canCost)
                                            <div class="p-3 bg-surface-hover/50 rounded-lg">
                                                <div class="text-xs text-ink-secondary">
                                                    {{ __('План') }}
                                                    <span x-show="modal.cost_basis === 'fact'">({{ __('списано') }})</span>
                                                </div>
                                                <div class="mt-1 text-lg font-semibold text-ink" x-text="money(modal.plan_cost)"></div>
                                            </div>

                                            <div class="p-3 bg-surface-hover/50 rounded-lg" x-show="hasFacts" x-cloak>
                                                <div class="text-xs text-ink-secondary">{{ __('Факт') }}</div>
                                                <div class="mt-1 text-lg font-semibold text-ink" x-text="money(modal.fact_cost)"></div>
                                            </div>

                                            <div class="p-3 bg-surface-hover/50 rounded-lg" x-show="hasFacts" x-cloak>
                                                <div class="text-xs text-ink-secondary">{{ __('Отклонение') }}</div>
                                                <div class="mt-1 text-lg font-semibold"
                                                     :class="modal.deviation > 0 ? 'text-status-danger' : (modal.deviation < 0 ? 'text-status-success' : 'text-ink')"
                                                     x-text="signedMoney(modal.deviation)"></div>
                                            </div>

                                            <div class="p-3 bg-surface-hover/50 rounded-lg">
                                                <div class="text-xs text-ink-secondary">{{ __('Себестоимость') }}</div>
                                                <div class="mt-1 text-lg font-semibold text-ink" x-text="money(modal.cost)"></div>
                                            </div>
                                        @endif

                                        @if ($canProfit)
                                            <div class="p-3 bg-surface-hover/50 rounded-lg">
                                                <div class="text-xs text-ink-secondary">{{ __('Прибыль') }}</div>
                                                <div class="mt-1 text-lg font-semibold text-ink" x-text="money(modal.profit)"></div>
                                            </div>

                                            <div class="p-3 bg-surface-hover/50 rounded-lg" x-show="modal.margin !== null" x-cloak>
                                                <div class="text-xs text-ink-secondary">{{ __('Маржа') }}</div>
                                                <div class="mt-1 text-lg font-semibold text-ink" x-text="marginPct(modal.margin)"></div>
                                            </div>
                                        @endif
                                    </div>
                                </section>

                                <section>
                                    <h4 class="text-sm font-semibold text-ink-secondary">{{ __('Позиции') }}</h4>

                                    <div class="mt-2 overflow-x-auto">
                                        <table class="w-full text-sm">
                                            <thead>
                                                <tr class="text-left text-xs text-ink-secondary">
                                                    {{-- Колонки разрежены симметричным px-4 (фидбек п. 19) --}}
                                                    <th class="py-2 pl-0 pr-4 font-medium">{{ __('Изделие') }}</th>
                                                    <th class="py-2 px-4 font-medium">{{ __('Кол-во') }}</th>
                                                    @if ($hasTotals)
                                                        <th class="py-2 px-4 font-medium">{{ __('Цена') }}</th>
                                                        <th class="py-2 px-4 font-medium text-right">{{ __('Сумма') }}</th>
                                                    @endif
                                                    @if ($canCost)
                                                        <th class="py-2 px-4 font-medium text-right">{{ __('Себестоимость') }}</th>
                                                    @endif
                                                    @if ($canProfit)
                                                        <th class="py-2 pr-0 pl-4 font-medium text-right">{{ __('Прибыль') }}</th>
                                                    @endif
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-line">
                                                <template x-for="(item, index) in modal.items" :key="index">
                                                    <tr class="text-ink">
                                                        <td class="py-2 pl-0 pr-4" x-text="item.product_name ?? '—'"></td>
                                                        <td class="py-2 px-4" x-text="qtyFmt(item.qty)"></td>
                                                        @if ($hasTotals)
                                                            <td class="py-2 px-4 whitespace-nowrap" x-text="'unit_price' in item ? money(item.unit_price) : '—'"></td>
                                                            <td class="py-2 px-4 whitespace-nowrap text-right" x-text="'line_total' in item ? money(item.line_total) : '—'"></td>
                                                        @endif
                                                        @if ($canCost)
                                                            <td class="py-2 px-4 whitespace-nowrap text-right" x-text="'line_cost' in item ? money(item.line_cost) : '—'"></td>
                                                        @endif
                                                        @if ($canProfit)
                                                            <td class="py-2 pr-0 pl-4 whitespace-nowrap text-right" x-text="'line_profit' in item ? money(item.line_profit) : '—'"></td>
                                                        @endif
                                                    </tr>
                                                </template>
                                            </tbody>
                                        </table>

                                        <p x-show="modal.items.length === 0" class="mt-2 text-sm text-ink-secondary">
                                            {{ __('Позиций пока нет') }}
                                        </p>
                                    </div>
                                </section>
                            </div>

                            {{-- Футер: карточка заказа и закрытие --}}
                            <div class="flex items-center justify-between gap-3 border-t border-line px-5 py-4">
                                <a :href="modal !== null ? '{{ route('orders.show', ':id') }}'.replace(':id', modal.order_id) : '#'"
                                   class="text-sm text-brand-orange hover:underline">
                                    {{ __('Открыть карточку заказа') }}
                                </a>

                                <x-secondary-button type="button" x-on:click="$dispatch('close-modal', 'report-order')">
                                    {{ __('Закрыть') }}
                                </x-secondary-button>
                            </div>
                        </div>
                    </template>
                </div>
            </x-modal>
        </div>
    </div>
</x-app-layout>
