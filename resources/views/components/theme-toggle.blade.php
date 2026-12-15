@props(['variant' => 'sidebar'])

@php
    // Тема (спека §8): светлая по умолчанию, тёмная доступна переключателем.
    // Начальное состояние Alpine берёт из класса <html>, который head-скрипт
    // layouts/app.blade.php ставит до отрисовки; выбор сохраняется в localStorage.
    // Вариант sidebar живёт в графитовой панели: в свёрнутом виде (nav из
    // layouts/app.blade.php) показывается только иконка.
    // Вариант icon — компактная кнопка без текста (мобильная шапка).
    $classes = match ($variant) {
        'dropdown' => 'block w-full px-4 py-2 text-start text-sm leading-5 text-ink hover:bg-surface-hover focus:outline-none focus:bg-surface-hover transition duration-150 ease-in-out',
        'icon' => 'flex h-9 w-9 items-center justify-center rounded-lg text-ink-secondary hover:text-ink hover:bg-surface-hover transition ease-in-out duration-150',
        default => 'flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-nav-text hover:bg-white/5 hover:text-white transition ease-in-out duration-150',
    };
    $iconClass = $variant === 'sidebar' ? 'text-nav-muted' : '';
@endphp

<button type="button" data-theme-toggle class="{{ $classes }}"
        :class="nav ? 'justify-center' : ''" title="{{ __('Тема') }}"
        x-data="{
            dark: document.documentElement.classList.contains('dark'),
            toggle() {
                this.dark = ! this.dark;
                document.documentElement.classList.toggle('dark', this.dark);
                localStorage.setItem('theme', this.dark ? 'dark' : 'light');
            },
        }"
        @click="toggle()">
    {{-- В тёмной теме показываем солнце (переключиться на светлую), в светлой — луну.
         Иконки Font Awesome (fontawesome-free, solid) --}}
    <i x-show="dark" x-cloak class="fa-solid fa-sun shrink-0 text-xl {{ $iconClass }}" aria-hidden="true"></i>
    <i x-show="! dark" x-cloak class="fa-solid fa-moon shrink-0 text-xl {{ $iconClass }}" aria-hidden="true"></i>

    @if ($variant !== 'icon')
        <span x-text="dark ? '{{ __('Светлая тема') }}' : '{{ __('Тёмная тема') }}'" x-show="! nav"></span>
    @endif
</button>
