<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ __('Задания') }}
        </h2>
    </x-slot>

    @php
        $taskStatuses = ['todo' => 'Ожидает', 'in_progress' => 'В работе', 'done' => 'Готово'];
        $statusLabels = ['todo' => 'bg-surface-hover text-ink bg-surface-hover text-ink',
            'in_progress' => 'bg-brand-tint text-brand-orange bg-brand-tint text-brand-orange',
            'done' => 'bg-status-success/10 text-status-success bg-status-success/10 text-status-success'];
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))
                <div class="p-4 bg-status-success/10 text-status-success rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex flex-col items-start justify-between gap-2 sm:flex-row sm:items-center sm:gap-3">
                    <div>
                        <h3 class="font-semibold text-lg text-ink">{{ __('Задания мастерской') }}</h3>
                        {{-- Фидбек п. 6: пояснить на экране, что такое задания --}}
                        <p class="mt-1 text-sm text-ink-secondary">
                            {{ __('Задание — работа по заказу: менеджер создаёт его в карточке заказа, исполнитель берёт и завершает.') }}
                        </p>
                    </div>

                    {{-- nowrap: ссылка не переносится на узком экране --}}
                    <a href="{{ route('orders.index') }}" class="whitespace-nowrap text-sm text-ink-secondary underline hover:text-ink">
                        {{ __('К списку заказов') }}
                    </a>
                </div>

                @if (empty($tasks))
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Заданий пока нет — создайте задание из карточки заказа') }}</p>
                @else
                    <ul class="mt-4 space-y-2">
                        @foreach ($tasks as $task)
                            <li class="flex flex-col gap-3 rounded-lg border border-line bg-surface-card px-4 py-3 shadow-sm transition ease-in-out duration-150 hover:border-brand-orange hover:bg-surface-hover lg:flex-row lg:items-center lg:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium text-ink">{{ $task['title'] }}</span>

                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $statusLabels[$task['status']] ?? $statusLabels['todo'] }}">
                                            {{ $taskStatuses[$task['status']] ?? $task['status'] }}
                                        </span>
                                    </div>

                                    <div class="mt-1 text-xs text-ink-secondary">
                                        @if ($task['order_number'])
                                            <a href="{{ route('orders.show', $task['order_id']) }}"
                                               class="text-brand-orange hover:underline">
                                                {{ __('Заказ :number', ['number' => $task['order_number']]) }}
                                            </a>
                                            <span class="mx-1">·</span>
                                        @endif

                                        {{ $task['assignee_name'] ?: __('свободно') }}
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
        </div>
    </div>
</x-app-layout>
