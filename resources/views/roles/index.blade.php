<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ __('Роли') }}
        </h2>
    </x-slot>

    @php
        $roleBadges = fn ($role) => array_filter([
            $role->is_owner ? ['label' => __('Владелец'), 'class' => 'bg-brand-tint text-brand-orange bg-brand-tint text-brand-orange'] : null,
            $role->is_system ? ['label' => __('Пресет'), 'class' => 'bg-surface-hover text-ink-secondary bg-surface-hover text-ink'] : null,
            $role->based_on_preset ? ['label' => __('Копия'), 'class' => 'bg-status-warning/10 text-status-warning bg-status-warning/10 text-status-warning'] : null,
        ]);
        // Системные пресеты и роль владельца открываются только для просмотра (спека §6.2);
        // без права roles.manage весь экран тоже только для чтения.
        $editable = $canManage && ($editing === null || (! $editing->is_system && ! $editing->is_owner));
        // После ошибки валидации панель создания снова открыта, чтобы были видны ошибки и старый ввод.
        $creating = $createMode || ($editing === null && old('name') !== null && $errors->any());
        $linkButtonClass = 'inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150';
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6" x-data="{ creating: @js($creating) }">
            @if (session('success'))
                <div class="p-4 bg-status-success/10 text-status-success rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            @if ($editing !== null)
                @include('roles._editor', ['role' => $editing, 'editable' => $editable])
            @elseif ($canManage)
                <div x-show="creating" x-cloak>
                    @include('roles._editor', ['role' => null, 'editable' => true])
                </div>
            @endif

            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex items-center justify-between gap-3">
                    <h3 class="font-semibold text-lg text-ink">{{ __('Роли мастерской') }}</h3>

                    @if ($canManage && $editing === null)
                        <x-primary-button type="button" x-show="! creating" @click="creating = true">
                            {{ __('Создать') }}
                        </x-primary-button>
                    @endif
                </div>

                <ul class="mt-4 space-y-2">
                    @foreach ($roles as $role)
                        <li class="rounded-lg border border-line bg-surface-card px-4 py-3 shadow-sm transition ease-in-out duration-150 hover:border-brand-orange hover:bg-surface-hover" x-data="{ copying: false }">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium text-ink">{{ $role->name }}</span>
                                        @foreach ($roleBadges($role) as $badge)
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $badge['class'] }}">{{ $badge['label'] }}</span>
                                        @endforeach
                                    </div>
                                    <div class="mt-1 text-xs text-ink-secondary">
                                        {{ __('Прав: :n', ['n' => $role->rolePermissions->count()]) }}
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($canManage)
                                        <x-secondary-button type="button" @click="copying = ! copying">
                                            {{ __('Копировать') }}
                                        </x-secondary-button>

                                        @unless ($role->is_system)
                                            <a href="{{ route('roles.index', ['edit' => $role->id]) }}" class="{{ $linkButtonClass }}">
                                                {{ __('Изменить') }}
                                            </a>
                                        @endunless

                                        @if (! $role->is_system && ! $role->is_owner)
                                            <form method="POST" action="{{ route('roles.destroy', $role) }}"
                                                  onsubmit="return confirm('{{ __('Удалить роль «:name»?', ['name' => $role->name]) }}')">
                                                @csrf
                                                @method('DELETE')
                                                <x-danger-button>{{ __('Удалить') }}</x-danger-button>
                                            </form>
                                        @endif
                                    @endif
                                </div>
                            </div>

                            @if ($canManage)
                                <div x-show="copying" x-cloak class="mt-4 border-t border-line pt-4">
                                    <form method="POST" action="{{ route('roles.copy', $role) }}" class="max-w-md">
                                        @csrf
                                        <x-input-label for="copy-name-{{ $role->id }}" :value="__('Название копии роли «:name»', ['name' => $role->name])" />
                                        <x-text-input id="copy-name-{{ $role->id }}" name="name" class="block mt-1 w-full"
                                                      :value="old('name', $role->name.' (копия)')" required autocomplete="off" />
                                        <x-input-error :messages="$errors->get('name')" class="mt-2" />

                                        <div class="mt-3 flex flex-wrap items-center gap-3">
                                            <x-primary-button>{{ __('Создать копию') }}</x-primary-button>
                                            <x-secondary-button type="button" @click="copying = false">{{ __('Отмена') }}</x-secondary-button>
                                        </div>
                                    </form>
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
