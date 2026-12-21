@php
    // $center — редактируемый участок или null при создании.
    // $modalName — имя x-modal, когда форма правки открыта в модалке (фидбек п. 18):
    // «Закрыть» закрывает модалку, id полей получают суффикс — форм на странице несколько.
    // Цвет вводится текстом в HEX (#22c55e) — спека не требует палитры-выбора.
    $isCreate = $center === null;
    $modalName ??= null;
    $suffix = $isCreate ? '-new' : '-'.$center->id;
    $days = old('working_days', $center?->working_days ?? [1, 2, 3, 4, 5]);
    $isActive = old('is_active', $center?->is_active ?? true);
    $memberIds = $isCreate ? [] : old('members', $center->memberships()->pluck('membership_id')->all());
    $dayNames = [1 => 'Пн', 2 => 'Вт', 3 => 'Ср', 4 => 'Чт', 5 => 'Пт', 6 => 'Сб', 7 => 'Вс'];
    $checkboxClass = 'rounded border-line-input bg-surface-card text-brand-orange focus:ring-brand';
@endphp

<div class="border border-line rounded-lg p-4">
    <div class="flex items-start justify-between gap-3">
        <h4 class="font-medium text-ink">
            {{ $isCreate ? __('Новый участок') : $center->name }}
        </h4>

        @if (! $isCreate)
            <button type="button" @click="$dispatch('close-modal', '{{ $modalName }}')"
                    class="text-sm text-ink-secondary hover:text-ink underline">
                {{ __('Закрыть') }}
            </button>
        @endif
    </div>

    <form method="POST" action="{{ $isCreate ? route('workcenters.store') : route('workcenters.update', $center) }}"
          class="mt-4">
        @csrf
        @unless ($isCreate)
            @method('PATCH')
        @endunless

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="work-center-name{{ $suffix }}" :value="__('Наименование')" />
                <x-text-input id="work-center-name{{ $suffix }}" name="name" class="block mt-1 w-full"
                              :value="old('name', $center?->name)" required autocomplete="off" placeholder="Лазер" />
                <x-input-error :messages="$errors->get('name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="work-center-color{{ $suffix }}" :value="__('Цвет')" />
                <x-text-input id="work-center-color{{ $suffix }}" name="color" class="block mt-1 w-full"
                              :value="old('color', $center?->color)" autocomplete="off" placeholder="#22c55e" />
                <x-input-error :messages="$errors->get('color')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="work-center-workers{{ $suffix }}" :value="__('Работников, чел')" />
                <x-text-input id="work-center-workers{{ $suffix }}" type="number" min="1" max="1000" step="1"
                              name="workers_count" :value="old('workers_count', $center?->workers_count ?? 1)"
                              class="block mt-1 w-full" required />
                <x-input-error :messages="$errors->get('workers_count')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="work-center-hours{{ $suffix }}" :value="__('Часов в смене')" />
                <x-text-input id="work-center-hours{{ $suffix }}" type="number" min="0.5" max="24" step="0.5"
                              name="hours_per_day" :value="old('hours_per_day', $center?->hours_per_day ?? 8)"
                              class="block mt-1 w-full" required />
                <x-input-error :messages="$errors->get('hours_per_day')" class="mt-2" />
            </div>

            <div class="sm:col-span-2">
                <x-input-label for="work-center-days{{ $suffix }}" :value="__('Рабочие дни')" />
                <div id="work-center-days{{ $suffix }}" class="mt-1 flex flex-wrap items-center gap-x-4 gap-y-2">
                    @foreach ($dayNames as $day => $label)
                        <label class="flex items-center gap-1.5 text-sm text-ink">
                            <input type="checkbox" name="working_days[]" value="{{ $day }}" @checked(in_array($day, (array) $days)) class="{{ $checkboxClass }}" />
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
                <x-input-error :messages="$errors->get('working_days')" class="mt-2" />
            </div>

            @unless ($isCreate)
                <div class="sm:col-span-2">
                    <label class="flex items-center gap-1.5 text-sm text-ink">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" @checked($isActive) class="{{ $checkboxClass }}" />
                        {{ __('Активен') }}
                    </label>
                    <x-input-error :messages="$errors->get('is_active')" class="mt-2" />
                </div>
            @endunless
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-3">
            <x-primary-button>{{ $isCreate ? __('Создать участок') : __('Сохранить') }}</x-primary-button>
            @if ($isCreate)
                <x-secondary-button type="button" @click="creating = false">{{ __('Отмена') }}</x-secondary-button>
            @endif
        </div>
    </form>

    @unless ($isCreate)
        {{-- Участники участка (этап 10, дизайн §6): отдельная форма, чекбоксы сотрудников --}}
        <form method="POST" action="{{ route('workcenters.members', $center) }}" class="mt-4 border-t border-line pt-4">
            @csrf
            <h4 class="font-medium text-ink">{{ __('Участники') }}</h4>

            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2">
                @forelse ($memberships as $membership)
                    <label class="flex items-center gap-1.5 text-sm text-ink">
                        <input type="checkbox" name="members[]" value="{{ $membership->id }}" @checked(in_array($membership->id, (array) $memberIds)) class="{{ $checkboxClass }}" />
                        {{ $membership->user?->name ?? $membership->user?->email }}
                    </label>
                @empty
                    <p class="text-sm text-ink-secondary">{{ __('В мастерской пока нет сотрудников') }}</p>
                @endforelse
            </div>
            <x-input-error :messages="$errors->get('members')" class="mt-2" />

            <div class="mt-3">
                <x-secondary-button>{{ __('Сохранить участников') }}</x-secondary-button>
            </div>
        </form>
    @endunless
</div>
