<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ __('Мои задания') }}
        </h2>
    </x-slot>

    @php
        // «Мои задания» (этап 10, дизайн §6, критерий 11): назначенные мне
        // и свободные этапы моих участков, порядок техкарты уже открыт.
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

            @if ($errors->any())
                <div class="p-4 bg-status-danger/10 text-status-danger rounded-lg">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h3 class="font-semibold text-lg text-ink">{{ __('Мои задания') }}</h3>
                        <p class="mt-1 text-sm text-ink-secondary">
                            {{ __('Назначенные вам этапы и свободные этапы ваших участков, которые можно начинать.') }}
                        </p>
                    </div>

                    <a href="{{ route('stages.index') }}" class="whitespace-nowrap text-sm text-ink-secondary underline hover:text-ink">
                        {{ __('К доске этапов') }}
                    </a>
                </div>

                @if (empty($stages))
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Этапов для вас пока нет') }}</p>
                @else
                    <ul class="mt-4 space-y-2">
                        @foreach ($stages as $stage)
                            <li class="flex flex-col gap-3 rounded-lg border border-line bg-surface-card px-4 py-3 shadow-sm transition ease-in-out duration-150 hover:border-brand-orange hover:bg-surface-hover lg:flex-row lg:items-center lg:justify-between">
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

                                        @if ($stage['actual_minutes'] !== null)
                                            <span class="mx-1">·</span>{{ __('факт :minutes мин', ['minutes' => $stage['actual_minutes']]) }}
                                        @endif
                                    </div>
                                </div>

                                @include('stages._actions', ['stage' => $stage])
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
