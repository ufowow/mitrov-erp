<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-ink leading-tight">
            {{ __('Уведомления') }}
        </h2>
    </x-slot>

    @php
        // Личный кабинет (спека §15.4, §15.5): привязка Telegram и подписки
        // на события. Режимы: instant — сразу, digest — утренняя сводка 09:00.
        $modeLabels = [
            \App\Models\NotificationPref::MODE_INSTANT => 'Сразу',
            \App\Models\NotificationPref::MODE_DIGEST => 'В дайджесте',
            \App\Models\NotificationPref::MODE_OFF => 'Выкл',
        ];
        $linkButtonClass = 'inline-flex items-center px-4 py-2 bg-surface-card border border-line rounded-lg font-semibold text-sm text-ink shadow-sm hover:bg-surface-hover focus:outline-none focus:ring-2 focus:ring-brand-orange/40 transition ease-in-out duration-150';
        $selectClass = 'block w-full border-line-input bg-surface-card text-ink focus:border-brand focus:ring-brand rounded-md shadow-sm';
    @endphp

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            @if (session('success'))
                <div class="p-4 bg-status-success/10 text-status-success rounded-lg">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('error'))
                <div class="p-4 bg-status-danger/10 text-status-danger rounded-lg">
                    {{ session('error') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="p-4 bg-status-danger/10 text-status-danger rounded-lg">
                    {{ $errors->first() }}
                </div>
            @endif

            {{-- Блок «Telegram» (спека §15.5): одноразовая ссылка живёт 15 минут --}}
            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-semibold text-lg text-ink">Telegram</h3>

                    {{-- Журнал отправки (спека §15.7): свои записи; с правом users.manage — вся мастерская --}}
                    <div class="flex items-center gap-2">
                        @if ($canSeeAllJournal)
                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-brand-tint text-brand-orange bg-brand-tint text-brand-orange">
                                {{ __('все мастерские') }}
                            </span>
                        @endif
                        <a href="{{ route('notifications.index') }}" class="{{ $linkButtonClass }}">
                            {{ __('Журнал отправки') }}
                        </a>
                    </div>
                </div>

                @if ($chatId !== null)
                    <p class="mt-3 text-sm text-ink">
                        {{ __('Подключён') }}
                        <span class="text-ink-secondary">— chat id: ••• {{ substr($chatId, -4) }}</span>
                    </p>

                    <form method="POST" action="{{ route('telegram.unlink') }}"
                          onsubmit="return confirm('{{ __('Отвязать Telegram? Уведомления больше не будут приходить.') }}')"
                          class="mt-4">
                        @csrf
                        @method('DELETE')
                        <x-danger-button>{{ __('Отвязать') }}</x-danger-button>
                    </form>
                @elseif ($botConfigured)
                    <p class="mt-3 text-sm text-ink-secondary">
                        {{ __('Telegram не подключён — уведомления не приходят.') }}
                    </p>

                    <form method="POST" action="{{ route('telegram.link') }}" class="mt-4">
                        @csrf
                        <x-primary-button>{{ __('Подключить Telegram') }}</x-primary-button>
                    </form>
                @else
                    {{-- Бот не настроен: ссылки не будет, сообщаем об этом прямо --}}
                    <p class="mt-3 text-sm text-ink-secondary">
                        {{ __('Бот не настроен администратором') }}
                    </p>
                @endif

                {{-- Свежая ссылка приходит флешем после POST /telegram/link --}}
                @if (session('telegram_link_url'))
                    <div class="mt-4 p-4 bg-brand-tint border border-brand/40 rounded-lg">
                        <p class="text-sm text-ink">
                            {{ __('Откройте ссылку и нажмите Start в Telegram. Привязка действует 15 минут.') }}
                        </p>
                        <a href="{{ session('telegram_link_url') }}"
                           class="mt-2 inline-block font-medium text-brand-orange underline break-all">
                            {{ session('telegram_link_url') }}
                        </a>
                    </div>
                @endif
            </div>

            {{-- Блок «Подписки» (спека §15.4): режим по каждому событию каталога --}}
            <div class="p-4 sm:p-8 bg-surface-card shadow sm:rounded-lg">
                <h3 class="font-semibold text-lg text-ink">{{ __('Подписки') }}</h3>

                <form method="POST" action="{{ route('notification-prefs.update') }}" class="mt-4">
                    @csrf
                    @method('PATCH')

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-start">
                            <thead>
                                <tr class="text-start text-ink-secondary">
                                    <th class="py-2 pe-4 font-medium">{{ __('Событие') }}</th>
                                    <th class="py-2 pe-4 font-medium">{{ __('По умолчанию') }}</th>
                                    <th class="py-2 font-medium">{{ __('Ваш режим') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($events as $code => $event)
                                    @php
                                        // Текущий режим: переопределение пользователя или дефолт каталога.
                                        $current = $modes[$code] ?? $event['mode'];
                                    @endphp
                                    <tr>
                                        <td class="py-3 pe-4 text-ink">
                                            {{ \App\Support\NotificationEvents::label($code) }}
                                        </td>
                                        <td class="py-3 pe-4 text-ink-secondary">
                                            {{ $modeLabels[$event['mode']] ?? $event['mode'] }}
                                        </td>
                                        <td class="py-3 w-48">
                                            <select name="prefs[{{ $code }}]" class="{{ $selectClass }}">
                                                @foreach ($modeLabels as $mode => $label)
                                                    <option value="{{ $mode }}" @selected($current === $mode)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-4">
                        <x-primary-button>{{ __('Сохранить подписки') }}</x-primary-button>
                    </div>
                </form>

                <p class="mt-4 text-xs text-ink-secondary">
                    {{ __('Сразу — сообщение при событии. Дайджест — в утренней сводке 09:00. Выкл — не отправлять.') }}
                    <br>
                    {{ __('С 21:00 до 08:00 сообщения откладываются до утра.') }}
                </p>
            </div>
        </div>
    </div>
</x-app-layout>
