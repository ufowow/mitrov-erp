@props(['messages'])

@if ($messages)
    {{-- Дикие ключи (items.*.product_id) приходят вложенными массивами — рендерим плоским списком --}}
    <ul {{ $attributes->merge(['class' => 'text-sm text-status-danger space-y-1']) }}>
        @foreach (\Illuminate\Support\Arr::flatten((array) $messages) as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
