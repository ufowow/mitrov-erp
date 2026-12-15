<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ term('product', 'Изделия') }}
        </h2>
    </x-slot>

    @php
        // Деньги приходят из JSON копейками (спека §4) — делим на 100 для показа.
        $money = fn ($kopecks) => number_format(((int) $kopecks) / 100, 2, ',', ' ') . ' ₽';
        // $creating — панель создания: ?create=1 из контроллера или снова открыта
        // после ошибки валидации, чтобы были видны ошибки и старый ввод.
        $creating = $createMode || (old('name') !== null && $errors->any());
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

            @if ($canEdit && $creating)
                @include('products._editor', ['product' => null, 'fieldDefs' => $fieldDefs])
            @endif

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-semibold text-lg text-ink">
                        {{ term('product', 'Изделия') }} {{ __('мастерской') }}
                    </h3>

                    @if ($canEdit && ! $creating)
                        <a href="{{ route('products.index', ['create' => 1]) }}" class="{{ $linkButtonClass }}">
                            {{ __('Добавить') }} {{ mb_lcfirst($productTerm) }}
                        </a>
                    @endif
                </div>

                @if (empty($items))
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Изделий пока нет') }}</p>
                @else
                    <ul class="mt-4 divide-y divide-line"
                        x-data="{
                            deleting: false,
                            money(kopecks) {
                                return (kopecks / 100).toLocaleString('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₽';
                            },
                            updateRow(product) {
                                const el = this.$root.querySelector('[data-product-row=\'' + product.id + '\']');
                                if (! el) return;
                                el.querySelector('[data-product-name]').textContent = product.name;
                                el.querySelector('[data-product-price]').textContent = this.money(product.price);
                            },
                            removeRow(id) {
                                const el = this.$root.querySelector('[data-product-row=\'' + id + '\']');
                                if (el) el.remove();
                            },
                        }"
                        x-on:product-updated.window="updateRow($event.detail)"
                        x-on:product-destroyed.window="removeRow($event.detail.id)">
                        @foreach ($items as $item)
                            <li data-product-row="{{ $item['id'] }}"
                                tabindex="0" role="button"
                                @keydown.enter.self.prevent="$dispatch('open-product-card', { id: {{ $item['id'] }} })"
                                @click="$dispatch('open-product-card', { id: {{ $item['id'] }} })"
                                class="flex cursor-pointer flex-col gap-3 py-4 lg:flex-row lg:items-center lg:justify-between hover:bg-surface-hover/50 transition ease-in-out duration-150">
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
                                        <span data-product-name class="font-medium text-ink">{{ $item['name'] }}</span>
                                        <div class="mt-0.5 text-sm text-ink-secondary">
                                            <span data-product-price>{{ $money($item['price']) }}</span>
                                        </div>
                                    </div>
                                </div>

                                @if ($canEdit)
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button type="button"
                                                :disabled="deleting"
                                                @click="deleting = true; $dispatch('destroy-product', { id: {{ $item['id'] }} }); $nextTick(() => deleting = false); $event.stopPropagation()"
                                                class="{{ $linkButtonClass }}">
                                            {{ __('Удалить') }}
                                        </button>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Карточка изделия: открытие по клику на строку (данные уже на странице) --}}
            @include('products._card', ['products' => $items, 'fieldDefs' => $fieldDefs])
        </div>
    </div>
</x-app-layout>
