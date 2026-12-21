<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ __('Участки') }}
        </h2>
    </x-slot>

    @php
        // Участки цеха (этап 10, дизайн §6): маршрутизация этапов заказов по участкам.
        // Сокращения дней — из номера ISO (1 — Пн … 7 — Вс); сплошной отрезок — «Пн–Пт».
        $dayNames = [1 => 'Пн', 2 => 'Вт', 3 => 'Ср', 4 => 'Чт', 5 => 'Пт', 6 => 'Сб', 7 => 'Вс'];
        $daysLabel = function (array $days) use ($dayNames) {
            $sorted = array_values(array_filter(array_map('intval', $days), fn (int $day): bool => isset($dayNames[$day])));
            sort($sorted);

            if ($sorted === []) {
                return '—';
            }

            return $sorted === range($sorted[0], $sorted[count($sorted) - 1])
                ? $dayNames[$sorted[0]].'–'.$dayNames[$sorted[count($sorted) - 1]]
                : implode(', ', array_map(fn (int $day): string => $dayNames[$day], $sorted));
        };
        $shiftLabel = fn (App\Models\WorkCenter $center) => $center->workers_count.' чел × '
            .rtrim(rtrim(number_format((float) $center->hours_per_day, 2, '.', ''), '0'), '.').' ч';
        // После ошибки валидации панель создания снова открыта, чтобы были видны
        // ошибки и старый ввод; правка — в модалке (?edit=ID открывает её).
        $creating = $editing === null && old('name') !== null && $errors->any();
        $linkButtonClass = 'inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150';
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6" x-data="{ creating: @js($creating) }">
            @if (session('success'))
                <div class="p-4 bg-status-success/10 text-status-success rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="p-4 bg-status-danger/10 text-status-danger rounded-lg">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h3 class="font-semibold text-lg text-ink">{{ __('Участки мастерской') }}</h3>

                    <x-primary-button type="button" x-show="! creating" @click="creating = true">
                        {{ __('Добавить участок') }}
                    </x-primary-button>
                </div>

                <div x-show="creating" x-cloak class="mt-4">
                    @include('work-centers._form', ['center' => null])
                </div>

                @if ($centers->isEmpty())
                    <p class="mt-4 text-sm text-ink-secondary">{{ __('Участков пока нет') }}</p>
                @else
                    <ul class="mt-4 space-y-2">
                        @foreach ($centers as $center)
                            <li class="flex flex-col gap-3 rounded-lg border border-line bg-surface-card px-4 py-3 shadow-sm transition ease-in-out duration-150 hover:border-brand-orange hover:bg-surface-hover sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-block h-3 w-3 shrink-0 rounded-full" style="background-color: {{ $center->color }}"></span>

                                        <span class="font-medium text-ink">{{ $center->name }}</span>

                                        {{-- Бейдж участников: сколько сотрудников привязано к участку --}}
                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-brand-tint text-brand-orange">
                                            {{ trans_choice(':count участник|:count участника|:count участников', $center->memberships_count) }}
                                        </span>

                                        @unless ($center->is_active)
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-surface-hover text-ink-secondary">
                                                {{ __('Не активен') }}
                                            </span>
                                        @endunless
                                    </div>

                                    <div class="mt-1 text-xs text-ink-secondary">
                                        {{ $shiftLabel($center) }} · {{ $daysLabel($center->working_days ?? []) }}
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    {{-- Фидбек п. 18: правка в модалке, ?edit=ID — deep-link и возврат с ошибкой --}}
                                    <a href="{{ route('workcenters.index', ['edit' => $center->id]) }}" class="{{ $linkButtonClass }}">
                                        {{ __('Изменить') }}
                                    </a>

                                    <form method="POST" action="{{ route('workcenters.destroy', $center) }}"
                                          onsubmit="return confirm('{{ __('Удалить участок «:name»?', ['name' => $center->name]) }}')">
                                        @csrf
                                        @method('DELETE')
                                        <x-danger-button>{{ __('Удалить') }}</x-danger-button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            {{-- Формы правки — в модалках; ?edit=ID открывает нужную --}}
            @foreach ($centers as $center)
                <x-modal :name="'work-center-modal-'.$center->id" maxWidth="2xl" :show="$editing?->id === $center->id">
                    @include('work-centers._form', [
                        'center' => $center,
                        'modalName' => 'work-center-modal-'.$center->id,
                    ])
                </x-modal>
            @endforeach
        </div>
    </div>
</x-app-layout>
