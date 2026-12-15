<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ __('Операции') }}
        </h2>
    </x-slot>

    @php
        // Справочник операций техкарты (спека §4.2, дополнение №1 §1): аналог материалов без остатков.
        // Деньги хранятся в копейках (спека §4), цена вводится в рублях.
        $money = fn ($kopecks) => number_format(((int) $kopecks) / 100, 2, ',', ' ') . ' ₽';
        // Цена — финансовые данные (дополнение №1 §1.7): правится только теми, кто видит себестоимость.
        $nomenclature = $canEdit && $canSeeCost;
        // После ошибки валидации панель создания снова открыта, чтобы были видны
        // ошибки и старый ввод; правка — в модалке (?edit=ID открывает её).
        $creating = $editing === null && old('name') !== null && $errors->any();
        $linkButtonClass = 'inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150';
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6" x-data="{ creating: @js($creating) }">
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
                    <h3 class="font-semibold text-lg text-ink">{{ __('Операции мастерской') }}</h3>

                    <div class="flex flex-wrap items-center gap-2">
                        {{-- Поиск по вхождению (фидбек п. 9); Enter отправляет GET-форму --}}
                        <form method="GET" action="{{ route('operations.index') }}" class="flex">
                            <x-text-input id="operation-search" name="q" type="search" :value="$searchQuery"
                                          placeholder="{{ __('Поиск') }}" class="block w-full sm:w-48" autocomplete="off" />
                        </form>

                        @if ($nomenclature)
                            <x-primary-button type="button" x-show="! creating" @click="creating = true">
                                {{ __('Добавить операцию') }}
                            </x-primary-button>
                        @endif
                    </div>
                </div>

                @if ($canEdit && ! $canSeeCost)
                    <p class="mt-2 text-sm text-ink-secondary">
                        {{ __('Добавление и изменение операций скрыто: цены операций вам не видны.') }}
                    </p>
                @endif

                @if ($nomenclature)
                    <div x-show="creating" x-cloak class="mt-4">
                        @include('operations._operation-form', ['operation' => null])
                    </div>
                @endif

                @if ($operations->isEmpty())
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Операций пока нет') }}</p>
                @else
                    <ul class="mt-4 space-y-2">
                        @foreach ($operations as $operation)
                            <li class="flex flex-col gap-3 rounded-lg border border-line bg-surface-card px-4 py-3 shadow-sm transition ease-in-out duration-150 hover:border-brand-orange hover:bg-surface-hover sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium text-ink">{{ $operation->name }}</span>

                                        @if ($operation->is_system)
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-brand-tint text-brand-orange bg-brand-tint text-brand-orange">
                                                {{ __('системная') }}
                                            </span>
                                        @elseif ($operation->kind === 'external')
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-status-warning/10 text-status-warning bg-status-warning/10 text-status-warning">
                                                {{ __('подрядчик') }}
                                            </span>
                                        @endif
                                    </div>

                                    <div class="mt-1 text-xs text-ink-secondary">
                                        {{ __('за') }} {{ $operation->unit }}
                                        @if ($operation->note)
                                            · {{ $operation->note }}
                                        @endif
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($canSeeCost)
                                        <span class="text-sm text-ink">{{ $money($operation->price) }}</span>
                                    @endif

                                    @if ($nomenclature)
                                        {{-- Фидбек п. 18: правка в модалке вместо панели ?edit=ID над списком --}}
                                        <button type="button" @click="$dispatch('open-modal', 'operation-modal-{{ $operation->id }}')"
                                                class="{{ $linkButtonClass }}">
                                            {{ __('Изменить') }}
                                        </button>

                                        @unless ($operation->is_system)
                                            <form method="POST" action="{{ route('operations.destroy', $operation) }}"
                                                  onsubmit="return confirm('{{ __('Удалить операцию «:name»?', ['name' => $operation->name]) }}')">
                                                @csrf
                                                @method('DELETE')
                                                <x-danger-button>{{ __('Удалить') }}</x-danger-button>
                                            </form>
                                        @endunless
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Фидбек п. 18: формы правки — в модалках; ?edit=ID (deep-link и ошибки валидации) открывает нужную --}}
            @if ($nomenclature)
                @foreach ($operations as $operation)
                    <x-modal :name="'operation-modal-'.$operation->id" maxWidth="2xl" :show="$editing?->id === $operation->id">
                        @include('operations._operation-form', [
                            'operation' => $operation,
                            'modalName' => 'operation-modal-'.$operation->id,
                        ])
                    </x-modal>
                @endforeach
            @endif
        </div>
    </div>
</x-app-layout>
