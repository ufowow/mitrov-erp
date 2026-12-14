@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'rounded-lg border-line-input bg-surface-card text-sm text-ink placeholder:text-ink-secondary shadow-sm focus:border-brand focus:ring-brand']) }}>
