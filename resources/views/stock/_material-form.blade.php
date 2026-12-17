@php
    // $material — редактируемый материал или null при создании.
    // Остаток после создания меняется только движениями склада (приход/корректировка), поэтому
    // в форме редактирования его нет.
    $isCreate = $material === null;
    // Цена хранится в копейках за РАСХОДНУЮ единицу (спека §4, этап 15).
    $priceRub = old('price') !== null ? ((int) old('price')) / 100 : (($material?->price ?? 0) / 100);
    // Базис ввода: закупочная, когда пара задана — закупают партиями
    // (фидбек 2026-12-18). В поле показываем цену в этом базисе; на сервер
    // уходит цена за расходную (hidden пересчитывает Alpine).
    $convertible = $material !== null && $material->canConvert();
    $basis = $convertible ? 'purchase' : 'base';
    $rubShown = $basis === 'purchase' ? $priceRub * (float) $material->factor_to_base : $priceRub;
    $qty = fn ($value) => rtrim(rtrim(number_format((float) $value, 3, ',', ' '), '0'), ',');
    // Закупочная единица опциональна: число имеет смысл только вместе с ней
    // (валидация на бэкенде — prohibited_if:purchase_unit,null).
@endphp

<div class="border border-line rounded-lg p-4">
    <div class="flex items-start justify-between gap-3">
        <h4 class="font-medium text-ink">
            {{ $isCreate ? __('Новый материал') : $material->name }}
        </h4>

        @if (! $isCreate)
            <a href="{{ route('stock.index') }}"
               class="text-sm text-ink-secondary hover:text-ink underline">
                {{ __('Закрыть') }}
            </a>
        @endif
    </div>

    <form method="POST" action="{{ $isCreate ? route('materials.store') : route('materials.update', $material) }}"
          class="mt-4" x-data="{
              basis: @js($basis),
              rub: @js(round($rubShown, 2)),
              unit: @js($material?->unit ?? ''),
              pUnit: @js(old('purchase_unit', $material?->purchase_unit) ?? ''),
              factor: @js((float) (old('factor_to_base', $material?->factor_to_base) ?? 0)),
              get convertible() { return String(this.pUnit).trim() !== '' && Number(this.factor) > 0 },
              setBasis(b) {
                  if (b === this.basis || ! this.convertible) { return }
                  this.rub = Math.round((b === 'purchase' ? this.rub * Number(this.factor) : this.rub / Number(this.factor)) * 100) / 100
                  this.basis = b
              },
              get baseRub() { return this.basis === 'purchase' && this.convertible ? this.rub / Number(this.factor) : this.rub },
              fmt(v) { return String(Math.round(v * 100) / 100).replace('.', ',') },
              get hint() {
                  if (! this.convertible) { return '' }
                  return this.basis === 'purchase'
                      ? '≈ ' + this.fmt(this.baseRub) + ' ₽ за ' + (this.unit || 'расходную единицу')
                      : '≈ ' + this.fmt(this.rub * Number(this.factor)) + ' ₽ за ' + this.pUnit
              },
          }">
        @csrf
        @unless ($isCreate)
            @method('PATCH')
        @endunless

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <x-input-label for="material-name" :value="__('Наименование')" />
                <x-text-input id="material-name" name="name" class="block mt-1 w-full"
                              :value="old('name', $material?->name)" required autofocus autocomplete="off" />
                <x-input-error :messages="$errors->get('name')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="material-unit" :value="__('Расходная единица')" />
                <x-text-input id="material-unit" name="unit" class="block mt-1 w-full"
                              :value="old('unit', $material?->unit)" required autocomplete="off" placeholder="шт, м, кг" />
                <x-input-error :messages="$errors->get('unit')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="material-purchase-unit" :value="__('Закупочная единица')" />
                <x-text-input id="material-purchase-unit" name="purchase_unit" class="block mt-1 w-full"
                              x-model="pUnit" autocomplete="off" placeholder="т, лист" />
                <x-input-error :messages="$errors->get('purchase_unit')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="material-factor" :value="__('Сколько расходных единиц в одной закупочной')" />
                <x-text-input id="material-factor" name="factor_to_base" type="number" min="0" step="0.000001"
                              class="block mt-1 w-full" x-model="factor" />
                <x-input-error :messages="$errors->get('factor_to_base')" class="mt-2" />
            </div>

            <div>
                {{-- Базис ввода выбирается: закупают партиями (фидбек 2026-12-18).
                     Переключатель виден только с закупочной парой; на сервер уходит
                     цена за расходную единицу — hidden пересчитывает Alpine. --}}
                <x-input-label for="material-price" :value="__('Цена закупки, ₽')" />
                <div x-show="convertible" x-cloak class="mt-1 flex flex-col gap-1 text-sm text-ink">
                    <label class="flex items-center gap-2">
                        <input type="radio" name="price_basis" value="purchase" :checked="basis === 'purchase'"
                               @change="setBasis('purchase')"
                               class="border-line-input text-brand-orange focus:ring-brand">
                        {{ __('за закупочную') }} <span x-text="pUnit"></span>
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="radio" name="price_basis" value="base" :checked="basis === 'base'"
                               @change="setBasis('base')"
                               class="border-line-input text-brand-orange focus:ring-brand">
                        {{ __('за расходную') }} <span x-text="unit"></span>
                    </label>
                </div>
                {{-- Цена без шага 0,5 — до копеек (фидбек: округление цены убрано) --}}
                <x-text-input id="material-price" type="number" min="0" step="0.01"
                              x-model.number="rub" class="block mt-1 w-full" />
                <p class="mt-1 text-xs text-ink-secondary" x-show="hint" x-text="hint"></p>
                {{-- в БД цена хранится копейками за расходную единицу --}}
                <input type="hidden" name="price" :value="Math.round((Number(baseRub) || 0) * 100)">
                <x-input-error :messages="$errors->get('price')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="material-min" :value="__('Минимальный остаток')" />
                <x-text-input id="material-min" name="min_stock_qty" type="number" min="0" step="0.001"
                              class="block mt-1 w-full" :value="old('min_stock_qty', $material === null ? '0' : $qty($material->min_stock_qty))" />
                <x-input-error :messages="$errors->get('min_stock_qty')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="material-lot" :value="__('Размер типового прихода')" />
                <x-text-input id="material-lot" name="lot_size" type="number" min="0" step="0.001"
                              class="block mt-1 w-full" :value="old('lot_size', $material?->lot_size === null ? '' : $qty($material->lot_size))" />
                <x-input-error :messages="$errors->get('lot_size')" class="mt-2" />
            </div>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-3">
            <x-primary-button>{{ $isCreate ? __('Создать материал') : __('Сохранить') }}</x-primary-button>
            @if ($isCreate)
                <x-secondary-button type="button" @click="creating = false">{{ __('Отмена') }}</x-secondary-button>
            @endif
        </div>
    </form>
</div>
