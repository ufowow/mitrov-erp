@props([
    // Активные определения сущности (спека §4.4).
    'defs',
    // Сохранённые значения custom_fields модели (при создании — пусто).
    'values' => [],
])

@php
    // Значение поля: старый ввод при ошибке валидации, иначе сохранённое.
    $fieldValue = fn ($def) => old('custom_fields.'.$def->key, $values[$def->key] ?? null);
@endphp

<div class="space-y-4">
    @foreach ($defs as $def)
        @php($id = 'custom-field-'.$def->key)
        <div>
            @if ($def->type === \App\Models\CustomFieldDef::TYPE_BOOL)
                <x-input-label :for="$id" :value="$def->label.($def->required ? ' *' : '')" />
                {{-- Скрытый ноль перед чекбоксом: без галочки уйдёт 0, с галочкой — 1 --}}
                <input type="hidden" name="custom_fields[{{ $def->key }}]" value="0">
                <label class="mt-1 flex items-center gap-2 text-sm text-ink">
                    <input id="{{ $id }}" type="checkbox" name="custom_fields[{{ $def->key }}]" value="1"
                           @checked((bool) $fieldValue($def))
                           class="rounded border-line-input bg-surface-card text-brand-orange focus:ring-brand" />
                    {{ \App\Models\CustomFieldDef::TYPE_LABELS[$def->type] }}
                </label>
            @else
                <x-input-label :for="$id" :value="$def->label.($def->required ? ' *' : '')" />
                @if ($def->type === \App\Models\CustomFieldDef::TYPE_SELECT)
                    <select id="{{ $id }}" name="custom_fields[{{ $def->key }}]" @required($def->required)
                            class="block mt-1 w-full border-line-input bg-surface-card text-ink focus:border-brand focus:ring-brand rounded-md shadow-sm">
                        <option value="">{{ __('Выберите') }}</option>
                        @foreach ($def->options ?? [] as $option)
                            <option value="{{ $option }}" @selected((string) $fieldValue($def) === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                @elseif ($def->type === \App\Models\CustomFieldDef::TYPE_NUMBER)
                    <x-text-input :id="$id" name="custom_fields[{{ $def->key }}]" type="number" step="any"
                                  @required($def->required) class="block mt-1 w-full" :value="$fieldValue($def)" />
                @elseif ($def->type === \App\Models\CustomFieldDef::TYPE_DATE)
                    <x-text-input :id="$id" name="custom_fields[{{ $def->key }}]" type="date"
                                  @required($def->required) class="block mt-1 w-full" :value="$fieldValue($def)" />
                @else
                    <x-text-input :id="$id" name="custom_fields[{{ $def->key }}]"
                                  @required($def->required) class="block mt-1 w-full" :value="$fieldValue($def)" />
                @endif
            @endif

            <div data-error-for="custom_fields.{{ $def->key }}" class="mt-2">
                <x-input-error :messages="$errors->get('custom_fields.'.$def->key)" />
            </div>
        </div>
    @endforeach
</div>
