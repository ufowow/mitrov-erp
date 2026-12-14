<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Цех.Учёт') }}</title>

        {{-- Тема (спека §8): тот же head-скрипт, что и на гостевых страницах --}}
        <x-theme-init />

        <!-- Fonts: Inter с кириллицей (MITROV §4) -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans bg-surface-app text-ink antialiased">
        <div class="min-h-screen">
            @include('layouts.navigation')

            <!-- Page Heading -->
            @isset($header)
                <header class="max-w-7xl mx-auto pt-6 pb-2 px-4 sm:px-6">
                    {{ $header }}
                </header>
            @endisset

            <!-- Page Content: от 900 px страница сдвинута под боковую панель (bs) -->
            <main class="bs:pl-64 pb-20 bs:pb-0">
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
