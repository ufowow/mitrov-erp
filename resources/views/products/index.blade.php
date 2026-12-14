<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ term('product', 'Изделия') }}
        </h2>
    </x-slot>

    @php
        // Деньги приходят из JSON копейками (спека §4) — делим на 100 для показа.
        $money = fn ($kopecks) => number_format(((int) $kopecks) / 100, 2, ',', ' ') . ' ₽';
        // $editing — представленное изделие через ?edit=ID; createMode задаётся ?create=1 (из контроллера).
        // После ошибки валидации карточка снова открыта, чтобы были видны ошибки и старый ввод.
        $creating = $createMode || ($editing === null && old('name') !== null && $errors->any());
        // Понятие отрасли (спека §4.4).
        $productTerm = term('product', 'Изделие');
        $linkButtonClass = 'inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150';
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))
                <div class="p-4 bg-status-success/10 text-status-success rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            @if ($editing !== null)
                @include('products._editor', ['product' => $editing, 'fieldDefs' => $fieldDefs])
            @elseif ($canEdit && $creating)
                @include('products._editor', ['product' => null, 'fieldDefs' => $fieldDefs])
            @endif

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-semibold text-lg text-ink">
                        {{ term('product', 'Изделия') }} {{ __('мастерской') }}
                    </h3>

                    @if ($canEdit && $editing === null && ! $creating)
                        <a href="{{ route('products.index', ['create' => 1]) }}" class="{{ $linkButtonClass }}">
                            {{ __('Добавить') }} {{ mb_lcfirst($productTerm) }}
                        </a>
                    @endif
                </div>

                @if (empty($items))
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Изделий пока нет') }}</p>
                @else
                    <ul class="mt-4 divide-y divide-line">
                        @foreach ($items as $item)
                            <li class="flex flex-col gap-3 py-4 lg:flex-row lg:items-center lg:justify-between">
                                <div class="flex min-w-0 items-center gap-3">
                                    @if ($item['photo_url'])
                                        <img src="{{ $item['photo_url'] }}" alt="{{ $item['name'] }}"
                                             class="h-12 w-12 shrink-0 rounded-md border border-line object-cover" />
                                    @else
                                        <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-md border border-dashed border-line-input bg-surface-hover bg-surface-card text-ink-secondary">
                                            <x-nav-icon name="products" class="h-5 w-5" />
                                        </div>
                                    @endif

                                    <div class="min-w-0">
                                        <span class="font-medium text-ink">{{ $item['name'] }}</span>
                                        <div class="mt-0.5 text-sm text-ink-secondary">{{ $money($item['price']) }}</div>
                                    </div>
                                </div>

                                @if ($canEdit)
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a href="{{ $editing !== null && $editing['id'] === $item['id'] ? route('products.index') : route('products.index', ['edit' => $item['id']]) }}"
                                           class="{{ $linkButtonClass }}">
                                            {{ $editing !== null && $editing['id'] === $item['id'] ? __('Закрыть') : __('Изменить') }}
                                        </a>

                                        <form method="POST" action="{{ route('products.destroy', $item['id']) }}"
                                              onsubmit="return confirm('{{ __('Удалить :what «:name»?', ['what' => mb_lcfirst($productTerm), 'name' => $item['name']]) }}')">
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
        </div>
    </div>
</x-app-layout>
