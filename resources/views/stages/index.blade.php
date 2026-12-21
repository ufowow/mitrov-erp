<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ __('Производство') }}
        </h2>
    </x-slot>

    @php
        // Доска этапов (этап 10, дизайн §6, критерий 10): колонки — участки,
        // карточки — этапы заказов. Статусы и бейджи — как на экране заданий.
        $labels = App\Models\OrderStage::statusLabels();
        $badges = App\Models\OrderStage::statusBadges();
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))
                <div class="p-4 bg-status-success/10 text-status-success rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            {{-- Ошибки действия (строгий порядок, чужой этап) — фидбек п.: снова на экране --}}
            @if ($errors->any())
                <div class="p-4 bg-status-danger/10 text-status-danger rounded-lg">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 class="font-semibold text-lg text-ink">{{ __('Этапы по участкам') }}</h3>
                        <p class="mt-1 text-sm text-ink-secondary">
                            {{ __('Этапы идут по порядку техкарты: следующий открывается после завершения предыдущего.') }}
                        </p>
                    </div>

                    {{-- Фильтр «только мои» (дизайн §6): своё назначение и свои участки --}}
                    <a href="{{ route('stages.index', $mine ? [] : ['mine' => 1]) }}"
                       class="whitespace-nowrap text-sm {{ $mine ? 'text-brand-orange font-medium' : 'text-ink-secondary underline hover:text-ink' }}">
                        {{ $mine ? __('Показаны мои — показать все') : __('Только мои') }}
                    </a>
                </div>

                @if (! $hasCenters)
                    <p class="mt-4 text-sm text-ink-secondary">
                        {{ __('Участков пока нет — этапы появятся, когда в операциях техкарты зададут участок и норму времени.') }}
                    </p>
                @elseif (empty($columns) && count($closed) === 0)
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Этапов пока нет') }}</p>
                @endif

                @if (! empty($columns))
                    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($columns as $column)
                            @php
                                $center = $column['center'];
                                $columnStages = $column['stages'];
                            @endphp
                            <div class="rounded-lg border border-line bg-surface-card p-3 shadow-sm">
                                <div class="flex items-center gap-2">
                                    @if ($center !== null)
                                        <span class="inline-block h-3 w-3 shrink-0 rounded-full" style="background-color: {{ $center->color }}"></span>
                                    @endif
                                    <span class="font-medium text-ink">{{ $center?->name ?? ($own ? __('Назначено мне') : __('Прочее')) }}</span>
                                    @unless ($center?->is_active ?? true)
                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-surface-hover text-ink-secondary">
                                            {{ __('Не активен') }}
                                        </span>
                                    @endunless
                                    <span class="ml-auto text-xs text-ink-secondary">{{ count($columnStages) }}</span>
                                </div>

                                @if (empty($columnStages))
                                    <p class="mt-3 text-sm text-ink-secondary">{{ __('Нет этапов') }}</p>
                                @else
                                    <ul class="mt-3 space-y-2">
                                        @foreach ($columnStages as $stage)
                                            <li class="flex flex-col gap-3 rounded-lg border border-line bg-surface-card px-3 py-2 shadow-sm transition ease-in-out duration-150 hover:border-brand-orange hover:bg-surface-hover">
                                                <div class="min-w-0">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <span class="font-medium text-ink">{{ $stage['name'] }}</span>

                                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $badges[$stage['status']] ?? $badges['waiting'] }}">
                                                            {{ $labels[$stage['status']] ?? $stage['status'] }}
                                                        </span>
                                                    </div>

                                                    <div class="mt-1 text-xs text-ink-secondary">
                                                        <a href="{{ route('orders.show', $stage['order_id']) }}"
                                                           class="text-brand-orange hover:underline">
                                                            {{ __('Заказ :number', ['number' => $stage['order_number']]) }}
                                                        </a>

                                                        @if ($stage['item_name'])
                                                            <span class="mx-1">·</span>{{ $stage['item_name'] }}
                                                        @endif

                                                        <span class="mx-1">·</span>{{ __('план :minutes мин', ['minutes' => $stage['planned_minutes']]) }}

                                                        {{-- Срок заказа (дизайн §6): просроченный — красным --}}
                                                        @if ($stage['order_due_date'])
                                                            @php($due = \Carbon\Carbon::parse($stage['order_due_date']))
                                                            <span class="mx-1">·</span><span class="{{ $due->lt(now()->startOfDay()) ? 'text-status-danger font-medium' : '' }}">{{ __('до :date', ['date' => $due->format('d.m')]) }}</span>
                                                        @endif

                                                        @if ($stage['actual_minutes'] !== null)
                                                            <span class="mx-1">·</span>{{ __('факт :minutes мин', ['minutes' => $stage['actual_minutes']]) }}
                                                        @endif

                                                        <span class="mx-1">·</span>{{ $stage['assignee_name'] ?: __('свободно') }}
                                                    </div>
                                                </div>

                                                @include('stages._actions', ['stage' => $stage])
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if (count($closed) > 0)
                    {{-- Закрытые этапы: возврат в работу — только с правом manage --}}
                    <details class="mt-6">
                        <summary class="cursor-pointer text-sm font-medium text-ink-secondary hover:text-ink">
                            {{ trans_choice(':count закрытый этап|:count закрытых этапа|:count закрытых этапов', count($closed)) }}
                        </summary>

                        <ul class="mt-3 space-y-2">
                            @foreach ($closed as $stage)
                                <li class="flex flex-col gap-3 rounded-lg border border-line bg-surface-card px-3 py-2 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-medium text-ink">{{ $stage['name'] }}</span>

                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $badges[$stage['status']] ?? $badges['waiting'] }}">
                                                {{ $labels[$stage['status']] ?? $stage['status'] }}
                                            </span>
                                        </div>

                                        <div class="mt-1 text-xs text-ink-secondary">
                                            <a href="{{ route('orders.show', $stage['order_id']) }}"
                                               class="text-brand-orange hover:underline">
                                                {{ __('Заказ :number', ['number' => $stage['order_number']]) }}
                                            </a>
                                            <span class="mx-1">·</span>{{ __('факт :minutes мин', ['minutes' => $stage['actual_minutes'] ?? $stage['planned_minutes']]) }}
                                        </div>
                                    </div>

                                    @include('stages._actions', ['stage' => $stage])
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
