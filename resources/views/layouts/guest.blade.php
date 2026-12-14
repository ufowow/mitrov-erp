<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        {{-- Тема (спека §8): та же инициализация, что в layouts/app.blade.php --}}
        <x-theme-init />

        <!-- Fonts: Inter с кириллицей (MITROV §4) -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-ink dark:text-ink antialiased">
        <div class="min-h-screen flex flex-col items-center pt-10 sm:pt-16 px-4 bg-surface-app">
            <a href="/" class="flex flex-col items-center gap-3">
                <x-application-logo class="h-16 w-16" />
                {{-- Подпись бренда (MITROV §14): точный текст «Цифровые решения» --}}
                <span class="text-xs font-medium tracking-wide text-ink-secondary uppercase">Цифровые решения</span>
            </a>

            <div class="w-full sm:max-w-md mt-6 px-6 py-4 bg-surface-card border border-line rounded-xl">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
