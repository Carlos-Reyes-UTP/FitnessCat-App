@props(['variant' => 'primary', 'type' => 'button', 'href' => null])
@php
    $base = 'fc-btn inline-flex items-center justify-center gap-2 rounded-pill px-5 py-2.5 text-body-bold font-body-bold transition-[background-color,color,border-color,opacity,transform] duration-[160ms] ease-[var(--fc-spring)] cursor-pointer active:scale-[0.98] motion-reduce:transition-none motion-reduce:active:scale-100 disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50';
    $variantes = [
        'primary' => 'bg-brand-primary text-on-brand-primary hover:opacity-90 hover:shadow-sm disabled:border disabled:border-solid disabled:border-outline-variant disabled:bg-surface-high disabled:text-subtext-color disabled:opacity-100',
        'tonal' => 'bg-secondary-container text-on-secondary-container hover:brightness-95 dark:hover:brightness-110',
        'outlined' => 'border border-solid border-surface-high bg-surface-lowest text-default-font hover:border-outline-variant hover:bg-surface-low',
        'secondary' => 'bg-surface-container text-default-font hover:bg-surface-high',
        'ghost' => 'bg-surface-low text-default-font hover:bg-surface-container',
        'danger' => 'bg-error-bg text-error-text hover:brightness-95 dark:hover:brightness-110',
        'danger-outline' => 'border border-solid border-error-text/30 bg-surface-lowest text-error-text hover:bg-error-bg',
    ];
    $clases = $base.' '.($variantes[$variant] ?? $variantes['primary']);
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $clases]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" @if($type === 'submit') data-submit-lock @endif {{ $attributes->merge(['class' => $clases]) }}>{{ $slot }}</button>
@endif
