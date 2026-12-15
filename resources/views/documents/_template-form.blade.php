@php
    // $template — правимый шаблон или null при создании (паттерн формы материала «Склада»).
    // $types — словарь «ключ типа → название» из контроллера.
    $isCreate = $template === null;
    $selectClass = 'block mt-1 w-full border-line-input bg-surface-card text-ink focus:border-brand focus:ring-brand rounded-md shadow-sm';
@endphp

<div class="border border-line rounded-lg p-4">
    <div class="flex items-start justify-between gap-3">
        <h4 class="font-medium text-ink">
            {{ $isCreate ? __('Новый шаблон') : $template->name }}
        </h4>

        @if (! $isCreate)
            <a href="{{ route('documents.templates.index') }}"
               class="text-sm text-ink-secondary hover:text-ink underline">
                {{ __('Закрыть') }}
            </a>
        @endif
    </div>

    <form method="POST" action="{{ $isCreate ? route('documents.templates.store') : route('documents.templates.update', $template) }}"
          class="mt-4">
        @csrf
        @unless ($isCreate)
            @method('PATCH')
        @endunless

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="template-name" :value="__('Название')" />
                <x-text-input id="template-name" name="name" class="block mt-1 w-full" required autofocus autocomplete="off"
                              :value="old('name', $template?->name)" />
                <x-input-error :messages="$errors->get('name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="template-type" :value="__('Тип')" />
                <select id="template-type" name="type" class="{{ $selectClass }}">
                    @foreach ($types as $key => $label)
                        <option value="{{ $key }}" @selected((string) old('type', $template?->type) === $key)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('type')" class="mt-2" />
            </div>
        </div>

        <div class="mt-4">
            <x-input-label for="template-description" :value="__('Описание')" />
            <x-text-input id="template-description" name="description" class="block mt-1 w-full" autocomplete="off"
                          placeholder="{{ __('Для чего шаблон — показывается в списке') }}"
                          :value="old('description', $template?->description)" />
            <x-input-error :messages="$errors->get('description')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="template-body" :value="__('HTML шаблона')" />
            <textarea id="template-body" name="body" rows="12" required
                      class="block mt-1 w-full font-mono text-xs border-line-input bg-surface-card text-ink focus:border-brand focus:ring-brand rounded-md shadow-sm">{{ old('body', $template?->body) }}</textarea>
            <p class="mt-1 text-xs text-ink-secondary">
                {{ __('Плейсхолдеры подставляются при генерации: order.number, client.name, order.total, items.rows — образец в шаблонах по умолчанию.') }}
            </p>
            <x-input-error :messages="$errors->get('body')" class="mt-2" />
        </div>

        <label class="mt-4 flex items-start gap-2 text-sm text-ink-secondary">
            <input type="checkbox" name="is_default" value="1"
                   @checked((bool) old('is_default', $template?->is_default))
                   class="mt-0.5 rounded border-line-input text-brand-orange bg-surface-card focus:ring-brand" />
            <span>
                {{ __('Шаблон по умолчанию') }}
                <span class="block text-xs text-ink-secondary">
                    {{ __('используется триггером «Отгружен» для акта') }}
                </span>
            </span>
        </label>

        <div class="mt-4 flex flex-wrap items-center gap-3">
            <x-primary-button>{{ $isCreate ? __('Создать шаблон') : __('Сохранить') }}</x-primary-button>

            @if ($isCreate)
                <x-secondary-button type="button" @click="creating = false">{{ __('Отмена') }}</x-secondary-button>
            @endif
        </div>
    </form>
</div>
