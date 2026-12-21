{{-- Кнопки этапа (этап 10, дизайн §6): один набор для доски, «Моих заданий» и блока «Производство» карточки. --}}
<div class="flex flex-wrap items-center gap-2">
    @if ($stage['can_take'])
        {{-- Взять — свободный этап; Старт — назначенный мне. Оба = начало работы. --}}
        <form method="POST" action="{{ route($stage['assignee_id'] === null ? 'stages.take' : 'stages.start', $stage['id']) }}">
            @csrf
            <x-secondary-button type="submit">{{ $stage['assignee_id'] === null ? __('Взять') : __('Старт') }}</x-secondary-button>
        </form>
    @endif

    @if ($stage['can_complete'])
        <form method="POST" action="{{ route('stages.complete', $stage['id']) }}">
            @csrf
            <x-primary-button>{{ __('Завершить') }}</x-primary-button>
        </form>
    @endif

    @if ($stage['can_skip'])
        <form method="POST" action="{{ route('stages.skip', $stage['id']) }}">
            @csrf
            <x-secondary-button type="submit">{{ __('Пропустить') }}</x-secondary-button>
        </form>
    @endif

    @if ($stage['can_reopen'])
        <form method="POST" action="{{ route('stages.reopen', $stage['id']) }}">
            @csrf
            <x-secondary-button type="submit">{{ __('Вернуть') }}</x-secondary-button>
        </form>
    @endif

    @if ($stage['can_assign'])
        {{-- Назначение исполнителя: id участника мастерской, валидирует контроллер. --}}
        <form method="POST" action="{{ route('stages.assign', $stage['id']) }}" class="flex items-center gap-1">
            @csrf
            <select name="assignee_id" required
                    class="rounded-md border-line-input bg-surface-card text-sm text-ink shadow-sm focus:border-brand focus:ring-brand"
                    aria-label="{{ __('Назначить исполнителя') }}">
                <option value="">{{ __('Исполнитель') }}</option>
                @foreach ($memberships as $membership)
                    <option value="{{ $membership->id }}"
                            @selected((int) $stage['assignee_id'] === (int) $membership->user_id)>
                        {{ $membership->user?->name }}
                    </option>
                @endforeach
            </select>
            <x-secondary-button type="submit">{{ __('Назначить') }}</x-secondary-button>
        </form>
    @endif
</div>
