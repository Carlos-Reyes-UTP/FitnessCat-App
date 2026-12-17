@props(['tono' => 'gris'])
@php
    $tonos = [
        'gris' => 'bg-surface-container text-subtext-color',
        'verde' => 'bg-success-bg text-success-text',
        'rojo' => 'bg-error-bg text-error-text',
        'ambar' => 'bg-alert-bg text-alert-text',
        'azul' => 'bg-secondary-container text-on-secondary-container',
    ];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-pill px-2.5 py-0.5 text-caption font-caption '.($tonos[$tono] ?? $tonos['gris'])]) }}>{{ $slot }}</span>
