<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ __('Цех') }}
        </h2>
    </x-slot>

    @php
        // Загрузка участков (этап 10, дизайн §4): данные — payloads сервиса
        // (кэш минута), пороги цветов — там же. Остаток показывается в часах.
        $barColors = ['ok' => 'bg-status-success', 'warning' => 'bg-status-warning', 'danger' => 'bg-status-danger'];
        $textColors = ['ok' => 'text-status-success', 'warning' => 'text-status-warning', 'danger' => 'text-status-danger'];
        $hours = fn (int $minutes) => rtrim(rtrim(number_format($minutes / 60, 1, ',', ' '), '0'), ',');
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 class="font-semibold text-lg text-ink">{{ __('Загрузка участков') }}</h3>
                        <p class="mt-1 text-sm text-ink-secondary">
                            {{ __('Остаток работы против мощности на :days рабочих дней.', ['days' => $horizon]) }}
                        </p>
                    </div>

                    <a href="{{ route('stages.index') }}"
                       class="whitespace-nowrap text-sm font-medium text-brand-orange underline hover:text-ink">
                        {{ __('Открыть производство') }}
                    </a>
                </div>

                @if ($centers->isEmpty())
                    <p class="mt-4 text-sm text-ink-secondary">
                        {{ __('Участков пока нет — загрузка появится, когда в мастерской заведут участки.') }}
                    </p>
                @else
                    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($centers as $center)
                            <div class="rounded-lg border border-line bg-surface-card p-3 shadow-sm">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="inline-block h-3 w-3 shrink-0 rounded-full" style="background-color: {{ $center['color'] }}"></span>

                                    <span class="font-medium text-ink">{{ $center['name'] }}</span>

                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-brand-tint text-brand-orange">
                                        {{ trans_choice(':count участник|:count участника|:count участников', $center['members_count']) }}
                                    </span>
                                </div>

                                <div class="mt-1 text-xs text-ink-secondary">
                                    {{ $center['workers_count'] }} чел ×
                                    {{ rtrim(rtrim(number_format($center['hours_per_day'], 2, '.', ''), '0'), '.') }} ч/дн
                                    · {{ $center['days_label'] }}
                                </div>

                                @if ($center['daily_capacity_minutes'] === 0)
                                    <p class="mt-3 text-sm text-status-warning">{{ __('Мощность не задана') }}</p>
                                @else
                                    <div class="mt-3 flex items-baseline justify-between gap-2">
                                        <span class="text-sm text-ink-secondary">
                                            {{ __('Остаток: :hours ч', ['hours' => $hours($center['remaining_minutes'])]) }}
                                        </span>

                                        @if ($center['load_percent'] !== null)
                                            <span class="font-semibold {{ $textColors[$center['level']] }}">{{ $center['load_percent'] }} %</span>
                                        @endif
                                    </div>

                                    <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-surface-hover">
                                        {{-- Полоса — максимум 100 %: сам процент показывается как есть (spec §4.2) --}}
                                        <div class="h-full rounded-full {{ $barColors[$center['level']] }}"
                                             style="width: {{ min(100, $center['load_percent']) }}%"></div>
                                    </div>

                                    <div class="mt-2 text-xs text-ink-secondary">
                                        {{ __('Мощность :hours ч/день', ['hours' => $hours($center['daily_capacity_minutes'])]) }}

                                        @if ($center['queue_until'])
                                            <span class="mx-1">·</span>
                                            {{ __('Очередь до :date', ['date' => \Carbon\Carbon::parse($center['queue_until'])->format('d.m')]) }}
                                        @endif
                                    </div>
                                @endif

                                @if ($center['stages_count'] === 0)
                                    <p class="mt-3 text-sm text-status-success">{{ __('Свободен') }}</p>
                                @else
                                    <p class="mt-3 text-xs text-ink-secondary">
                                        {{ trans_choice(':count этап в работе|:count этапа в работе|:count этапов в работе', $center['stages_count']) }}
                                    </p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
