{{--
    Глобальный поиск (MITROV §5): одна строка, результаты на отдельной
    странице (GET /search). Ctrl+K / ⌘K ставит фокус в поле.
--}}
<form action="{{ route('search.index') }}" method="GET" role="search" {{ $attributes }}
      x-data
      @keydown.window.prevent.ctrl.k="$refs.input.focus()"
      @keydown.window.prevent.meta.k="$refs.input.focus()">
    <div class="relative">
        <svg class="pointer-events-none absolute start-3 top-1/2 -translate-y-1/2 h-4 w-4 text-ink-secondary"
             fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
        </svg>
        <input type="search" name="q" value="{{ request('q') }}" x-ref="input"
               placeholder="{{ __('Поиск: заказы, клиенты, изделия… (Ctrl+K)') }}"
               class="w-full rounded-lg border-line-input bg-surface-app py-1.5 ps-9 pe-3 text-sm text-ink placeholder:text-ink-secondary focus:border-brand focus:ring-brand focus:ring-1" />
    </div>
</form>
