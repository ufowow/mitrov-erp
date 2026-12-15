{{-- Просмотр клиента в модальном окне (фидбек п. 8) по паттерну карточки изделия:
     данные уже на странице, клик по строке открывает модалку; редактирование
     остаётся на странице (?edit=ID). Esc и клик по фону закрывают. --}}
<div x-data="{
        clients: @js($clients->map(fn ($client) => [
            'id' => $client->id,
            'name' => $client->name,
            'phone' => $client->phone,
            'email' => $client->email,
            'note' => $client->note,
            'custom' => $client->custom_fields ?? [],
        ])->values()->all()),
        fieldDefs: @js($fieldDefs->map(fn ($def) => ['key' => $def->key, 'label' => $def->label])->values()->all()),
        current: null,
        isOpen: false,
        open(id) {
            this.current = this.clients.find((client) => client.id === id) ?? null;
            this.isOpen = this.current !== null;
        },
        close() { this.isOpen = false; },
        fieldLabel(key) {
            const def = this.fieldDefs.find((def) => def.key === key);
            return def ? def.label : key;
        },
        fmtValue(value) {
            if (value === null || value === undefined || value === '') return '—';
            if (value === true) return @js(__('Да'));
            if (value === false) return @js(__('Нет'));
            return Array.isArray(value) ? value.join(', ') : String(value);
        },
        customEntries() {
            return Object.entries(this.current?.custom ?? {})
                .filter(([, value]) => value !== null && value !== undefined && value !== '' && value !== []);
        },
     }"
     x-on:open-client-card.window="open($event.detail)"
     x-on:keydown.escape.window="close()">
    <div x-show="isOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:px-0">
        <div x-show="isOpen" class="fixed inset-0 bg-surface-app/75"
             x-on:click="close()"
             x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">
        </div>

        <div x-show="isOpen"
             class="relative mx-auto mb-6 w-full max-w-xl rounded-lg bg-surface-card shadow-xl"
             x-transition:enter="ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-4"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="ease-in duration-150" x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0 translate-y-4">

            {{-- Шапка: имя клиента и крестик --}}
            <div class="flex items-start justify-between gap-3 border-b border-line px-5 py-4">
                <h3 class="min-w-0 truncate font-semibold text-lg text-ink" x-text="current?.name ?? '…'"></h3>
                <button type="button" x-on:click="close()" class="shrink-0 text-ink-secondary hover:text-ink" title="{{ __('Закрыть') }}">
                    ✕
                </button>
            </div>

            {{-- Просмотр --}}
            <template x-if="current !== null">
                <div class="px-5 py-4 space-y-2 text-sm">
                    <div>
                        <span class="text-ink-secondary">{{ __('Телефон') }}:</span>
                        <span class="text-ink" x-text="current.phone || '{{ __('телефон не указан') }}'"></span>
                    </div>

                    <div x-show="current.email">
                        <span class="text-ink-secondary">{{ __('Email') }}:</span>
                        <span class="text-ink" x-text="current.email"></span>
                    </div>

                    {{-- Заметка (фидбек п. 8) — многострочная, только заполненная --}}
                    <div x-show="current.note" class="pt-2">
                        <span class="text-ink-secondary">{{ __('Заметка') }}:</span>
                        <p class="mt-0.5 whitespace-pre-line text-ink" x-text="current.note"></p>
                    </div>

                    {{-- Свои поля клиента (спека §4.4) — только заполненные --}}
                    <div x-show="customEntries().length > 0" class="pt-2">
                        <template x-for="[key, value] in customEntries()" :key="key">
                            <div class="py-1">
                                <span class="text-ink-secondary" x-text="fieldLabel(key) + ':'"></span>
                                <span class="text-ink" x-text="fmtValue(value)"></span>
                            </div>
                        </template>
                    </div>

                    {{-- Правка и удаление (фидбек п. 8: кнопки из списка убраны;
                         удаление — здесь, в модалке) --}}
                    <div class="flex flex-wrap items-center gap-2 pt-4">
                        <a :href="'/clients?edit=' + current.id"
                           class="inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150">
                            {{ __('Изменить') }}
                        </a>

                        @if ($canEdit)
                            <form method="POST"
                                  :action="'{{ route('clients.destroy', ':id') }}'.replace(':id', current.id)"
                                  x-on:submit.prevent="if (confirm(@js(__('Удалить клиента «:name»?')).replace(':name', current.name))) $el.submit()">
                                @csrf
                                @method('DELETE')
                                <x-danger-button>{{ __('Удалить') }}</x-danger-button>
                            </form>
                        @endif
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>
