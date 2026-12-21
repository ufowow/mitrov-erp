@php
    // Понятия отрасли (спека §4.4): пользовательское слово показывается как есть,
    // без склонений; запасной вариант — множественное число для пункта меню.
    $navItems = [
        ['key' => 'home', 'label' => 'Главная', 'href' => route('dashboard'), 'active' => request()->routeIs('dashboard')],
        ['key' => 'orders', 'label' => term('order', 'Заказы'), 'href' => route('orders.index'), 'active' => request()->routeIs('orders.index') || request()->routeIs('orders.show')],
        // Задания — только с правом просмотра: у Менеджера из пресета его нет,
        // пункт вёл на 403 (фидбек п. 6); задания остаются доступны с экрана заказов.
        ...(Auth::user()?->can('tasks.view') ? [['key' => 'tasks', 'label' => 'Задания', 'href' => route('tasks.index'), 'active' => request()->routeIs('tasks.index')]] : []),
        // Производство (этап 10): доска этапов — только с правом stages.view.
        ...(Auth::user()?->can('stages.view') ? [['key' => 'stages', 'label' => 'Производство', 'href' => route('stages.index'), 'active' => request()->routeIs('stages.index')]] : []),
        // Цех (этап 10): загрузка участков — с правом capacity.view.
        ...(Auth::user()?->can('capacity.view') ? [['key' => 'workshop', 'label' => 'Цех', 'href' => route('workshop.index'), 'active' => request()->routeIs('workshop.index')]] : []),
        // «Мои задания» — own-исполнителям: назначенное им и свободные этапы их участков.
        ...(Auth::user()?->scopeFor('stages.view') === \App\Models\Permission::SCOPE_OWN ? [['key' => 'stages-my', 'label' => 'Мои задания', 'href' => route('stages.my'), 'active' => request()->routeIs('stages.my')]] : []),
        ['key' => 'clients', 'label' => 'Клиенты', 'href' => route('clients.index'), 'active' => request()->routeIs('clients.index')],
        ['key' => 'products', 'label' => term('product', 'Изделия'), 'href' => route('products.index'), 'active' => request()->routeIs('products.index')],
        ['key' => 'stock', 'label' => 'Склад', 'href' => route('stock.index'), 'active' => request()->routeIs('stock.index') || request()->routeIs('materials.index')],
        // Операции техкарты (дополнение №1 §1): пункт виден только с правом operations.view.
        ...(Auth::user()?->can('operations.view') ? [['key' => 'operations', 'label' => 'Операции', 'href' => route('operations.index'), 'active' => request()->routeIs('operations.index')]] : []),
        ['key' => 'reports', 'label' => 'Прибыль', 'href' => route('reports.index'), 'active' => request()->routeIs('reports.*')],
        ['key' => 'documents', 'label' => 'Документы', 'href' => route('documents.index'), 'active' => request()->routeIs('documents.*')],
        ['key' => 'team', 'label' => 'Сотрудники', 'href' => route('employees.index'), 'active' => request()->routeIs('employees.index')],
        ['key' => 'roles', 'label' => 'Роли', 'href' => route('roles.index'), 'active' => request()->routeIs('roles.index')],
        // Участки цеха (этап 10): пункт виден только с правом workcenters.manage.
        ...(Auth::user()?->can('workcenters.manage') ? [['key' => 'work-centers', 'label' => 'Участки', 'href' => route('workcenters.index'), 'active' => request()->routeIs('workcenters.*')]] : []),
        // Настройки мастерской (спека §8.7): пункт виден только с правом settings.manage.
        ...(Auth::user()?->can('settings.manage') ? [['key' => 'settings', 'label' => 'Настройки', 'href' => route('settings.edit'), 'active' => request()->routeIs('settings.*')]] : []),
    ];
    // Явный список ключей (не срез): «Клиенты» не вытесняет «Документы» из мобильного меню.
    $mobileItems = array_values(array_filter(
        $navItems,
        fn (array $item) => in_array($item['key'], ['orders', 'products', 'stock', 'reports', 'documents'], true),
    ));
    // «Ещё» (фидбек п. 14): остальные пункты — в шторке над нижней панелью, по тем же правам.
    $moreItems = array_values(array_filter(
        $navItems,
        fn (array $item) => ! in_array($item['key'], ['orders', 'products', 'stock', 'reports', 'documents'], true),
    ));
    $moreActive = (bool) array_filter($moreItems, fn (array $item) => $item['active']);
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

            {{-- Тема: сайдбар от 900 px скрыт, на мобильной переключатель здесь --}}
            <x-theme-toggle variant="icon" />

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

    <div class="px-2 py-4">
        {{-- Свернуть панель: состояние в sessionStorage, паддинг контента связан через Alpine (MITROV §3).
             Фидбек п. 14: уведомления/тема/выход — в меню пользователя, из сайдбара убраны. --}}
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

        {{-- Тема (спека §8): переключатель светлой/тёмной в сайдбаре (фидбек п. 14) --}}
        <x-theme-toggle />
    </div>
</aside>

<!-- Mobile bottom navigation: до 900 px -->
<nav x-data="{ more: false }" class="bs:hidden fixed bottom-0 inset-x-0 z-30 bg-surface-card border-t border-line pb-[env(safe-area-inset-bottom)]">
    {{-- Шторка «Ещё» (фидбек п. 14): пункты, не поместившиеся в нижнюю панель --}}
    <div x-show="more" x-cloak
         class="absolute bottom-full inset-x-2 mb-2 rounded-lg border border-line bg-surface-card p-2 shadow-xl">
        <div class="grid grid-cols-4 gap-1">
            @foreach ($moreItems as $item)
                <a href="{{ $item['href'] }}"
                   @click="more = false"
                   class="flex flex-col items-center gap-1 rounded-lg px-2 py-2 text-[11px] font-medium transition ease-in-out duration-150
                          {{ $item['active'] ? 'bg-brand-tint text-brand-orange' : 'text-ink-secondary hover:bg-surface-hover hover:text-ink' }}">
                    <x-nav-icon :name="$item['key']" class="h-5 w-5" />
                    {{ $item['label'] }}
                </a>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-6">
        @foreach ($mobileItems as $item)
            <a href="{{ $item['href'] }}"
               class="flex flex-col items-center gap-0.5 py-2 text-[11px] font-medium transition ease-in-out duration-150
                      {{ $item['active'] ? 'text-brand-orange' : 'text-ink-secondary' }}">
                <x-nav-icon :name="$item['key']" class="h-6 w-6" />
                {{ $item['label'] }}
            </a>
        @endforeach

        <button type="button" @click="more = ! more"
                class="flex flex-col items-center gap-0.5 py-2 text-[11px] font-medium transition ease-in-out duration-150
                       {{ $moreActive ? 'text-brand-orange' : 'text-ink-secondary' }}">
            <x-nav-icon name="more" class="h-6 w-6" />
            {{ __('Ещё') }}
        </button>
    </div>
</nav>
