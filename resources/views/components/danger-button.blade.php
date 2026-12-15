<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center px-4 py-2 bg-status-danger border border-transparent rounded-lg text-sm font-semibold text-white hover:bg-status-danger/90 active:bg-status-danger/80 focus:outline-none focus:ring-2 focus:ring-status-danger/40 disabled:opacity-50 transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
