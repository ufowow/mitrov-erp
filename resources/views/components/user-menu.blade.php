{{--
    Меню пользователя (MITROV §5): общее для мобильной и верхней панелей —
    профиль, личный кабинет уведомлений, тема, выход.
--}}
@php
    // Роль в текущей мастерской (фидбек п. 14): показывается в верхней панели
    // рядом с именем; у участника без роли строка роли не выводится.
    $role = Auth::user()->currentRole()?->name;
@endphp

{{-- Ширина меню — по самому длинному пункту (фидбек п. 14) --}}
<x-dropdown align="right" width="w-max" content-classes="py-1 bg-surface-card">
    <x-slot name="trigger">
        <button class="flex items-center gap-2.5 px-2 py-1.5 rounded-lg text-sm font-medium text-ink hover:bg-surface-hover focus:outline-none transition ease-in-out duration-150">
            <span class="flex h-9 w-9 items-center justify-center rounded-full bg-brand-orange text-sm font-bold text-[#171717]">
                {{ mb_strtoupper(mb_substr(Auth::user()->name, 0, 1)) }}
            </span>
            {{-- Имя и роль — от 900 px (bs), в мобильной шапке только аватар --}}
            <span class="hidden bs:block min-w-0 text-start leading-tight">
                <span class="block truncate font-medium">{{ Auth::user()->name }}</span>
                @if ($role)
                    <span class="block truncate text-xs font-normal text-ink-secondary">{{ $role }}</span>
                @endif
            </span>
            <svg class="fill-current h-4 w-4 text-ink-secondary" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
            </svg>
        </button>
    </x-slot>
    <x-slot name="content">
        <x-dropdown-link :href="route('profile.edit')">
            Профиль
        </x-dropdown-link>
        {{-- Личный кабинет уведомлений (спека §15.4): личный раздел, не тенантный --}}
        <x-dropdown-link :href="route('notification-prefs.index')">
            Уведомления
        </x-dropdown-link>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-dropdown-link :href="route('logout')"
                    onclick="event.preventDefault(); this.closest('form').submit();">
                Выйти
            </x-dropdown-link>
        </form>
    </x-slot>
</x-dropdown>
