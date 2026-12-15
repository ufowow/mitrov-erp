{{-- Карточка изделия (Trello-style): затемнение, Esc и клик по фону закрывают.
     $products — данные карточек, когда они уже есть на странице (products.index);
     на orders/show включается без аргументов — данные приносит products.show. --}}

<div x-data="productCard({
        products: @js($products ?? []),
        fieldDefs: @js($fieldDefs ?? []),
        texts: {
            openError: @js(__('Не удалось открыть изделие. Обновите страницу и попробуйте ещё раз.')),
            editError: @js(__('Не удалось открыть форму редактирования.')),
            saveError: @js(__('Не удалось сохранить. Обновите страницу и попробуйте ещё раз.')),
            deleteError: @js(__('Не удалось удалить изделие.')),
            confirmDelete: @js(__('Удалить :what «:name»?', ['what' => mb_lcfirst(term('product', 'Изделие'))])),
        },
     })"
     x-on:open-product-card.window="openCard($event.detail)"
     x-on:destroy-product.window="destroy($event.detail.id)"
     x-on:close-product-editor.window="closeEditor()"
     x-on:keydown.escape.window="isOpen = false"
     x-on:keydown.tab.prevent="$event.shiftKey || nextFocusable().focus()"
     x-on:keydown.shift.tab.prevent="prevFocusable().focus()">
    <div x-show="isOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:px-0">
        <div x-show="isOpen" class="fixed inset-0 bg-surface-app/75"
             x-on:click="close()"
             x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">
        </div>

        <div x-show="isOpen"
             class="relative mx-auto mb-6 w-full rounded-lg bg-surface-card shadow-xl"
             x-bind:class="mode === 'edit' ? 'max-w-4xl' : 'max-w-2xl'"
             x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-4"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0 translate-y-4">

            {{-- Шапка: название и крестик --}}
            <div class="flex items-start justify-between gap-3 border-b border-line px-5 py-4">
                <h3 class="min-w-0 truncate font-semibold text-lg text-ink" x-text="product?.name ?? '…'"></h3>
                <button type="button" x-on:click="close()" class="shrink-0 text-ink-secondary hover:text-ink" title="{{ __('Закрыть') }}">
                    ✕
                </button>
            </div>

            <p x-show="loading" x-cloak class="px-5 py-3 text-sm text-ink-secondary">{{ __('Загружаем…') }}</p>

            {{-- Просмотр --}}
            <template x-if="product && mode === 'view'">
                <div class="px-5 py-4">
                    <div class="flex items-start gap-4">
                        <img x-show="product.photo_url" :src="product.photo_url" alt=""
                             class="h-24 w-24 shrink-0 rounded-md border border-line object-cover" />
                        <div x-show="! product.photo_url"
                             class="flex h-24 w-24 shrink-0 items-center justify-center rounded-md border border-dashed border-line-input text-ink-secondary">
                            <x-nav-icon name="products" class="h-6 w-6" />
                        </div>

                        <div class="min-w-0 space-y-1">
                            <div class="text-xl font-semibold text-ink" x-text="money(product.price)"></div>
                            <div class="text-sm text-ink-secondary" x-text="priceModeLabel()"></div>

                            {{-- Финансы — только если прислали (права спеки §6.3) --}}
                            <div class="text-sm text-ink-secondary" x-show="product.cost != null">
                                {{ __('Себестоимость') }}: <span class="text-ink" x-text="money(product.cost)"></span>
                            </div>
                            <div class="text-sm text-ink-secondary" x-show="product.profit != null">
                                {{ __('Прибыль') }}: <span class="text-ink" x-text="money(product.profit)"></span>
                                · {{ __('Маржа') }}: <span class="text-ink" x-text="product.margin != null ? (product.margin * 100).toFixed(1) + ' %' : '—'"></span>
                            </div>
                        </div>
                    </div>

                    <p x-show="product.description" class="mt-4 whitespace-pre-line text-sm text-ink" x-text="product.description"></p>

                    {{-- Свои поля (спека §4.4) --}}
                    <template x-if="fieldDefs.length > 0">
                        <dl class="mt-4 space-y-1 text-sm">
                            <template x-for="def in fieldDefs" :key="def.key">
                                <div class="flex items-baseline justify-between gap-3">
                                    <dt class="text-ink-secondary" x-text="def.label"></dt>
                                    <dd class="text-ink" x-text="customValue(def)"></dd>
                                </div>
                            </template>
                        </dl>
                    </template>

                    {{-- Состав --}}
                    <template x-if="product.materials && product.materials.length > 0">
                        <div class="mt-4">
                            <h4 class="text-sm font-semibold text-ink-secondary">{{ __('Материалы') }}</h4>
                            <ul class="mt-1 space-y-0.5 text-sm text-ink">
                                <template x-for="(row, index) in product.materials" :key="index">
                                    <li>
                                        <span x-text="row.name"></span>
                                        — <span x-text="qty(row.qty)"></span> <span class="text-ink-secondary" x-text="row.unit"></span>
                                        <span x-show="row.cost != null" class="text-ink-secondary" x-text="'· ' + money(row.cost)"></span>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </template>

                    <template x-if="product.operations && product.operations.length > 0">
                        <div class="mt-4">
                            <h4 class="text-sm font-semibold text-ink-secondary">{{ __('Операции') }}</h4>
                            <ul class="mt-1 space-y-0.5 text-sm text-ink">
                                <template x-for="(row, index) in product.operations" :key="index">
                                    <li>
                                        <span x-text="row.name"></span>
                                        — <span x-text="qty(row.qty)"></span> <span class="text-ink-secondary" x-text="row.unit"></span>
                                        <span x-show="row.cost != null" class="text-ink-secondary" x-text="'· ' + money(row.cost)"></span>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </template>

                    {{-- Действия: продажи (этап 14, право finance.reports пришло в can_see_sales),
                         редактирование — только с правом products.edit (пришло в can_edit) --}}
                    <div class="mt-6 flex flex-wrap items-center gap-3">
                        {{-- Адрес отчёта «Прибыль» с фильтром этого изделия; период — дефолтный экрана --}}
                        <a x-show="product.can_see_sales" :href="product.can_see_sales ? '{{ route('reports.index', ['product' => ':id']) }}'.replace(':id', product.id) : '#'"
                           class="inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150">
                            {{ __('Продажи') }}
                        </a>

                        <button type="button" x-on:click="openEditor()" x-show="product.can_edit" :disabled="busy"
                                class="inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150">
                            {{ __('Изменить') }}
                        </button>
                        <button type="button" x-on:click="destroy()" x-show="product.can_edit" :disabled="busy"
                                class="inline-flex items-center px-4 py-2 bg-transparent border border-status-danger/40 rounded-lg font-semibold text-sm text-status-danger hover:bg-status-danger/10 focus:outline-none focus:ring-2 focus:ring-status-danger/40 transition ease-in-out duration-150">
                            {{ __('Удалить') }}
                        </button>
                    </div>
                </div>
            </template>

            {{-- Редактирование: фрагмент с сервера + баннер ошибки сохранения --}}
            <template x-if="mode === 'edit'">
                <div class="px-5 py-4">
                    <p x-show="saveError" x-text="saveError" x-cloak class="mb-3 rounded-lg bg-status-danger/10 p-3 text-sm text-status-danger"></p>
                    <div x-html="editHtml" @submit.capture.prevent="save($event)"></div>
                </div>
            </template>
        </div>
    </div>

    {{-- Ошибки открытия/удаления: страница не перезагружается, сообщаем тостом --}}
    <div x-show="error" x-text="error" x-cloak
         class="fixed right-4 bottom-4 z-[60] rounded-lg bg-status-danger px-4 py-2 text-sm text-white shadow-lg"></div>
</div>
