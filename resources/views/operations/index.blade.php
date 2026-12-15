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
        // $editing — операция, открытая через ?edit=ID. После ошибки валидации панель
        // создания снова открыта, чтобы были видны ошибки и старый ввод.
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
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-semibold text-lg text-ink">{{ __('Операции мастерской') }}</h3>

                    @if ($nomenclature && $editing === null)
                        <x-primary-button type="button" x-show="! creating" @click="creating = true">
                            {{ __('Добавить операцию') }}
                        </x-primary-button>
                    @endif
                </div>

                @if ($canEdit && ! $canSeeCost)
                    <p class="mt-2 text-sm text-ink-secondary">
                        {{ __('Добавление и изменение операций скрыто: цены операций вам не видны.') }}
                    </p>
                @endif

                @if ($editing !== null)
                    @include('operations._operation-form', ['operation' => $editing])
                @elseif ($nomenclature)
                    <div x-show="creating" x-cloak class="mt-4">
                        @include('operations._operation-form', ['operation' => null])
                    </div>
                @endif

                @if ($operations->isEmpty())
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Операций пока нет') }}</p>
                @else
                    <ul class="mt-4 divide-y divide-line">
                        @foreach ($operations as $operation)
                            <li class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between">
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
                                        <a href="{{ $editing?->id === $operation->id ? route('operations.index') : route('operations.index', ['edit' => $operation->id]) }}"
                                           class="{{ $linkButtonClass }}">
                                            {{ $editing?->id === $operation->id ? __('Закрыть') : __('Изменить') }}
                                        </a>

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
        </div>
    </div>
</x-app-layout>
