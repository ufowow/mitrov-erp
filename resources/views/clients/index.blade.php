<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ __('Клиенты') }}
        </h2>
    </x-slot>

    @php
        // $editing — клиент, открытый через ?edit=ID; без clients.edit весь экран только для чтения.
        // После ошибки валидации панель создания снова открыта, чтобы были видны ошибки и старый ввод.
        $creating = $editing === null && old('name') !== null && $errors->any();
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6" x-data="{ creating: @js($creating) }">
            @if (session('success'))
                <div class="p-4 bg-status-success/10 text-status-success rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            @if ($editing !== null)
                @include('clients._form', ['client' => $editing, 'fieldDefs' => $fieldDefs])
            @elseif ($canEdit)
                <div x-show="creating" x-cloak>
                    @include('clients._form', ['client' => null, 'fieldDefs' => $fieldDefs])
                </div>
            @endif

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h3 class="font-semibold text-lg text-ink">{{ __('Клиенты мастерской') }}</h3>

                    <div class="flex flex-wrap items-center gap-2">
                        {{-- Поиск по вхождению (фидбек п. 9); Enter отправляет GET-форму --}}
                        <form method="GET" action="{{ route('clients.index') }}" class="flex">
                            <x-text-input id="client-search" name="q" type="search" :value="$searchQuery"
                                          placeholder="{{ __('Поиск') }}" class="block w-full sm:w-48" autocomplete="off" />
                        </form>

                        @if ($canEdit && $editing === null)
                            <x-primary-button type="button" x-show="! creating" @click="creating = true">
                                {{ __('Добавить') }}
                            </x-primary-button>
                        @endif
                    </div>
                </div>

                @if ($clients->isEmpty())
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Клиентов пока нет') }}</p>
                @else
                    <ul class="mt-4 space-y-2">
                        @foreach ($clients as $client)
                            {{-- Клик по строке открывает модалку просмотра; «Изменить» — внутри
                                 модалки (?edit=ID), кнопок в строках больше нет (фидбек п. 8) --}}
                            <li tabindex="0" role="button"
                                @click="$dispatch('open-client-card', {{ $client->id }})"
                                @keydown.enter.self.prevent="$dispatch('open-client-card', {{ $client->id }})"
                                class="flex cursor-pointer flex-col gap-3 rounded-lg border border-line bg-surface-card px-4 py-3 shadow-sm transition ease-in-out duration-150 hover:border-brand-orange hover:bg-surface-hover lg:flex-row lg:items-center lg:justify-between">
                                <div class="min-w-0">
                                    <span class="font-medium text-ink">{{ $client->name }}</span>
                                    <div class="mt-1 text-xs text-ink-secondary">
                                        <span>{{ $client->phone ?: __('телефон не указан') }}</span>
                                        @if ($client->email)
                                            <span class="mx-1">·</span>
                                            <span>{{ $client->email }}</span>
                                        @endif
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Модалка просмотра клиента --}}
            @include('clients._card')
        </div>
    </div>
</x-app-layout>
