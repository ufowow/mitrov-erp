{{--
    Бейдж служебного статуса (MITROV §6): тонированная подложка + цветной
    текст. Оранжевый — только акцент бренда, в статусах не используется.
    kind: success | danger | warning | info | process | muted.
--}}
@props(['kind' => 'muted'])

@php
    $kinds = [
        'success' => 'bg-status-success/10 text-status-success',
        'danger' => 'bg-status-danger/10 text-status-danger',
        'warning' => 'bg-status-warning/10 text-status-warning',
        'info' => 'bg-status-info/10 text-status-info',
        'process' => 'bg-status-process/10 text-status-process',
        'muted' => 'bg-status-muted/10 text-status-muted',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium '.($kinds[$kind] ?? $kinds['muted'])]) }}>
    {{ $slot }}
</span>
