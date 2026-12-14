<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ __('Создать мастерскую') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <form method="POST" action="{{ route('tenants.store') }}" class="max-w-xl">
                    @csrf

                    <div>
                        <x-input-label for="name" :value="__('Название мастерской')" />
                        <x-text-input id="name" name="name" class="block mt-1 w-full" :value="old('name')" required autofocus autocomplete="off" />
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>

                    <div class="mt-4">
                        <x-input-label for="industry_preset" :value="__('Отрасль')" />
                        <select id="industry_preset" name="industry_preset"
                                class="block mt-1 w-full border-line-input bg-surface-card text-ink focus:border-brand focus:ring-brand rounded-md shadow-sm">
                            <option value="">{{ __('Не выбрано') }}</option>
                            @foreach (\App\Models\Tenant::INDUSTRY_PRESETS as $key => $label)
                                <option value="{{ $key }}" @selected(old('industry_preset') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('industry_preset')" class="mt-2" />
                    </div>

                    <div class="flex items-center gap-4 mt-4">
                        <x-primary-button>{{ __('Создать') }}</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
