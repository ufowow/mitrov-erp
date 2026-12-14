<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ __('Журнал отправки') }}
        </h2>
    </x-slot>

    @php
        // Журнал уведомлений (спека §15.7): видно, почему сообщение не пришло.
        // Статусы: sent — ушло, pending — ждёт, failed — ошибка, skipped — не
        // положено получателю (нет права или подписка «Выкл»).
        $statusLabels = [
            \App\Models\Notification::STATUS_SENT => ['Отправлено', 'bg-status-success/10 text-status-success bg-status-success/10 text-status-success'],
            \App\Models\Notification::STATUS_PENDING => ['Ожидает', 'bg-surface-hover text-ink bg-surface-hover text-ink'],
            \App\Models\Notification::STATUS_FAILED => ['Ошибка', 'bg-status-danger/10 text-status-danger bg-status-danger/10 text-status-danger'],
            \App\Models\Notification::STATUS_SKIPPED => ['Пропущено', 'bg-status-warning/10 text-status-warning bg-status-warning/10 text-status-warning'],
        ];
        $format = fn (?\Illuminate\Support\Carbon $date) => $date?->format('d.m.Y H:i') ?? '—';
        $linkButtonClass = 'inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150';
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-semibold text-lg text-ink">
                        {{ __('Последние :count записей', ['count' => $records->count()]) }}
                    </h3>

                    <a href="{{ route('notification-prefs.index') }}" class="{{ $linkButtonClass }}">
                        {{ __('Подписки') }}
                    </a>
                </div>

                @if ($canSeeAll)
                    {{-- Журнал всей мастерской — только для администраторов (users.manage) --}}
                    <p class="mt-1 text-sm text-ink-secondary">{{ __('Все мастерские') }}</p>
                @endif

                @if ($records->isEmpty())
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Уведомлений пока нет') }}</p>
                @else
                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-start text-ink-secondary">
                                    <th class="py-2 pe-4 font-medium">{{ __('Событие') }}</th>
                                    @if ($canSeeAll)
                                        <th class="py-2 pe-4 font-medium">{{ __('Получатель') }}</th>
                                    @endif
                                    <th class="py-2 pe-4 font-medium">{{ __('Статус') }}</th>
                                    <th class="py-2 pe-4 font-medium">{{ __('Запланировано') }}</th>
                                    <th class="py-2 pe-4 font-medium">{{ __('Время отправки') }}</th>
                                    <th class="py-2 pe-4 font-medium">{{ __('Попытки') }}</th>
                                    <th class="py-2 font-medium">{{ __('Последняя ошибка') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($records as $record)
                                    @php
                                        [$statusLabel, $statusClass] = $statusLabels[$record->status] ?? [$record->status, 'bg-surface-hover text-ink bg-surface-hover text-ink'];
                                        // Полная ошибка — в подсказке, в ячейке только первые ~100 символов.
                                        $error = \Illuminate\Support\Str::limit($record->last_error ?? '', 100);
                                    @endphp
                                    <tr>
                                        <td class="py-3 pe-4 text-ink">
                                            {{ \App\Support\NotificationEvents::label($record->event_code) }}
                                        </td>
                                        @if ($canSeeAll)
                                            <td class="py-3 pe-4 text-ink">
                                                {{ $record->user?->name ?? '—' }}
                                            </td>
                                        @endif
                                        <td class="py-3 pe-4">
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $statusClass }}">
                                                {{ $statusLabel }}
                                            </span>
                                        </td>
                                        <td class="py-3 pe-4 text-ink-secondary">{{ $format($record->scheduled_at) }}</td>
                                        <td class="py-3 pe-4 text-ink-secondary">{{ $format($record->sent_at) }}</td>
                                        <td class="py-3 pe-4 text-ink-secondary">{{ $record->attempts }}</td>
                                        <td class="py-3 text-ink-secondary" title="{{ $record->last_error }}">
                                            {{ $error ?: '—' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
