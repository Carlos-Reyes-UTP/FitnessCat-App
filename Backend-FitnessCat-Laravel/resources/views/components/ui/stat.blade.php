@props(['titulo', 'valor', 'detalle' => null, 'detalleTono' => 'gris', 'badge' => null, 'badgeTono' => null])
@php
    $tonoBadge = $badgeTono ?? $detalleTono;
    $claseBadge = match ($tonoBadge) {
        'verde' => 'border-success-text/20 bg-success-bg text-success-text',
        'ambar' => 'border-alert-text/20 bg-alert-bg text-alert-text',
        'rojo' => 'border-error-text/20 bg-error-bg text-error-text',
        'azul' => 'border-on-secondary-container/20 bg-secondary-container text-on-secondary-container',
        default => 'border-surface-high bg-surface-low text-subtext-color',
    };
    $claseDetalle = match ($detalleTono) {
        'verde' => 'text-success-text',
        'ambar' => 'text-alert-text',
        'rojo' => 'text-error-text',
        'azul' => 'text-on-secondary-container',
        default => 'text-subtext-color',
    };
@endphp
<div {{ $attributes->merge(['class' => 'card-enter flex flex-col items-start justify-between gap-2 rounded-card bg-surface-lowest px-5 py-5 dark:border dark:border-solid dark:border-surface-high']) }}>
    <div class="flex w-full items-center justify-between gap-2">
        <span class="text-caption font-caption text-subtext-color">{{ $titulo }}</span>
        @if ($badge)
            <span class="shrink-0 whitespace-nowrap rounded-pill border border-solid px-2.5 py-0.5 text-[11px] font-caption tabular-nums {{ $claseBadge }}">
                {{ $badge }}
            </span>
        @endif
    </div>
    <span class="text-kpi-value font-kpi-value tabular-nums whitespace-nowrap text-default-font">{{ $valor }}</span>
    @if ($detalle)
        <span class="text-caption font-caption leading-snug {{ $claseDetalle }}">{{ $detalle }}</span>
    @endif
</div>
