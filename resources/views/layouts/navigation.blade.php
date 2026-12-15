@php
    // Понятия отрасли (спека §4.4): пользовательское слово показывается как есть,
    // без склонений; запасной вариант — множественное число для пункта меню.
    $navItems = [
        ['key' => 'home', 'label' => 'Главная', 'href' => route('dashboard'), 'active' => request()->routeIs('dashboard')],
        ['key' => 'orders', 'label' => term('order', 'Заказы'), 'href' => route('orders.index'), 'active' => request()->routeIs('orders.index') || request()->routeIs('orders.show')],
        // Задания — только с правом просмотра: у Менеджера из пресета его нет,
        // пункт вёл на 403 (фидбек п. 6); задания остаются доступны с экрана заказов.
        ...(Auth::user()?->can('tasks.view') ? [['key' => 'tasks', 'label' => 'Задания', 'href' => route('tasks.index'), 'active' => request()->routeIs('tasks.index')]] : []),
        ['key' => 'clients', 'label' => 'Клиенты', 'href' => route('clients.index'), 'active' => request()->routeIs('clients.index')],
        ['key' => 'products', 'label' => term('product', 'Изделия'), 'href' => route('products.index'), 'active' => request()->routeIs('products.index')],
        ['key' => 'stock', 'label' => 'Склад', 'href' => route('stock.index'), 'active' => request()->routeIs('stock.index') || request()->routeIs('materials.index')],
        // Операции техкарты (дополнение №1 §1): пункт виден только с правом operations.view.
        ...(Auth::user()?->can('operations.view') ? [['key' => 'operations', 'label' => 'Операции', 'href' => route('operations.index'), 'active' => request()->routeIs('operations.index')]] : []),
        ['key' => 'reports', 'label' => 'Прибыль', 'href' => route('reports.index'), 'active' => request()->routeIs('reports.*')],
        ['key' => 'documents', 'label' => 'Документы', 'href' => route('documents.index'), 'active' => request()->routeIs('documents.*')],
        ['key' => 'team', 'label' => 'Сотрудники', 'href' => route('employees.index'), 'active' => request()->routeIs('employees.index')],
        ['key' => 'roles', 'label' => 'Роли', 'href' => route('roles.index'), 'active' => request()->routeIs('roles.index')],
        // Настройки мастерской (спека §8.7): пункт виден только с правом settings.manage.
        ...(Auth::user()?->can('settings.manage') ? [['key' => 'settings', 'label' => 'Настройки', 'href' => route('settings.edit'), 'active' => request()->routeIs('settings.*')]] : []),
    ];
    // Явный список ключей (не срез): «Клиенты» не вытесняет «Документы» из мобильного меню.
    $mobileItems = array_values(array_filter(
        $navItems,
        fn (array $item) => in_array($item['key'], ['orders', 'products', 'stock', 'reports', 'documents'], true),
    ));
@endphp

<!-- Mobile top bar: до 900 px (спека §8 «Навигация» — боковая панель от 900) -->
<div class="bs:hidden sticky top-0 z-30 bg-surface-card border-b border-line">
    <div class="flex items-center justify-between h-14 px-4">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-2">
            <x-application-logo class="h-7 w-8" />
            <span class="text-base font-bold tracking-tight text-ink">Митров</span>
        </a>

        <div class="flex items-center gap-1">
            {{-- Поиск (MITROV §5): до 900 px — отдельная страница результата --}}
            <a href="{{ route('search.index') }}"
               class="flex items-center justify-center h-9 w-9 rounded-lg text-ink-secondary hover:text-ink hover:bg-surface-hover transition ease-in-out duration-150"
               aria-label="Поиск">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                </svg>
            </a>

            <x-user-menu />
        </div>
    </div>
</div>

<!-- Desktop sidebar: включается от 900 px (bs, спека §8 «Навигация»); MITROV §3 — графитовая панель -->
<aside class="hidden bs:flex fixed inset-y-0 left-0 z-40 flex-col bg-nav-bg"
       :class="nav ? 'w-16' : 'w-64'">
    {{-- Логотип (MITROV §14): знак «М», в развёрнутом виде — с подписью --}}
    <div class="h-16 flex items-center px-4 border-b border-white/10" :class="nav ? 'justify-center' : ''">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
            <x-application-logo class="h-8 w-9 shrink-0" />
            <span class="text-lg font-bold tracking-tight text-white whitespace-nowrap" x-show="!nav">Митров</span>
        </a>
    </div>

    <div class="flex-1 px-2 py-4 space-y-1 overflow-y-auto overflow-x-hidden">
        @foreach ($navItems as $item)
            <a href="{{ $item['href'] }}" title="{{ $item['label'] }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition ease-in-out duration-150
                      {{ $item['active'] ? 'bg-nav-active text-white' : 'text-nav-text hover:bg-white/5 hover:text-white' }}"
               :class="nav ? 'justify-center' : ''">
                <x-nav-icon :name="$item['key']"
                            class="h-5 w-5 shrink-0 {{ $item['active'] ? 'text-brand-orange' : 'text-nav-muted' }}" />
                <span class="whitespace-nowrap" x-show="!nav">{{ $item['label'] }}</span>
            </a>
        @endforeach
    </div>

    <div class="px-2 py-4 space-y-1 border-t border-white/10">
        {{-- Свернуть панель: состояние в sessionStorage, паддинг контента связан через Alpine (MITROV §3) --}}
        <button type="button"
                @click="nav = ! nav; sessionStorage.setItem('mitrov.nav', nav ? '1' : '0')"
                title="{{ __('Свернуть панель') }}"
                class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-nav-text hover:bg-white/5 hover:text-white transition ease-in-out duration-150"
                :class="nav ? 'justify-center' : ''">
            <svg x-show="!nav" class="h-5 w-5 shrink-0 text-nav-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M18.75 19.5l-7.5-7.5 7.5-7.5m-6 15L5.25 12l7.5-7.5" />
            </svg>
            <svg x-show="nav" x-cloak class="h-5 w-5 shrink-0 text-nav-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 4.5l7.5 7.5-7.5 7.5m-6-15l7.5 7.5-7.5 7.5" />
            </svg>
            <span class="whitespace-nowrap" x-show="!nav">{{ __('Свернуть панель') }}</span>
        </button>

        {{-- Пользователь: в свёрнутом виде — только инициал --}}
        <a href="{{ route('profile.edit') }}" title="{{ Auth::user()->name }}"
           class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-nav-text hover:bg-white/5 hover:text-white transition ease-in-out duration-150"
           :class="nav ? 'justify-center' : ''">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-orange text-sm font-bold text-[#171717]">
                {{ mb_strtoupper(mb_substr(Auth::user()->name, 0, 1)) }}
            </span>
            <span class="min-w-0" x-show="!nav">
                <span class="block truncate font-medium text-white">{{ Auth::user()->name }}</span>
                <span class="block truncate text-xs text-nav-muted">{{ Auth::user()->email }}</span>
            </span>
        </a>
        {{-- Личный кабинет уведомлений (спека §15.4): в блоке пользователя, не в тенантных пунктах сайдбара --}}
        <a href="{{ route('notification-prefs.index') }}" title="{{ __('Уведомления') }}"
           class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition ease-in-out duration-150
                  {{ request()->routeIs('notification-prefs.*') ? 'bg-nav-active text-white' : 'text-nav-text hover:bg-white/5 hover:text-white' }}"
           :class="nav ? 'justify-center' : ''">
            <x-nav-icon name="notifications"
                        class="h-5 w-5 shrink-0 {{ request()->routeIs('notification-prefs.*') ? 'text-brand-orange' : 'text-nav-muted' }}" />
            <span class="whitespace-nowrap" x-show="!nav">{{ __('Уведомления') }}</span>
        </a>
        {{-- Тема (спека §8): переключатель светлой/тёмной в личных зонах навигации --}}
        <x-theme-toggle />
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <a href="{{ route('logout') }}"
               onclick="event.preventDefault(); this.closest('form').submit();"
               title="{{ __('Выйти') }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-nav-text hover:bg-white/5 hover:text-white transition ease-in-out duration-150"
               :class="nav ? 'justify-center' : ''">
                <svg class="h-5 w-5 shrink-0 text-nav-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" />
                </svg>
                <span class="whitespace-nowrap" x-show="!nav">{{ __('Выйти') }}</span>
            </a>
        </form>
    </div>
</aside>

<!-- Mobile bottom navigation: до 900 px -->
<nav class="bs:hidden fixed bottom-0 inset-x-0 z-30 bg-surface-card border-t border-line pb-[env(safe-area-inset-bottom)]">
    <div class="grid grid-cols-5">
        @foreach ($mobileItems as $item)
            <a href="{{ $item['href'] }}"
               class="flex flex-col items-center gap-0.5 py-2 text-[11px] font-medium transition ease-in-out duration-150
                      {{ $item['active'] ? 'text-brand-orange' : 'text-ink-secondary' }}">
                <x-nav-icon :name="$item['key']" class="h-6 w-6" />
                {{ $item['label'] }}
            </a>
        @endforeach
    </div>
</nav>
