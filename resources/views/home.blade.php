<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl leading-tight text-ink">Главная</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (count($cards) === 0)
                {{-- Ни одного права на показатели (спека §6.3) — без фальшивых нулей --}}
                <div class="p-6 bg-surface-card border border-line rounded-xl text-sm text-ink-secondary">
                    {{ __('Заказов пока нет') }}
                </div>
            @else
                {{-- Показатели (MITROV §7): карточки только по правам пользователя --}}
                <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
                    @foreach ($cards as $card)
                        <div class="p-4 bg-surface-card border border-line rounded-xl">
                            <div class="text-xs text-ink-secondary">{{ $card['label'] }}</div>
                            <div class="mt-1 text-2xl font-semibold text-ink">{{ $card['value'] }}</div>
                        </div>
                    @endforeach
                </div>

                @if ($recent !== null)
                    <section class="bg-surface-card border border-line rounded-xl">
                        <div class="flex items-center justify-between px-4 pt-4 pb-2">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-secondary">
                                {{ __('Последние заказы') }}
                            </h3>
                            <a href="{{ route('orders.index') }}" class="text-sm font-medium text-brand-orange hover:text-brand-orange-hover">
                                {{ __('Все заказы') }}
                            </a>
                        </div>

                        @if ($recent->isEmpty())
                            <p class="px-4 pb-4 text-sm text-ink-secondary">{{ __('Заказов пока нет') }}</p>
                        @else
                            <ul class="px-2 pb-2">
                                @foreach ($recent as $order)
                                    <li>
                                        <a href="{{ route('orders.show', $order) }}"
                                           class="flex items-center justify-between gap-3 px-2 py-2.5 rounded-lg hover:bg-surface-hover transition ease-in-out duration-150">
                                            <span class="min-w-0">
                                                <span class="block text-sm font-medium text-ink">
                                                    {{ __('Заказ') }} №{{ $order->number }}{{ $order->client?->name ? ' · '.$order->client->name : '' }}
                                                </span>
                                                <span class="block text-xs text-ink-secondary">
                                                    {{ $order->due_date ? __('Сдача').': '.$order->due_date->format('d.m.Y') : __('Без даты сдачи') }}
                                                </span>
                                            </span>
                                            <x-order-status-badge :status="['name' => $order->status?->name ?? '—', 'color' => $order->status?->color]" />
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
