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
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-semibold text-lg text-ink">{{ __('Клиенты мастерской') }}</h3>

                    @if ($canEdit && $editing === null)
                        <x-primary-button type="button" x-show="! creating" @click="creating = true">
                            {{ __('Добавить') }}
                        </x-primary-button>
                    @endif
                </div>

                @if ($clients->isEmpty())
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Клиентов пока нет') }}</p>
                @else
                    <ul class="mt-4 divide-y divide-line">
                        @foreach ($clients as $client)
                            {{-- Клик по строке открывает модалку просмотра (фидбек п. 8);
                                 кнопки «Изменить»/«Удалить» не должны её открывать --}}
                            <li tabindex="0" role="button"
                                @click="$dispatch('open-client-card', {{ $client->id }})"
                                @keydown.enter.self.prevent="$dispatch('open-client-card', {{ $client->id }})"
                                class="flex cursor-pointer flex-col gap-3 py-4 transition ease-in-out duration-150 hover:bg-surface-hover lg:flex-row lg:items-center lg:justify-between">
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

                                @if ($canEdit)
                                    <div class="flex flex-wrap items-center gap-2" @click.stop>
                                        <a href="{{ route('clients.index', ['edit' => $client->id]) }}"
                                           @keydown.enter.stop
                                           class="inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150">
                                            {{ __('Изменить') }}
                                        </a>

                                        <form method="POST" action="{{ route('clients.destroy', $client) }}"
                                              onsubmit="return confirm('{{ __('Удалить клиента «:name»?', ['name' => $client->name]) }}')">
                                            @csrf
                                            @method('DELETE')
                                            <x-danger-button>{{ __('Удалить') }}</x-danger-button>
                                        </form>
                                    </div>
                                @endif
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
