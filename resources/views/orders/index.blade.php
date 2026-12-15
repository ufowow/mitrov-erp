<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ term('order', 'Заказы') }}
        </h2>
    </x-slot>

    @php
        // Деньги приходят копейками (спека §4). $creating — панель создания снова
        // открыта после ошибки валидации, чтобы были видны ошибки и старый ввод.
        $money = fn ($kopecks) => number_format(((int) $kopecks) / 100, 2, ',', ' ') . ' ₽';
        $today = now()->toDateString();
        // Понятие отрасли (спека §4.4): слово словаря без склонений, в фразах — с маленькой буквы.
        $orderTerm = term('order', 'Заказ');
        $creating = $canCreate && $errors->any() && (old('client_id') !== null || old('items') !== null);
        // Строки позиций: старый ввод при ошибке валидации, иначе одна пустая строка.
        $oldItems = old('items');
        $rowsInit = is_array($oldItems) && $oldItems !== []
            ? array_values(array_map(fn ($row, $i) => [
                'uid' => $i + 1,
                'product_id' => $row['product_id'] ?? '',
                'qty' => $row['qty'] ?? 1,
            ], $oldItems, array_keys($oldItems)))
            : [['uid' => 1, 'product_id' => '', 'qty' => 1]];
        $selectClass = 'block mt-1 w-full border-line-input bg-surface-card text-ink focus:border-brand focus:ring-brand rounded-md shadow-sm';
        $linkButtonClass = 'inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150';
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6"
             x-data="{
                creating: @js($creating),
                rows: @js($rowsInit),
                seq: {{ count($rowsInit) }},
                rub: @js(((int) (old('prepayment') ?? 0)) / 100),
                metrics: @js($metrics),
                // Фидбек пп. 4, 17: после drag-n-drop счётчики сверху пересчитываются
                // без перезагрузки (recount() доски). Формат денег — как у $money в PHP.
                money(kop) {
                    const [int, frac] = ((Number(kop) || 0) / 100).toFixed(2).split('.');
                    return int.replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ',' + frac + ' ₽';
                },
                addRow() { this.rows.push({ uid: ++this.seq, product_id: '', qty: 1 }); },
                removeRow(index) { this.rows.splice(index, 1); },
             }">
            @if (session('success'))
                <div class="p-4 bg-status-success/10 text-status-success rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('warnings'))
                <div class="p-4 bg-status-warning/10 text-status-warning rounded-lg">
                    <ul class="list-disc list-inside space-y-1">
                        @foreach ((array) session('warnings') as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Показатели сверху (спека §8.1, §9). «К получению» — деньги, исполнителю не видны.
                 Значения в Alpine-состоянии (metrics) — доска обновляет их после drag-n-drop. --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div class="p-4 bg-surface-card shadow sm:rounded-lg">
                    <div class="text-xs text-ink-secondary">{{ __('В работе') }}</div>
                    <div class="mt-1 text-2xl font-semibold text-ink" x-text="metrics.in_work">{{ $metrics['in_work'] }}</div>
                </div>

                <div class="p-4 bg-surface-card shadow sm:rounded-lg">
                    <div class="text-xs text-ink-secondary">{{ __('К отгрузке') }}</div>
                    <div class="mt-1 text-2xl font-semibold text-ink" x-text="metrics.to_ship">{{ $metrics['to_ship'] }}</div>
                </div>

                @if ($canPrices)
                    <div class="p-4 bg-surface-card shadow sm:rounded-lg">
                        <div class="text-xs text-ink-secondary">{{ __('К получению') }}</div>
                        <div class="mt-1 text-2xl font-semibold text-ink" x-text="money(metrics.to_receive)">{{ $money($metrics['to_receive']) }}</div>
                    </div>
                @endif

                <a href="{{ route('orders.index', ['due' => 'overdue']) }}"
                   class="p-4 bg-surface-card shadow sm:rounded-lg hover:bg-surface-hover transition ease-in-out duration-150">
                    <div class="text-xs text-ink-secondary">{{ __('Просроченные') }}</div>
                    <div class="mt-1 text-2xl font-semibold"
                         :class="metrics.overdue > 0 ? 'text-status-danger' : 'text-ink'"
                         x-text="metrics.overdue">{{ $metrics['overdue'] }}</div>
                </a>
            </div>

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <form method="GET" action="{{ route('orders.index') }}" class="flex flex-wrap items-end gap-3">
                        <div>
                            <x-input-label for="status-filter" :value="__('Статус')" />
                            <select id="status-filter" name="status" onchange="this.form.submit()" class="{{ $selectClass }}">
                                <option value="">{{ __('Все статусы') }}</option>
                                @foreach ($statuses as $status)
                                    <option value="{{ $status->key }}" @selected($statusFilter === $status->key)>{{ $status->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Поиск по вхождению: номер заказа или имя клиента (фидбек п. 9); Enter отправляет форму --}}
                        <div>
                            <x-input-label for="order-search" :value="__('Поиск')" />
                            <x-text-input id="order-search" name="q" type="search" :value="$searchQuery"
                                          placeholder="{{ __('Номер или клиент') }}" class="block w-full sm:w-56"
                                          autocomplete="off" />
                        </div>

                        <label class="flex items-center gap-2 pb-2.5 text-sm text-ink-secondary">
                            <input type="checkbox" name="due" value="overdue" onchange="this.form.submit()"
                                   @checked($dueFilter === 'overdue')
                                   class="rounded border-line-input text-brand-orange bg-surface-card focus:ring-brand" />
                            {{ __('Просроченные') }}
                        </label>

                        @if ($statusFilter !== '' || $dueFilter !== '' || $searchQuery !== null)
                            <a href="{{ route('orders.index') }}" class="pb-2.5 text-sm text-ink-secondary underline hover:text-ink">
                                {{ __('Сбросить') }}
                            </a>
                        @endif
                    </form>

                    <div class="flex flex-wrap items-center gap-2">
                        {{-- Экран заданий требует tasks.view: без права ссылка вела на 403 --}}
                        @if (Auth::user()?->can('tasks.view'))
                            <a href="{{ route('tasks.index') }}" class="{{ $linkButtonClass }}">{{ __('Задания') }}</a>
                        @endif

                        @if ($canCreate)
                            <x-primary-button type="button" x-show="! creating" @click="creating = true">
                                {{ __('Новый') }} {{ mb_lcfirst($orderTerm) }}
                            </x-primary-button>
                        @endif
                    </div>
                </div>

                @if ($canCreate)
                    <div x-show="creating" x-cloak class="mt-4 border border-line rounded-lg p-4">
                        <form method="POST" action="{{ route('orders.store') }}">
                            @csrf

                            <h4 class="font-medium text-ink">{{ __('Новый') }} {{ mb_lcfirst($orderTerm) }}</h4>

                            {{-- Проблемы мастерской (нет статусов) не привязаны к полю формы --}}
                            <x-input-error :messages="$errors->get('status_id')" class="mt-2" />

                            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <x-input-label for="order-client" :value="__('Клиент')" />
                                    <select id="order-client" name="client_id" required class="{{ $selectClass }}">
                                        <option value="">{{ __('Выберите клиента') }}</option>
                                        @foreach ($clients as $client)
                                            <option value="{{ $client->id }}" @selected(old('client_id') == $client->id)>
                                                {{ $client->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('client_id')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="order-due" :value="__('Срок')" />
                                    <x-text-input id="order-due" name="due_date" type="date" class="block mt-1 w-full" :value="old('due_date')" />
                                    <x-input-error :messages="$errors->get('due_date')" class="mt-2" />
                                </div>

                                {{-- Объект обслуживания (спека §4.3): показывается, только если в мастерской есть объекты --}}
                                @if ($assets->isNotEmpty())
                                    <div>
                                        <x-input-label for="order-asset" :value="term('asset', 'Объект')" />
                                        <select id="order-asset" name="asset_id" class="{{ $selectClass }}">
                                            <option value="">{{ __('Не указан') }}</option>
                                            @foreach ($assets as $asset)
                                                <option value="{{ $asset->id }}" @selected(old('asset_id') == $asset->id)>
                                                    {{ $asset->title }}
                                                    @if ($asset->client)
                                                        ({{ $asset->client->name }})
                                                    @endif
                                                </option>
                                            @endforeach
                                        </select>
                                        <x-input-error :messages="$errors->get('asset_id')" class="mt-2" />
                                    </div>
                                @endif
                            </div>

                            {{-- Свои поля заказа (спека §4.4) --}}
                            @if ($orderFieldDefs->isNotEmpty())
                                <div class="mt-4">
                                    <h5 class="text-sm font-semibold text-ink-secondary">{{ __('Свои поля') }}</h5>
                                    <div class="mt-2 grid gap-4 sm:grid-cols-2">
                                        <x-custom-field-inputs :defs="$orderFieldDefs" />
                                    </div>
                                </div>
                            @endif

                            <div class="mt-4">
                                <h5 class="text-sm font-semibold text-ink-secondary">{{ __('Позиции') }}</h5>

                                <div class="mt-2 space-y-2">
                                    <template x-for="(row, index) in rows" :key="row.uid">
                                        <div class="flex items-center gap-2">
                                            <select :name="`items[${index}][product_id]`" x-model="row.product_id" class="min-w-0 flex-1 {{ $selectClass }} mt-0">
                                                <option value="">{{ __('Выберите изделие') }}</option>
                                                @foreach ($products as $product)
                                                    <option value="{{ $product->id }}">{{ $product->name }}</option>
                                                @endforeach
                                            </select>

                                            {{-- Штуки изделия — только целые (фидбек): браузер не пропустит дробь --}}
                                            <input type="number" :name="`items[${index}][qty]`" min="1" step="1" x-model.number="row.qty" title="Количество"
                                                   class="w-24 shrink-0 rounded-md border-line-input bg-surface-card text-ink focus:border-brand focus:ring-brand shadow-sm" />

                                            <button type="button" @click="removeRow(index)" title="Убрать строку"
                                                    class="shrink-0 text-ink-secondary hover:text-status-danger">×</button>
                                        </div>
                                    </template>
                                </div>

                                <button type="button" @click="addRow()"
                                        class="mt-3 text-sm font-medium text-brand-orange hover:text-brand-orange-hover">
                                    + {{ __('Добавить позицию') }}
                                </button>
                                <x-input-error :messages="$errors->get('items.*.product_id')" class="mt-2" />
                                <x-input-error :messages="$errors->get('items.*.qty')" class="mt-2" />
                            </div>

                            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <x-input-label for="order-prepayment" :value="__('Предоплата, ₽')" />
                                    <x-text-input id="order-prepayment" type="number" min="0" step="0.01"
                                                  x-model.number="rub" class="block mt-1 w-full" />
                                    {{-- в БД деньги хранятся копейками --}}
                                    <input type="hidden" name="prepayment" :value="Math.round((Number(rub) || 0) * 100)">
                                    <x-input-error :messages="$errors->get('prepayment')" class="mt-2" />
                                </div>

                                <div>
                                    <x-input-label for="order-note" :value="__('Заметка')" />
                                    <textarea id="order-note" name="note" rows="2"
                                              class="block mt-1 w-full border-line-input bg-surface-card text-ink focus:border-brand focus:ring-brand rounded-md shadow-sm">{{ old('note') }}</textarea>
                                    <x-input-error :messages="$errors->get('note')" class="mt-2" />
                                </div>
                            </div>

                            <div class="mt-4 flex flex-wrap items-center gap-3">
                                <x-primary-button>{{ __('Создать') }} {{ mb_lcfirst($orderTerm) }}</x-primary-button>
                                <x-secondary-button type="button" @click="creating = false">{{ __('Отмена') }}</x-secondary-button>
                            </div>
                        </form>
                    </div>
                @endif

                {{-- Список — на телефоне (спека §8.1); от 900 px вместо него показывается доска --}}
                <div class="bs:hidden">
                    @if (empty($orders))
                        <p class="mt-4 text-sm text-ink-secondary">{{ __('Заказов пока нет') }}</p>
                    @else
                        <ul class="mt-4 space-y-2">
                            @foreach ($orders as $row)
                                @php($overdue = $row['due_date'] !== null && $row['due_date'] < $today)
                                <li class="flex flex-col gap-3 rounded-lg border border-line bg-surface-card px-4 py-3 shadow-sm transition ease-in-out duration-150 hover:border-brand-orange hover:bg-surface-hover lg:flex-row lg:items-center lg:justify-between">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <a href="{{ route('orders.show', $row['id']) }}"
                                               class="font-medium text-brand-orange hover:underline">
                                                {{ $orderTerm }} {{ $row['number'] }}
                                            </a>

                                            @if ($row['status'] !== null)
                                                <x-order-status-badge :status="$row['status']" />
                                            @endif

                                            @if ($overdue)
                                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-status-danger/10 text-status-danger bg-status-danger/10 text-status-danger">
                                                    {{ __('Просрочен') }}
                                                </span>
                                            @endif
                                        </div>

                                        <div class="mt-1 text-xs text-ink-secondary">
                                            <span>{{ $clients->firstWhere('id', $row['client_id'])?->name ?? __('без клиента') }}</span>

                                            @if ($row['due_date'] !== null)
                                                <span class="mx-1">·</span>
                                                <span class="{{ $overdue ? 'text-status-danger font-medium' : '' }}">
                                                    {{ __('срок') }}: {{ date('d.m.Y', strtotime($row['due_date'])) }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>

                                    {{-- Суммы видны только с orders.view scope «all» (критерий 11.5) --}}
                                    @if ($canPrices)
                                        <div class="whitespace-nowrap text-sm text-ink">
                                            {{ $money($row['total']) }}
                                            @if ($row['balance_due'] > 0)
                                                <span class="text-xs text-ink-secondary">
                                                    ({{ __('остаток') }} {{ $money($row['balance_due']) }})
                                                </span>
                                            @endif
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                {{-- Доска по статусам — на компьютере от 900 px (спека §8.1); колонки скроллятся горизонтально.
                     Смена статуса перетаскиванием: нативный drag-n-drop без зависимостей, сброс уходит
                     на POST orders.status; при ошибке карточка возвращается в свою колонку. --}}
                <div class="hidden bs:block" data-order-board
                     x-data="{
                        dragId: null,
                        over: null,
                        error: '',
                        canPrices: @js($canPrices),
                        emptyHtml: '<div data-board-empty class=\'rounded-md border border-dashed border-line py-6 text-center text-xs text-ink-secondary\'>' + @js(__('Пусто')) + '</div>',
                        bump(column, delta) {
                            const el = column.querySelector('[data-board-count]');
                            if (el) el.textContent = String((parseInt(el.textContent, 10) || 0) + delta);
                        },
                        hideEmpty(column) {
                            const el = column.querySelector('[data-board-empty]');
                            if (el) el.remove();
                        },
                        showEmpty(column) {
                            const list = column.querySelector('[data-board-cards]');
                            if (! list.querySelector('[data-board-card]') && ! list.querySelector('[data-board-empty]')) {
                                list.insertAdjacentHTML('beforeend', this.emptyHtml);
                            }
                        },
                        // Пересчёт показателей сверху из колонок доски — те же правила, что в
                        // OrderController::metrics(): «к отгрузке» — колонка ready, финальные не в работе,
                        // «к получению» — остатки незавершённых, просрочка — независимо от финала.
                        recount() {
                            let inWork = 0, toShip = 0, toReceive = 0, overdue = 0;
                            this.$root.querySelectorAll('[data-board-column]').forEach((column) => {
                                const cards = column.querySelectorAll('[data-board-card]');
                                if (column.dataset.final !== '1') {
                                    if (column.dataset.ready === '1') toShip += cards.length;
                                    else inWork += cards.length;
                                    cards.forEach((card) => { toReceive += Number(card.dataset.balance || 0); });
                                }
                                cards.forEach((card) => { if (card.dataset.overdue === '1') overdue++; });
                            });
                            this.metrics = { in_work: inWork, to_ship: toShip, to_receive: toReceive, overdue: overdue };
                        },
                        // Подсветка гаснет только когда курсор покинул колонку целиком:
                        // dragleave стреляет и при входе на карточку-ребёнка.
                        leave(evt) {
                            const column = evt.currentTarget;
                            if (evt.relatedTarget && column.contains(evt.relatedTarget)) return;
                            this.over = null;
                        },
                        async drop(evt) {
                            const target = evt.currentTarget;
                            const dragId = this.dragId;
                            this.dragId = null;
                            this.over = null;
                            // Селектор с кавычками: id числовой, неквадотированное значение не валидно в CSS
                            const card = dragId === null ? null : this.$root.querySelector('[data-board-card=\'' + dragId + '\']');
                            const source = card ? card.closest('[data-board-column]') : null;
                            if (!card || target === source) return;
                            const list = target.querySelector('[data-board-cards]');
                            const home = source.querySelector('[data-board-cards]');
                            list.appendChild(card);
                            this.hideEmpty(target);
                            this.showEmpty(source);
                            this.bump(target, 1);
                            this.bump(source, -1);
                            try {
                                const res = await fetch('/orders/' + card.dataset.boardCard + '/status', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': document.head.querySelector('meta[name=csrf-token]').content,
                                    },
                                    body: JSON.stringify({ status_id: Number(target.dataset.statusId) }),
                                });
                                if (!res.ok) throw new Error();
                                this.error = '';
                                this.recount();
                            } catch {
                                home.appendChild(card);
                                this.hideEmpty(source);
                                this.showEmpty(target);
                                this.bump(target, -1);
                                this.bump(source, 1);
                                this.error = @js(__('Не удалось сменить статус. Обновите страницу и попробуйте ещё раз.'));
                            }
                        },
                     }">
                    @if (empty($orders))
                        <p class="mt-4 text-sm text-ink-secondary">{{ __('Заказов пока нет') }}</p>
                    @else
                        {{-- Ошибка смены статуса: страница не перезагружается, сообщаем здесь --}}
                        <p x-show="error" x-text="error" x-cloak class="mt-4 text-sm text-status-danger"></p>

                        <div class="mt-4 flex items-start gap-3 overflow-x-auto pb-2">
                            @foreach ($board as $column)
                                @php($color = $column['status']->color ?? '#9ca3af')
                                <div class="w-64 shrink-0 rounded-lg border border-line bg-surface-hover bg-surface-card/50 transition-shadow duration-150"
                                     data-board-column="{{ $column['status']->key }}"
                                     data-status-id="{{ $column['status']->id }}"
                                     data-final="{{ $column['status']->is_final ? '1' : '0' }}"
                                     data-ready="{{ $column['status']->key === 'ready' ? '1' : '0' }}"
                                     @dragover.prevent="over = {{ $column['status']->id }}"
                                     @dragleave="leave($event)"
                                     @drop.prevent="drop($event)"
                                     :class="over === {{ $column['status']->id }} ? 'shadow-[0_0_0_1px_rgb(var(--c-brand)/0.45),0_0_20px_rgb(var(--c-brand)/0.28)]' : ''">
                                    {{-- Акцент колонки — цвет статуса (решение 50): альфа-фон и текст того же цвета --}}
                                    <div class="flex items-center justify-between gap-2 rounded-t-lg px-3 py-2 text-sm font-medium"
                                         style="background-color: {{ $color }}1a; color: {{ $color }};">
                                        <span class="truncate">{{ $column['status']->name }}</span>
                                        {{-- Текст счётчика — серый фон тёмной темы (#101114), читается на светлой подложке (фидбек) --}}
                                        <span data-board-count class="shrink-0 rounded-full bg-white/60 px-2 py-0.5 text-xs text-[#101114] bg-surface-app/60">{{ count($column['rows']) }}</span>
                                    </div>

                                    <div class="space-y-2 p-2" data-board-cards>
                                        @forelse ($column['rows'] as $row)
                                            @php($overdue = $row['due_date'] !== null && $row['due_date'] < $today)
                                            <a href="{{ route('orders.show', $row['id']) }}"
                                               {{-- Атрибуты пересчёта — на всех карточках, двигаемых и нет:
                                                    recount() считает колонки по [data-board-card] --}}
                                               data-board-card="{{ $row['id'] }}"
                                               data-overdue="{{ $overdue ? '1' : '0' }}"
                                               @if ($canPrices) data-balance="{{ $row['balance_due'] }}" @endif
                                               @if ($row['can_change_status'])
                                                   draggable="true"
                                                   @dragstart="dragId = {{ $row['id'] }}"
                                               @endif
                                               class="block rounded-md border border-line bg-surface-card p-3 hover:border-brand transition ease-in-out duration-150{{ $row['can_change_status'] ? ' cursor-grab' : '' }}">
                                                <div class="flex items-center justify-between gap-2">
                                                    <span class="truncate font-medium text-brand-orange">
                                                        {{ $orderTerm }} {{ $row['number'] }}
                                                    </span>

                                                    @if ($overdue)
                                                        <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium bg-status-danger/10 text-status-danger bg-status-danger/10 text-status-danger">
                                                            {{ __('Просрочен') }}
                                                        </span>
                                                    @endif
                                                </div>

                                                <div class="mt-1 truncate text-xs text-ink-secondary">
                                                    {{ $clients->firstWhere('id', $row['client_id'])?->name ?? __('без клиента') }}
                                                </div>

                                                {{-- Позиции кратко: первое изделие и «ещё N» --}}
                                                @if (! empty($row['items']))
                                                    <div class="mt-1 truncate text-xs text-ink-secondary">
                                                        {{ $row['items'][0]['product_name'] ?? __('без изделия') }}
                                                        @if (count($row['items']) > 1)
                                                            <span class="text-ink-secondary">
                                                                … {{ __('ещё') }} {{ count($row['items']) - 1 }}
                                                            </span>
                                                        @endif
                                                    </div>
                                                @endif

                                                @if ($row['due_date'] !== null)
                                                    <div class="mt-1 text-xs {{ $overdue ? 'text-status-danger font-medium' : 'text-ink-secondary' }}">
                                                        {{ __('срок') }}: {{ date('d.m.Y', strtotime($row['due_date'])) }}
                                                    </div>
                                                @endif

                                                {{-- Суммы видны только с orders.view scope «all» (критерий 11.5) --}}
                                                @if ($canPrices)
                                                    <div class="mt-2 text-sm font-medium text-ink">
                                                        {{ $money($row['total']) }}
                                                    </div>
                                                @endif
                                            </a>
                                        @empty
                                            {{-- Пустая колонка — тонкий плейсхолдер; при перетаскивании убирается и переносится скриптом доски --}}
                                            <div data-board-empty class="rounded-md border border-dashed border-line py-6 text-center text-xs text-ink-secondary">
                                                {{ __('Пусто') }}
                                            </div>
                                        @endforelse
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
