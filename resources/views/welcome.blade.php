<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ config('app.name', 'Митров') }}</title>

        {{-- Тема (спека §8): та же инициализация, что на гостевых страницах --}}
        <x-theme-init />

        <!-- Fonts: Inter с кириллицей (MITROV §4) -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans bg-surface-app text-ink antialiased">
        <div class="min-h-screen flex flex-col items-center justify-center gap-8 px-4">
            {{-- Горизонтальный логотип — для входа и брендовых зон (MITROV §14) --}}
            <x-brand-horizontal />

            <p class="max-w-md text-center text-sm text-ink-secondary">
                {{ __('Учёт заказов, склада и прибыли мебельного производства — в одном окне.') }}
            </p>

            <div class="flex items-center gap-3">
                <a href="{{ route('login') }}"
                   class="inline-flex items-center justify-center px-4 py-2 bg-brand-orange rounded-lg text-sm font-semibold text-[#171717] hover:bg-brand-orange-hover active:bg-brand-orange-pressed transition ease-in-out duration-150">
                    {{ __('Войти') }}
                </a>
                @if (Route::has('register'))
                <a href="{{ route('register') }}"
                   class="inline-flex items-center justify-center px-4 py-2 bg-surface-card border border-line rounded-lg text-sm font-semibold text-ink hover:bg-surface-hover transition ease-in-out duration-150">
                    {{ __('Регистрация') }}
                </a>
                @endif
            </div>
        </div>
    </body>
</html>
