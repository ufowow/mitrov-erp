@props(['variant' => 'sidebar'])

@php
    // Тема (спека §8): светлая по умолчанию, тёмная доступна переключателем.
    // Начальное состояние Alpine берёт из класса <html>, который head-скрипт
    // layouts/app.blade.php ставит до отрисовки; выбор сохраняется в localStorage.
    $classes = $variant === 'dropdown'
        ? 'block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800 focus:outline-none focus:bg-gray-100 dark:focus:bg-gray-800 transition duration-150 ease-in-out'
        : 'flex w-full items-center gap-3 px-3 py-2 rounded-md text-sm font-medium text-gray-600 dark:text-gray-400 hover:bg-gray-50 dark:hover:bg-gray-700 hover:text-gray-800 dark:hover:text-gray-200 transition ease-in-out duration-150';
@endphp

<button type="button" data-theme-toggle class="{{ $classes }}"
        x-data="{
            dark: document.documentElement.classList.contains('dark'),
            toggle() {
                this.dark = ! this.dark;
                document.documentElement.classList.toggle('dark', this.dark);
                localStorage.setItem('theme', this.dark ? 'dark' : 'light');
            },
        }"
        @click="toggle()">
    {{-- В тёмной теме показываем солнце (переключиться на светлую), в светлой — луну --}}
    <svg x-show="dark" x-cloak class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.818.976L17.318 5.25m.736 6.846l2.25-.001M12 7.5A4.5 4.5 0 109 13.982m3-6.482a4.5 4.5 0 013 6.483V21a3 3 0 11-6 0v-1.518" />
    </svg>
    <svg x-show="! dark" x-cloak class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
        <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.718 9.718 0 012.25 12c0 5.385 4.365 9.75 9.75 9.75 2.415 0 4.624-.878 6.329-2.327z" />
    </svg>

    <span x-text="dark ? '{{ __('Светлая тема') }}' : '{{ __('Тёмная тема') }}'"></span>
</button>
