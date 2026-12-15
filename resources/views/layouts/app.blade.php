<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Митров') }}</title>

        {{-- Тема (спека §8): тот же head-скрипт, что и на гостевых страницах --}}
        <x-theme-init />

        <!-- Fonts: Inter с кириллицей (MITROV §4) -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans bg-surface-app text-ink antialiased">
        {{-- Состояние сайдбара (свернут/развернут) общее для панели и контента:
             navigation.blade.php связывает ширину панели, здесь — паддинг контента --}}
        <div class="min-h-screen" x-data="{ nav: sessionStorage.getItem('mitrov.nav') === '1' }">
            @include('layouts.navigation')

            <!-- Верхняя панель (MITROV §5): глобальный поиск и меню пользователя, от 900 px -->
            <div class="hidden bs:block sticky top-0 z-30 bg-surface-card border-b border-line"
                 :class="nav ? 'bs:ps-16' : 'bs:ps-64'">
                <div class="flex items-center gap-4 h-14 px-6">
                    <x-global-search class="w-full max-w-md" />
                    <div class="ms-auto flex items-center">
                        <x-user-menu />
                    </div>
                </div>
            </div>

            <!-- Page Content: от 900 px страница сдвинута под боковую панель (bs) -->
            <main class="pb-20 bs:pb-0" :class="nav ? 'bs:ps-16' : 'bs:ps-64'">
                {{-- Заголовок экрана (x-slot «header») — ниже панели поиска, выровнен с контентом:
                     раньше блок рендерился вне main и уходил под фиксированный сайдбар --}}
                @isset($header)
                    <header class="max-w-7xl mx-auto pt-6 pb-2 px-4 sm:px-6">
                        {{ $header }}
                    </header>
                @endisset

                {{ $slot }}
            </main>
        </div>
    </body>
</html>
