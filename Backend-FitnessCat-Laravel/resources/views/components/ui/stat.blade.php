@props(['titulo', 'valor', 'detalle' => null, 'detalleTono' => 'gris', 'badge' => null, 'badgeTono' => null])
@php
    $tonoBadge = $badgeTono ?? $detalleTono;
    $claseBadge = match ($tonoBadge) {
        'verde' => 'bg-success-bg text-success-text',
        'ambar' => 'bg-alert-bg text-alert-text',
        'rojo' => 'bg-error-bg text-error-text',
        'azul' => 'bg-secondary-container text-on-secondary-container',
        default => 'bg-surface-low text-subtext-color',
    };
    $claseDetalle = match ($detalleTono) {
        'verde' => 'text-success-text',
        'ambar' => 'text-alert-text',
        'rojo' => 'text-error-text',
        'azul' => 'text-on-secondary-container',
        default => 'text-subtext-color',
    };
@endphp
<div {{ $attributes->merge(['class' => 'card-enter flex flex-col items-start justify-between gap-2 rounded-card bg-surface-lowest px-5 py-5']) }}>
    <div class="flex w-full items-center justify-between gap-2">
        <span class="text-caption font-caption text-subtext-color">{{ $titulo }}</span>
        @if ($badge)
            <span class="shrink-0 whitespace-nowrap rounded-pill px-2.5 py-0.5 text-[11px] font-caption tabular-nums {{ $claseBadge }}">
                {{ $badge }}
            </span>
        @endif
    </div>
    <span class="text-kpi-value font-kpi-value tabular-nums whitespace-nowrap text-default-font">{{ $valor }}</span>
    @if ($detalle)
        <span class="text-caption font-caption leading-snug {{ $claseDetalle }}">{{ $detalle }}</span>
    @endif
</div>
