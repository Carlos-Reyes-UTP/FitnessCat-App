@props(['variant' => 'primary', 'type' => 'button', 'href' => null])
@php
    $base = 'inline-flex items-center justify-center gap-2 rounded-pill px-5 py-2.5 text-body-bold font-body-bold transition cursor-pointer focus:outline-none disabled:pointer-events-none disabled:opacity-50';
    $variantes = [
        'primary' => 'bg-brand-primary text-on-brand-primary hover:opacity-90',
        'tonal' => 'bg-secondary-container text-on-secondary-container hover:opacity-90',
        'outlined' => 'border border-solid border-surface-high bg-surface-lowest text-default-font hover:bg-surface-low',
        'secondary' => 'bg-surface-container text-default-font hover:bg-surface-high',
        'ghost' => 'bg-surface-low text-default-font hover:bg-surface-container',
        'danger' => 'bg-error-bg text-error-text hover:opacity-90',
    ];
    $clases = $base.' '.($variantes[$variant] ?? $variantes['primary']);
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $clases]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" @if($type === 'submit') data-submit-lock @endif {{ $attributes->merge(['class' => $clases]) }}>{{ $slot }}</button>
@endif
