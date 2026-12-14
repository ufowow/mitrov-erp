@props(['active'])

@php
$classes = ($active ?? false)
            ? 'block w-full ps-3 pe-4 py-2 border-l-4 border-brand text-start text-base font-medium text-brand-orange bg-brand-tint focus:outline-none focus:text-brand-orange focus:bg-brand-tint focus:border-brand transition duration-150 ease-in-out'
            : 'block w-full ps-3 pe-4 py-2 border-l-4 border-transparent text-start text-base font-medium text-ink-secondary hover:text-ink hover:bg-surface-hover hover:border-line-input focus:outline-none focus:text-ink focus:bg-surface-hover focus:border-line-input transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
