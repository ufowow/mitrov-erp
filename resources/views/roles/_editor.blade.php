@php
    // $role — редактируемая роль или null при создании; $editable — форма или просмотр.
    $isCreate = $role === null;
    $scopes = $role?->permissions() ?? [];
    $permissionsByModule = collect($definitions)->groupBy('module');
    $scopeLabel = fn (?string $scope) => match ($scope) {
        'all' => __('Все'),
        'own' => __('Только свои'),
        default => __('Нет'),
    };
    $badgeClass = 'bg-brand-tint text-brand-orange bg-brand-tint text-brand-orange';
    $mutedBadgeClass = 'bg-surface-hover text-ink-secondary bg-surface-hover dark:text-ink-secondary';
@endphp

<div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div>
            <h3 class="font-semibold text-lg text-ink">
                {{ $isCreate ? __('Новая роль') : $role->name }}
            </h3>

            @if (! $isCreate)
                <div class="mt-2 flex flex-wrap items-center gap-2">
                    @foreach ($roleBadges($role) as $badge)
                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $badge['class'] }}">{{ $badge['label'] }}</span>
                    @endforeach
                    <span class="text-xs text-ink-secondary">{{ __('Прав: :n', ['n' => $role->rolePermissions->count()]) }}</span>
                </div>
            @endif
        </div>

        @if (! $isCreate)
            <a href="{{ route('roles.index') }}"
               class="text-sm text-ink-secondary hover:text-ink underline">
                {{ __('Закрыть') }}
            </a>
        @endif
    </div>

    @if (! $editable)
        <p class="mt-4 text-sm text-ink-secondary">
            {{ $role->is_owner
                ? __('Роль владельца всегда имеет все права и не изменяется.')
                : __('Системный пресет доступен только для просмотра — создайте копию, чтобы менять права.') }}
        </p>
    @endif

    @if ($editable)
        <form method="POST" action="{{ $isCreate ? route('roles.store') : route('roles.update', $role) }}" class="mt-6">
            @csrf
            @unless ($isCreate)
                @method('PATCH')
            @endunless

            <div class="max-w-xl">
                <x-input-label for="role-name" :value="__('Название роли')" />
                <x-text-input id="role-name" name="name" class="block mt-1 w-full" :value="old('name', $role?->name)" required autofocus autocomplete="off" />
                <x-input-error :messages="$errors->get('name')" class="mt-2" />
            </div>

            <div class="mt-6 space-y-8">
                @foreach ($modules as $moduleKey => $moduleLabel)
                    <section>
                        <h4 class="text-sm font-semibold text-ink-secondary">{{ $moduleLabel }}</h4>

                        <ul class="mt-3 divide-y divide-line">
                            @foreach ($permissionsByModule->get($moduleKey, []) as $permission)
                                @php($scope = $scopes[$permission['code']] ?? null)
                                <li class="flex flex-col gap-2 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                                    <label class="flex flex-1 items-start gap-3">
                                        <input type="checkbox" name="granted[{{ $permission['code'] }}]" value="1"
                                               class="mt-0.5 rounded border-line-input text-brand-orange shadow-sm focus:ring-brand border-line bg-surface-card focus:ring-brand"
                                               @checked($scope !== null)>
                                        <span class="text-sm text-ink">{{ $permission['description'] }}</span>
                                    </label>

                                    @if ($permission['supports_own_scope'])
                                        <div class="flex items-center gap-4 sm:w-72">
                                            <span class="text-xs text-ink-secondary">{{ __('Область') }}</span>
                                            <label class="flex items-center gap-1.5 text-sm text-ink-secondary">
                                                <input type="radio" name="permissions[{{ $permission['code'] }}]" value="all"
                                                       class="border-line-input text-brand-orange shadow-sm focus:ring-brand border-line bg-surface-card focus:ring-brand"
                                                       @checked($scope !== 'own')>
                                                {{ __('Все') }}
                                            </label>
                                            <label class="flex items-center gap-1.5 text-sm text-ink-secondary">
                                                <input type="radio" name="permissions[{{ $permission['code'] }}]" value="own"
                                                       class="border-line-input text-brand-orange shadow-sm focus:ring-brand border-line bg-surface-card focus:ring-brand"
                                                       @checked($scope === 'own')>
                                                {{ __('Только свои') }}
                                            </label>
                                        </div>
                                    @endif
                                </li>
                                @foreach ($errors->get('permissions.'.$permission['code']) as $permissionError)
                                    <li class="-mt-1 text-sm text-status-danger">{{ $permissionError }}</li>
                                @endforeach
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>

            <div class="mt-6 flex flex-wrap items-center gap-3">
                <x-primary-button>{{ $isCreate ? __('Создать роль') : __('Сохранить') }}</x-primary-button>
                @if ($isCreate)
                    <x-secondary-button type="button" @click="creating = false">{{ __('Отмена') }}</x-secondary-button>
                @else
                    <a href="{{ route('roles.index') }}" class="text-sm text-ink-secondary hover:text-ink underline">
                        {{ __('Не сохранять') }}
                    </a>
                @endif
            </div>
        </form>
    @else
        <div class="mt-6 space-y-8">
            @foreach ($modules as $moduleKey => $moduleLabel)
                <section>
                    <h4 class="text-sm font-semibold text-ink-secondary">{{ $moduleLabel }}</h4>

                    <ul class="mt-3 divide-y divide-line">
                        @foreach ($permissionsByModule->get($moduleKey, []) as $permission)
                            @php($scope = $scopes[$permission['code']] ?? null)
                            <li class="flex items-center justify-between gap-4 py-2.5">
                                <span class="text-sm text-ink">{{ $permission['description'] }}</span>
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $scope !== null ? $badgeClass : $mutedBadgeClass }}">
                                    {{ $scopeLabel($scope) }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    @endif
</div>
