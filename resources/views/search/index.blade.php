<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl leading-tight text-ink">Поиск</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-4">
            {{-- Строка поиска на странице результата: уточнить запрос --}}
            <x-global-search class="w-full" />

            @if ($q === null)
                <p class="p-6 bg-surface-card border border-line rounded-xl text-sm text-ink-secondary">
                    {{ __('Введите запрос: номер заказа, имя клиента, изделие или материал.') }}
                </p>
            @else
                @php
                    $found = array_sum(array_map(fn ($group) => count($group['items']), $groups));
                @endphp

                @if ($found === 0)
                    <p class="p-6 bg-surface-card border border-line rounded-xl text-sm text-ink-secondary">
                        {{ __('По запросу «:q» ничего не найдено.', ['q' => $q]) }}
                    </p>
                @else
                    @foreach ($groups as $group)
                        @continue(count($group['items']) === 0)
                        <section class="bg-surface-card border border-line rounded-xl">
                            <h3 class="px-4 pt-4 pb-2 text-xs font-semibold uppercase tracking-wide text-ink-secondary">
                                {{ $group['title'] }}
                            </h3>
                            <ul class="px-2 pb-2">
                                @foreach ($group['items'] as $item)
                                    <li>
                                        <a href="{{ $item['href'] }}"
                                           class="flex items-baseline justify-between gap-3 px-2 py-2 rounded-lg text-sm hover:bg-surface-hover transition ease-in-out duration-150">
                                            <span class="font-medium text-ink">{{ $item['primary'] }}</span>
                                            @if ($item['secondary'] !== '')
                                                <span class="truncate text-ink-secondary">{{ $item['secondary'] }}</span>
                                            @endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                @endif
            @endif
        </div>
    </div>
</x-app-layout>
