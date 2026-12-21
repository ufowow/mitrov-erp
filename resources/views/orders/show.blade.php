@php
    // Деньги приходят копейками (спека §4); $prepayRub — предоплата в рублях для формы правки.
    $money = fn ($kopecks) => number_format(((int) $kopecks) / 100, 2, ',', ' ') . ' ₽';
    $today = now()->toDateString();
    // Понятие отрасли (спека §4.4): до секции header, она рендерится раньше.
    $orderTerm = term('order', 'Заказ');
    $overdue = $order['due_date'] !== null && $order['due_date'] < $today;
    $selectClass = 'block mt-1 w-full border-line-input bg-surface-card text-ink focus:border-brand focus:ring-brand rounded-md shadow-sm';
    $taskStatuses = ['todo' => 'Ожидает', 'in_progress' => 'В работе', 'done' => 'Готово'];
    // Количество как на складе: 2.500 → «2,5», 4.000 → «4».
    $qty = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', ' '), '0'), ',');
@endphp

<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-ink leading-tight">
                {{ $orderTerm }} {{ $order['number'] }}
            </h2>

            <a href="{{ route('orders.index') }}"
               class="text-sm text-ink-secondary hover:text-ink underline">
                {{ __('К списку заказов') }}
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))
                <div class="p-4 bg-status-success/10 text-status-success rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            {{-- Предупреждения о нехватке материалов при смене статуса (спека §5, правило 2) --}}
            @if (session('warnings'))
                <div class="p-4 bg-status-warning/10 text-status-warning rounded-lg">
                    <h3 class="font-semibold">{{ __('Не хватило материалов') }}</h3>
                    <ul class="mt-2 list-disc list-inside space-y-1">
                        @foreach ((array) session('warnings') as $warning)
                            <li>{{ $warning }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($errors->any())
                <div class="p-4 bg-status-danger/10 text-status-danger rounded-lg">
                    <ul class="list-disc list-inside space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="font-semibold text-lg text-ink">
                                {{ $orderTerm }} {{ $order['number'] }}
                            </h3>

                            @if ($order['status'] !== null)
                                <x-order-status-badge :status="$order['status']" />
                            @endif

                            @if ($overdue)
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-status-danger/10 text-status-danger bg-status-danger/10 text-status-danger">
                                    {{ __('Просрочен') }}
                                </span>
                            @endif
                        </div>

                        <div class="mt-1 text-sm text-ink-secondary">
                            {{ __('Клиент') }}: {{ $clientName ?? __('без клиента') }}

                            {{-- Объект обслуживания (спека §4.3): автомобиль клиента автомастерской --}}
                            @if ($assetTitle)
                                <span class="mx-1">·</span>
                                <span>{{ term('asset', 'Объект') }}: {{ $assetTitle }}</span>
                            @endif

                            @if ($order['due_date'] !== null)
                                <span class="mx-1">·</span>
                                <span class="{{ $overdue ? 'text-status-danger font-medium' : '' }}">
                                    {{ __('срок') }}: {{ date('d.m.Y', strtotime($order['due_date'])) }}
                                </span>
                            @endif
                        </div>

                        @if ($order['note'])
                            <p class="mt-2 text-sm text-ink-secondary whitespace-pre-line">{{ $order['note'] }}</p>
                        @endif
                    </div>

                    @if ($canChangeStatus)
                        {{-- Фидбек п. 3: выбор статуса отправляется сразу, без кнопки «Изменить» --}}
                        <form method="POST" action="{{ route('orders.status', $order['id']) }}"
                              x-data x-on:change="$el.submit()" class="shrink-0">
                            @csrf
                            <x-input-label for="order-status" :value="__('Статус')" />
                            <select id="order-status" name="status_id" class="mt-1 w-48 {{ $selectClass }}">
                                @foreach ($statuses as $status)
                                    <option value="{{ $status->id }}" @selected($order['status'] !== null && $order['status']['id'] === $status->id)>
                                        {{ $status->name }}
                                    </option>
                                @endforeach
                            </select>
                        </form>
                    @endif
                </div>

                <h4 class="mt-6 text-sm font-semibold text-ink-secondary">{{ __('Позиции') }}</h4>

                @if (empty($order['items']))
                    <p class="mt-2 text-sm text-ink-secondary">{{ __('Позиций пока нет') }}</p>
                @else
                    <div class="mt-2 overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs text-ink-secondary">
                                    <th class="py-2 font-medium">{{ __('Изделие') }}</th>
                                    <th class="py-2 font-medium">{{ __('Кол-во') }}</th>
                                    @if ($canPrices)
                                        <th class="py-2 font-medium">{{ __('Цена') }}</th>
                                        <th class="py-2 font-medium text-right">{{ __('Сумма') }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($order['items'] as $item)
                                    <tr class="text-ink">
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
                                        <td class="py-2 pr-4">{{ rtrim(rtrim(number_format((float) $item['qty'], 3, ',', ' '), '0'), ',') }}</td>
                                        @if ($canPrices)
                                            <td class="py-2 pr-4">{{ $money($item['unit_price']) }}</td>
                                            {{-- Сумма строки как на бэкенде: qty × цена, округление до копейки --}}
                                            <td class="py-2 text-right">{{ $money((int) round($item['unit_price'] * (float) $item['qty'])) }}</td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                {{-- Итого, предоплата и остаток — только с orders.view scope «all» (критерий 11.5) --}}
                @if ($canPrices)
                    <div class="mt-4 space-y-1 text-sm">
                        <div class="flex items-center justify-between">
                            <span class="text-ink-secondary">{{ __('Итого') }}</span>
                            <span class="font-semibold text-ink">{{ $money($order['total']) }}</span>
                        </div>

                        <div class="flex items-center justify-between">
                            <span class="text-ink-secondary">{{ __('Предоплата') }}</span>
                            <span class="text-ink">{{ $money($order['prepayment']) }}</span>
                        </div>

                        <div class="flex items-center justify-between">
                            <span class="text-ink-secondary">{{ __('Остаток к оплате') }}</span>
                            <span class="{{ $order['balance_due'] > 0 ? 'font-semibold text-ink' : 'text-ink' }}">
                                {{ $money($order['balance_due']) }}
                            </span>
                        </div>

                        @if (array_key_exists('margin', $order) && $order['margin'] !== null)
                            <div class="flex items-center justify-between"
                                 @class(['text-status-warning font-medium' => $order['is_low_margin'], 'text-ink' => ! $order['is_low_margin']])>
                                <span>
                                    {{ __('Маржа') }}
                                    @if ($order['is_low_margin'])
                                        — {{ __('ниже порога') }}
                                    @endif
                                </span>
                                <span>{{ number_format($order['margin'] * 100, 1, ',', ' ') }} %</span>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Себестоимость: план и факт (дополнение №1 §2.3) — по правам на себестоимость --}}
                @if ($canCost && array_key_exists('plan_cost', $order))
                    <div class="mt-4 rounded-lg bg-surface-hover/50 p-3 space-y-1 text-sm">
                        <div class="flex items-center justify-between">
                            <span class="text-ink-secondary">
                                {{ __('Себестоимость: план') }}
                                <span class="ml-1 text-xs">({{ $order['cost_basis'] === 'fact' ? __('списано') : __('до списания') }})</span>
                            </span>
                            <span class="font-medium text-ink">{{ $money($order['plan_cost']) }}</span>
                        </div>

                        @if (array_key_exists('fact_cost', $order))
                            <div class="flex items-center justify-between">
                                <span class="text-ink-secondary">{{ __('факт') }}</span>
                                <span class="text-ink">{{ $money($order['fact_cost']) }}</span>
                            </div>

                            <div class="flex items-center justify-between">
                                <span class="text-ink-secondary">{{ __('отклонение') }}</span>
                                <span class="{{ $order['deviation'] > 0
                                    ? 'font-medium text-status-danger'
                                    : ($order['deviation'] < 0 ? 'font-medium text-status-success' : 'text-ink') }}">
                                    {{ ($order['deviation'] >= 0 ? '+' : '−').$money(abs($order['deviation'])) }}
                                </span>
                            </div>
                        @endif

                        @if ($canRecalcPlan)
                            <form method="POST" action="{{ route('orders.recalc_plan', $order['id']) }}" class="pt-1"
                                  onsubmit="return confirm('{{ __('Пересчитать план заказа по текущим ценам?') }}')">
                                @csrf
                                <x-secondary-button type="submit" class="!text-xs">{{ __('Пересчитать план по текущим ценам') }}</x-secondary-button>
                            </form>
                        @endif
                    </div>
                @endif

                {{-- Предупреждение о текущей марже до списания (дополнение №1 §2.5, правило 10) --}}
                @if ($currentMarginLow && array_key_exists('current_margin', $order))
                    <div class="mt-4 rounded-lg bg-status-warning/10 text-status-warning p-3 text-sm font-medium">
                        {{ __('Текущая маржа по текущим ценам: :percent % — ниже порога', ['percent' => number_format($order['current_margin'] * 100, 1, ',', ' ')]) }}
                    </div>
                @endif

                @if ($canEdit)
                    <div class="mt-4" x-data="{ editing: false, rub: @js(((int) $order['prepayment']) / 100) }">
                        <button type="button" @click="editing = ! editing"
                                class="text-sm font-medium text-brand-orange hover:text-brand-orange-hover">
                            {{ __('Изменить предоплату') }}
                        </button>

                        <form method="POST" action="{{ route('orders.update', $order['id']) }}"
                              class="mt-3 flex flex-wrap items-end gap-3" x-show="editing" x-cloak>
                            @csrf
                            @method('PATCH')

                            <div>
                                <x-input-label for="order-prepayment" :value="__('Предоплата, ₽')" />
                                <x-text-input id="order-prepayment" type="number" min="0" step="0.01"
                                              x-model.number="rub" class="block mt-1 w-40" />
                                {{-- в БД деньги хранятся копейками --}}
                                <input type="hidden" name="prepayment" :value="Math.round((Number(rub) || 0) * 100)">
                            </div>

                            <x-primary-button class="mb-0.5">{{ __('Сохранить') }}</x-primary-button>
                            <x-secondary-button type="button" @click="editing = false" class="mb-0.5">{{ __('Отмена') }}</x-secondary-button>
                        </form>
                    </div>
                @endif

                @if ($canDelete)
                    <form method="POST" action="{{ route('orders.destroy', $order['id']) }}" class="mt-6"
                          onsubmit="return confirm('{{ __('Удалить заказ :number?', ['number' => $order['number']]) }}')">
                        @csrf
                        @method('DELETE')
                        <x-danger-button>
                            {{ __('Удалить заказ') }}
                        </x-danger-button>
                    </form>
                @endif
            </div>

            {{-- Производство (этап 10, дизайн §6): цепочки этапов позиций; блок «Задания» остаётся до его демонтажа --}}
            @if ($canStages && count($stageChains) > 0)
                @php
                    $stageLabels = App\Models\OrderStage::statusLabels();
                    $stageBadges = App\Models\OrderStage::statusBadges();
                @endphp
                <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                    <h3 class="font-semibold text-lg text-ink">{{ __('Производство') }}</h3>

                    @if ($stagesWithoutNorm > 0)
                        <p class="mt-3 p-3 rounded-lg bg-status-warning/10 text-status-warning text-sm">
                            {{ trans_choice('У :count этапа не задана норма времени|У :count этапов не задана норма времени|У :count этапов не задана норма времени', $stagesWithoutNorm) }}
                        </p>
                    @endif

                    @foreach ($stageChains as $chain)
                        <h4 class="mt-4 text-sm font-semibold text-ink-secondary">
                            {{ __('Позиция') }}: {{ $chain['item_name'] }} × {{ $qty($chain['item_qty']) }}
                        </h4>

                        <ul class="mt-2 space-y-2">
                            @foreach ($chain['stages'] as $stage)
                                <li class="flex flex-col gap-3 rounded-lg border border-line bg-surface-card px-4 py-3 shadow-sm transition ease-in-out duration-150 hover:border-brand-orange hover:bg-surface-hover lg:flex-row lg:items-center lg:justify-between">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            @if ($stage['work_center_color'])
                                                <span class="inline-block h-3 w-3 shrink-0 rounded-full" style="background-color: {{ $stage['work_center_color'] }}"></span>
                                            @endif

                                            <span class="font-medium text-ink">{{ $stage['name'] }}</span>

                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $stageBadges[$stage['status']] ?? $stageBadges['waiting'] }}">
                                                {{ $stageLabels[$stage['status']] ?? $stage['status'] }}
                                            </span>
                                        </div>

                                        <div class="mt-1 text-xs text-ink-secondary">
                                            {{ __('план :minutes мин', ['minutes' => $stage['planned_minutes']]) }}

                                            @if ($stage['actual_minutes'] !== null)
                                                <span class="mx-1">·</span>{{ __('факт :minutes мин', ['minutes' => $stage['actual_minutes']]) }}
                                            @endif

                                            <span class="mx-1">·</span>{{ $stage['assignee_name'] ?: __('свободно') }}
                                        </div>
                                    </div>

                                    @include('stages._actions', ['stage' => $stage, 'memberships' => $stageMemberships])
                                </li>
                            @endforeach
                        </ul>
                    @endforeach
                </div>
            @endif

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <h3 class="font-semibold text-lg text-ink">{{ __('Задания') }}</h3>

                @if ($canAssign)
                    <form method="POST" action="{{ route('tasks.store') }}" class="mt-3 flex flex-wrap items-end gap-3">
                        @csrf
                        <input type="hidden" name="order_id" value="{{ $order['id'] }}">

                        <div class="grow max-w-md">
                            <x-input-label for="task-title" :value="__('Новое задание')" />
                            <x-text-input id="task-title" name="title" class="block mt-1 w-full" required
                                          placeholder="{{ __('Например: покраска каркаса') }}" />
                            <x-input-error :messages="$errors->get('title')" class="mt-2" />
                        </div>

                        <x-primary-button class="mb-0.5">{{ __('Добавить') }}</x-primary-button>
                    </form>
                @endif

                @if (empty($tasks))
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Заданий пока нет') }}</p>
                @else
                    <ul class="mt-4 space-y-2">
                        @foreach ($tasks as $task)
                            <li class="flex flex-col gap-3 rounded-lg border border-line bg-surface-card px-4 py-3 shadow-sm transition ease-in-out duration-150 hover:border-brand-orange hover:bg-surface-hover lg:flex-row lg:items-center lg:justify-between">
                                <div class="min-w-0">
                                    <div class="font-medium text-ink">{{ $task['title'] }}</div>
                                    <div class="mt-0.5 text-xs text-ink-secondary">
                                        {{ $taskStatuses[$task['status']] ?? $task['status'] }}
                                        @if ($task['assignee_name'])
                                            <span class="mx-1">·</span>{{ $task['assignee_name'] }}
                                        @else
                                            <span class="mx-1">·</span>{{ __('свободно') }}
                                        @endif
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($scopeTake !== null && $task['status'] === 'todo'
                                        && ($task['assignee_id'] === null || $task['assignee_id'] === $userId || $scopeTake === 'all'))
                                        <form method="POST" action="{{ route('tasks.take', $task['id']) }}">
                                            @csrf
                                            <x-secondary-button type="submit">{{ __('Взять') }}</x-secondary-button>
                                        </form>
                                    @endif

                                    @if ($scopeComplete !== null && $task['status'] === 'in_progress'
                                        && ($task['assignee_id'] === $userId || $scopeComplete === 'all'))
                                        <form method="POST" action="{{ route('tasks.complete', $task['id']) }}">
                                            @csrf
                                            <x-primary-button>{{ __('Завершить') }}</x-primary-button>
                                        </form>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Блок «Закупка» (этап 16): потребность минус склад, заявка на закупку --}}
            @if ($canGenerate || $canViewDocuments)
                <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <h3 class="font-semibold text-lg text-ink">{{ __('Закупка') }}</h3>

                        @if ($canGenerate)
                            <form method="POST" action="{{ route('orders.purchase_request', $order['id']) }}" class="shrink-0">
                                @csrf
                                <x-primary-button>{{ __('Сформировать заявку') }}</x-primary-button>
                            </form>
                        @endif
                    </div>

                    <x-input-error :messages="$errors->get('template_id')" class="mt-2" />

                    @if ($purchaseEmptyComposition)
                        <p class="mt-4 text-sm text-ink-secondary">{{ __('Состав заказа пуст') }}</p>
                    @elseif (count($purchaseNeed['rows']) === 0 && count($purchaseNeed['unconvertible']) === 0)
                        <p class="mt-4 text-sm text-ink-secondary">{{ __('Закупать нечего — склад покрывает потребность.') }}</p>
                    @else
                        <table class="mt-4 w-full text-sm">
                            <thead>
                                <tr class="text-left text-ink-secondary">
                                    <th class="py-2 font-medium">{{ __('Материал') }}</th>
                                    <th class="py-2 text-right font-medium">{{ __('Потребность') }}</th>
                                    <th class="py-2 text-right font-medium">{{ __('Склад') }}</th>
                                    <th class="py-2 text-right font-medium">{{ __('Закупить') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($purchaseNeed['rows'] as $row)
                                    <tr class="border-t border-line">
                                        <td class="py-2 text-ink">{{ $row['name'] }}</td>
                                        <td class="py-2 text-right text-ink-secondary">{{ $qty($row['need']) }} {{ $row['unit'] }}</td>
                                        <td class="py-2 text-right text-ink-secondary">{{ $qty($row['stock']) }} {{ $row['unit'] }}</td>
                                        <td class="py-2 text-right font-semibold text-ink">{{ $qty($row['purchaseQty']) }} {{ $row['purchaseUnit'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>

                        @if (count($purchaseNeed['unconvertible']) > 0)
                            <ul class="mt-3 space-y-1 text-sm text-status-warning">
                                @foreach ($purchaseNeed['unconvertible'] as $entry)
                                    <li>{{ __('У :name нет закупочной единицы с коэффициентом — закупка считается вручную.', ['name' => $entry['name']]) }}</li>
                                @endforeach
                            </ul>
                        @endif
                    @endif

                    @if ($canViewDocuments && $purchaseDocuments->isNotEmpty())
                        <ul class="mt-4 space-y-2">
                            @foreach ($purchaseDocuments as $index => $document)
                                <li class="flex flex-col gap-2 rounded-lg border border-line px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="min-w-0">
                                        <span class="font-medium text-ink">{{ $document->number }}</span>
                                        <span class="ml-2 text-xs text-ink-secondary">
                                            {{ __('версия :n', ['n' => $index + 1]) }} · {{ $document->generated_at?->format('d.m.Y H:i') }}
                                            @if ($document->sent_at !== null) · {{ __('отправлен') }} @endif
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-3 shrink-0">
                                        <a href="{{ route('documents.pdf', $document) }}" class="text-sm text-brand-orange hover:underline">
                                            {{ __('Скачать') }}
                                        </a>

                                        @if ($canSendDocuments && $purchaseChatConfigured && $purchaseDocuments->last()->is($document))
                                            <form method="POST" action="{{ route('documents.send_telegram', $document) }}">
                                                @csrf
                                                <x-secondary-button type="submit">{{ __('Отправить в чат') }}</x-secondary-button>
                                            </form>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            {{-- Блок «Документы» (спека §8.1, §8.5): автогенерированный акт триггера «Отгружен» появляется здесь же --}}
            @if ($canViewDocuments || $canGenerate)
                @php
                    // В форме генерации выбран шаблон по умолчанию (счёт/акт), иначе первый в списке.
                    $defaultTemplateId = $documentTemplates->firstWhere('is_default', true)?->id ?? $documentTemplates->first()?->id;
                @endphp

                <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <h3 class="font-semibold text-lg text-ink">{{ __('Документы') }}</h3>

                        @if ($canGenerate && $documentTemplates->isNotEmpty())
                            <form method="POST" action="{{ route('orders.documents.store', $order['id']) }}"
                                  class="flex flex-wrap items-end gap-2 shrink-0">
                                @csrf
                                <div>
                                    <x-input-label for="document-template" :value="__('Шаблон')" />
                                    <select id="document-template" name="template_id" class="mt-1 w-56 {{ $selectClass }}">
                                        @foreach ($documentTemplates as $template)
                                            <option value="{{ $template->id }}" @selected($template->id === $defaultTemplateId)>
                                                {{ $template->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <x-primary-button class="mb-0.5">{{ __('Сгенерировать') }}</x-primary-button>
                            </form>
                        @endif
                    </div>

                    @if ($canViewDocuments)
                        @if ($documents->isEmpty())
                            <p class="mt-4 text-sm text-ink-secondary">{{ __('Документов пока нет') }}</p>
                        @else
                            <ul class="mt-4 space-y-2">
                                @foreach ($documents as $document)
                                    <li class="flex flex-col gap-3 rounded-lg border border-line bg-surface-card px-4 py-3 shadow-sm transition ease-in-out duration-150 hover:border-brand-orange hover:bg-surface-hover lg:flex-row lg:items-center lg:justify-between">
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="font-medium text-ink">{{ $document->number }}</span>

                                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-surface-hover text-ink bg-surface-hover text-ink">
                                                    {{ $documentTypes[$document->type] ?? $document->type }}
                                                </span>

                                                @if ($document->sent_at !== null)
                                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-status-success/10 text-status-success bg-status-success/10 text-status-success">
                                                        {{ __('отправлен') }}
                                                    </span>
                                                @endif
                                            </div>

                                            @if ($document->template !== null)
                                                <div class="mt-0.5 text-xs text-ink-secondary">{{ $document->template->name }}</div>
                                            @endif
                                        </div>

                                        <div class="flex flex-wrap items-center gap-3 shrink-0">
                                            <a href="{{ route('documents.show', $document) }}" target="_blank"
                                               class="text-sm text-brand-orange hover:underline">
                                                {{ __('Предпросмотр') }}
                                            </a>

                                            <a href="{{ route('documents.pdf', [$document, 'view' => 1]) }}" target="_blank"
                                               class="text-sm text-brand-orange hover:underline">
                                                PDF
                                            </a>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endif
                </div>
            @endif

            {{-- Карточка изделия: открытие по имени позиции (данные приносит products.show) --}}
            @include('products._card')
        </div>
    </div>
</x-app-layout>
