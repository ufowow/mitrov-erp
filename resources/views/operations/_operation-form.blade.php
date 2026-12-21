@php
    // $operation — редактируемая операция или null при создании.
    // $modalName — имя x-modal, когда форма правки открыта в модалке (фидбек п. 18):
    // «Закрыть» закрывает модалку, id полей получают суффикс — форм на странице несколько.
    // Цена вводится в рублях и уходит в форму копейками (деньги хранятся в копейках, спека §4).
    $isCreate = $operation === null;
    $modalName ??= null;
    $suffix = $isCreate ? '-new' : '-'.$operation->id;
    $priceRub = old('price') !== null ? ((int) old('price')) / 100 : (($operation?->price ?? 0) / 100);
    $kind = old('kind', $operation?->kind ?? 'internal');
    // Участок операции (этап 10): пустое значение — «Без участка», этап не создаётся.
    // Операция с деактивированным участком сохраняет его в селекте (с пометкой),
    // иначе повторное сохранение формы молча отвязало бы участок.
    $workCenterId = old('work_center_id', $operation?->work_center_id);
    $centerOptions = $workCenters;
    $currentCenter = $operation?->workCenter;
    if ($currentCenter !== null && ! $centerOptions->contains('id', $currentCenter->id)) {
        $centerOptions = $centerOptions->concat([$currentCenter]);
    }
@endphp

<div class="border border-line rounded-lg p-4">
    <div class="flex items-start justify-between gap-3">
        <h4 class="font-medium text-ink">
            {{ $isCreate ? __('Новая операция') : $operation->name }}
        </h4>

        @if (! $isCreate)
            <button type="button" @click="$dispatch('close-modal', '{{ $modalName }}')"
                    class="text-sm text-ink-secondary hover:text-ink underline">
                {{ __('Закрыть') }}
            </button>
        @endif
    </div>

    <form method="POST" action="{{ $isCreate ? route('operations.store') : route('operations.update', $operation) }}"
          class="mt-4" x-data="{ rub: @js($priceRub) }">
        @csrf
        @unless ($isCreate)
            @method('PATCH')
        @endunless

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <x-input-label for="operation-name{{ $suffix }}" :value="__('Наименование')" />
                <x-text-input id="operation-name{{ $suffix }}" name="name" class="block mt-1 w-full"
                              :value="old('name', $operation?->name)" required autocomplete="off" />
                <x-input-error :messages="$errors->get('name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="operation-unit{{ $suffix }}" :value="__('Единица')" />
                <x-text-input id="operation-unit{{ $suffix }}" name="unit" class="block mt-1 w-full"
                              :value="old('unit', $operation?->unit)" required autocomplete="off" placeholder="ч, изделие, м², см реза" />
                <x-input-error :messages="$errors->get('unit')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="operation-price{{ $suffix }}" :value="__('Цена за единицу, ₽')" />
                <x-text-input id="operation-price{{ $suffix }}" type="number" min="0" step="0.01"
                              x-model.number="rub" class="block mt-1 w-full" />
                {{-- в БД цена хранится копейками --}}
                <input type="hidden" name="price" :value="Math.round((Number(rub) || 0) * 100)">
                <x-input-error :messages="$errors->get('price')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="operation-kind{{ $suffix }}" :value="__('Тип')" />
                <select id="operation-kind{{ $suffix }}" name="kind"
                        class="block mt-1 w-full border-line-input bg-surface-card text-ink focus:border-brand focus:ring-brand rounded-md shadow-sm">
                    <option value="internal" @selected($kind === 'internal')>{{ __('Свои работы') }}</option>
                    <option value="external" @selected($kind === 'external')>{{ __('Подрядчик') }}</option>
                </select>
                <x-input-error :messages="$errors->get('kind')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="operation-work-center{{ $suffix }}" :value="__('Участок')" />
                <select id="operation-work-center{{ $suffix }}" name="work_center_id"
                        class="block mt-1 w-full border-line-input bg-surface-card text-ink focus:border-brand focus:ring-brand rounded-md shadow-sm">
                    <option value="" @selected(blank($workCenterId))>{{ __('Без участка') }}</option>
                    @foreach ($centerOptions as $workCenter)
                        <option value="{{ $workCenter->id }}" @selected((string) $workCenterId === (string) $workCenter->id)>{{ $workCenter->name.($workCenter->is_active ? '' : ' ('.__('неактивен').')') }}</option>
                    @endforeach
                </select>
                {{-- Этап 10: операции с участком маршрутизируют заказ по цеху --}}
                <p class="mt-1 text-xs text-ink-secondary">{{ __('Операция с участком создаёт этап заказа.') }}</p>
                <x-input-error :messages="$errors->get('work_center_id')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="operation-minutes{{ $suffix }}" :value="__('Норма, мин/ед.')" />
                <x-text-input id="operation-minutes{{ $suffix }}" name="minutes_per_unit" type="number" min="0.001" step="0.001"
                              :value="old('minutes_per_unit', $operation?->minutes_per_unit)" class="block mt-1 w-full" autocomplete="off" />
                <x-input-error :messages="$errors->get('minutes_per_unit')" class="mt-2" />
            </div>

            <div class="sm:col-span-2">
                <x-input-label for="operation-note{{ $suffix }}" :value="__('Заметка (необязательно)')" />
                <x-text-input id="operation-note{{ $suffix }}" name="note" class="block mt-1 w-full"
                              :value="old('note', $operation?->note)" autocomplete="off" placeholder="кто подрядчик, условия" />
                <x-input-error :messages="$errors->get('note')" class="mt-2" />
            </div>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-3">
            <x-primary-button>{{ $isCreate ? __('Создать операцию') : __('Сохранить') }}</x-primary-button>
            @if ($isCreate)
                <x-secondary-button type="button" @click="creating = false">{{ __('Отмена') }}</x-secondary-button>
            @endif
        </div>
    </form>
</div>
