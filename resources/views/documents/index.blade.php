<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-ink leading-tight">
                {{ __('Документы') }}
            </h2>

            {{-- Управление шаблонами (documents.generate) доступно ссылкой отсюда, отдельного пункта меню нет --}}
            <a href="{{ route('documents.templates.index') }}"
               class="text-sm text-ink-secondary hover:text-ink underline">
                {{ __('Шаблоны') }}
            </a>
        </div>
    </x-slot>

    @php
        // Документы приходят презентованными массивами (DocumentController::present):
        // даты — ISO-строки, деньги в документ не входят, поэтому скрытий по правам не нужно.
        $date = fn (?string $value) => $value === null ? '—' : date('d.m.Y H:i', strtotime($value));
        $typeBadge = [
            'invoice' => 'bg-brand-tint text-brand-orange bg-brand-tint text-brand-orange',
            'act' => 'bg-status-success/10 text-status-success bg-status-success/10 text-status-success',
        ];
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))
                <div class="p-4 bg-status-success/10 text-status-success rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                {{-- Фильтр по заказу: ссылка с карточки приходит с ?order_id, сброс ведёт ко всем документам --}}
                @if ($order !== null)
                    <div class="mb-4 flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium bg-surface-hover text-ink bg-surface-hover text-ink">
                            {{ __('Заказ :number', ['number' => $order->number]) }}
                        </span>

                        <a href="{{ route('documents.index') }}"
                           class="text-xs text-ink-secondary underline hover:text-ink">
                            {{ __('Сбросить') }}
                        </a>
                    </div>
                @endif

                @if (empty($documents))
                    <p class="text-sm text-ink-secondary">{{ __('Документов пока нет') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs text-ink-secondary">
                                    <th class="py-2 pr-4 font-medium">{{ __('Номер') }}</th>
                                    <th class="py-2 pr-4 font-medium">{{ __('Тип') }}</th>
                                    <th class="py-2 pr-4 font-medium">{{ __('Заказ') }}</th>
                                    <th class="py-2 pr-4 font-medium">{{ __('Клиент') }}</th>
                                    <th class="py-2 pr-4 font-medium">{{ __('Создан') }}</th>
                                    <th class="py-2 pr-4 font-medium">{{ __('Отправлен') }}</th>
                                    <th class="py-2 font-medium text-right">{{ __('Действия') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($documents as $document)
                                    <tr class="text-ink align-top">
                                        <td class="py-3 pr-4 whitespace-nowrap font-medium">{{ $document['number'] }}</td>
                                        <td class="py-3 pr-4">
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap {{ $typeBadge[$document['type']] ?? 'bg-surface-hover text-ink bg-surface-hover text-ink' }}">
                                                {{ $types[$document['type']] ?? $document['type'] }}
                                            </span>
                                        </td>
                                        <td class="py-3 pr-4">
                                            <a href="{{ route('orders.show', $document['order_id']) }}"
                                               class="text-brand-orange hover:underline">
                                                {{ __('Заказ :number', ['number' => $document['order_number']]) }}
                                            </a>
                                        </td>
                                        <td class="py-3 pr-4">{{ $document['client_name'] ?? __('без клиента') }}</td>
                                        <td class="py-3 pr-4 whitespace-nowrap">{{ $date($document['generated_at']) }}</td>
                                        <td class="py-3 pr-4 whitespace-nowrap">
                                            @if ($document['sent_at'] !== null)
                                                <span class="text-status-success">{{ __('отправлен') }}</span>
                                                <span class="block text-xs text-ink-secondary">{{ $date($document['sent_at']) }}</span>
                                            @else
                                                <span class="text-ink-secondary">{{ __('не отправлен') }}</span>
                                            @endif
                                        </td>
                                        {{-- nowrap: кнопки строки не переносятся на новую строку (фидбек п. 12) --}}
                                        <td class="py-3 whitespace-nowrap">
                                            <div class="flex items-center justify-end gap-2">
                                                {{-- Предпросмотр — готовый HTML шаблона, без вёрстки экранов (спека §8.5) --}}
                                                <a href="{{ route('documents.show', $document['id']) }}" target="_blank"
                                                   class="text-brand-orange hover:underline whitespace-nowrap">
                                                    {{ __('Предпросмотр') }}
                                                </a>

                                                <a href="{{ route('documents.pdf', $document['id']) }}"
                                                   class="text-brand-orange hover:underline whitespace-nowrap">
                                                    PDF
                                                </a>

                                                @if ($canSend && $document['sent_at'] === null)
                                                    <form method="POST" action="{{ route('documents.send', $document['id']) }}">
                                                        @csrf
                                                        <x-secondary-button type="submit">{{ __('Отправить') }}</x-secondary-button>
                                                    </form>
                                                @endif

                                                <form method="POST" action="{{ route('documents.destroy', $document['id']) }}"
                                                      onsubmit="return confirm('{{ __('Удалить документ «:number»?', ['number' => $document['number']]) }}')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <x-danger-button>{{ __('Удалить') }}</x-danger-button>
                                                </form>
                                            </div>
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
