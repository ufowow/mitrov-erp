<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center px-4 py-2 bg-brand-orange border border-transparent rounded-lg text-sm font-semibold text-[#171717] hover:bg-brand-orange-hover active:bg-brand-orange-pressed focus:outline-none focus:ring-2 focus:ring-brand-orange/40 disabled:opacity-50 transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
