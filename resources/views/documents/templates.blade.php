<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold text-xl text-ink leading-tight">
                {{ __('Шаблоны документов') }}
            </h2>

            <a href="{{ route('documents.index') }}"
               class="text-sm text-ink-secondary hover:text-ink underline">
                {{ __('К документам') }}
            </a>
        </div>
    </x-slot>

    @php
        // $editing — шаблон, открытый через ?edit=ID (паттерн экрана «Склад»).
        // После ошибки валидации панель создания снова открыта, чтобы были видны ошибки и старый ввод.
        $creating = $canEdit && $editing === null && old('name') !== null && $errors->any();
        $linkButtonClass = 'inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150';
        $typeBadge = [
            'invoice' => 'bg-brand-tint text-brand-orange bg-brand-tint text-brand-orange',
            'act' => 'bg-status-success/10 text-status-success bg-status-success/10 text-status-success',
        ];
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6" x-data="{ creating: @js($creating) }">
            @if (session('success'))
                <div class="p-4 bg-status-success/10 text-status-success rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-semibold text-lg text-ink">{{ __('Шаблоны') }}</h3>

                    @if ($canEdit && $editing === null)
                        <x-primary-button type="button" x-show="! creating" @click="creating = true">
                            {{ __('Новый шаблон') }}
                        </x-primary-button>
                    @endif
                </div>

                @if (! $canEdit)
                    <p class="mt-2 text-sm text-ink-secondary">
                        {{ __('Правка шаблонов недоступна: нужна генерация документов.') }}
                    </p>
                @endif

                @if ($editing !== null)
                    <div class="mt-4">
                        @include('documents._template-form', ['template' => $editing])
                    </div>
                @elseif ($canEdit)
                    <div x-show="creating" x-cloak class="mt-4">
                        @include('documents._template-form', ['template' => null])
                    </div>
                @endif

                @if ($templates->isEmpty())
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Шаблонов пока нет') }}</p>
                @else
                    <ul class="mt-4 space-y-2">
                        @foreach ($templates as $template)
                            <li class="flex flex-col gap-3 rounded-lg border border-line bg-surface-card px-4 py-3 shadow-sm transition ease-in-out duration-150 hover:border-brand-orange hover:bg-surface-hover lg:flex-row lg:items-center lg:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium text-ink">{{ $template->name }}</span>

                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap {{ $typeBadge[$template->type] ?? 'bg-surface-hover text-ink bg-surface-hover text-ink' }}">
                                            {{ $types[$template->type] ?? $template->type }}
                                        </span>

                                        @if ($template->is_default)
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-surface-hover text-ink bg-surface-hover text-ink">
                                                {{ __('по умолчанию') }}
                                            </span>
                                        @endif
                                    </div>

                                    {{-- Фидбек п. 11: описание шаблона; без него — обрезок тела (дефолтные шаблоны) --}}
                                    <div class="mt-0.5 text-xs text-ink-secondary truncate">
                                        {{ $template->description !== null && $template->description !== ''
                                            ? $template->description
                                            : mb_strimwidth(strip_tags($template->body), 0, 90, '…') }}
                                    </div>
                                </div>

                                @if ($canEdit)
                                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                                        {{-- Просмотр — тело шаблона без подстановки, в новой вкладке --}}
                                        <a href="{{ route('documents.templates.preview', $template) }}" target="_blank"
                                           class="{{ $linkButtonClass }}">
                                            {{ __('Просмотр') }}
                                        </a>

                                        <a href="{{ $editing?->id === $template->id ? route('documents.templates.index') : route('documents.templates.index', ['edit' => $template->id]) }}"
                                           class="{{ $linkButtonClass }}">
                                            {{ $editing?->id === $template->id ? __('Закрыть') : __('Изменить') }}
                                        </a>

                                        <form method="POST" action="{{ route('documents.templates.destroy', $template) }}"
                                              onsubmit="return confirm('{{ __('Удалить шаблон «:name»?', ['name' => $template->name]) }}')">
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
