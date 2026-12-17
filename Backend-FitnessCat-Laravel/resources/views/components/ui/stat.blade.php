@props(['titulo', 'valor', 'detalle' => null, 'detalleTono' => 'gris'])
<div {{ $attributes->merge(['class' => 'card-enter flex flex-col items-start justify-between rounded-card bg-surface-lowest px-6 py-6 gap-3']) }}>
    <span class="text-caption font-caption text-subtext-color">{{ $titulo }}</span>
    <span class="text-kpi-value font-kpi-value tabular-nums text-default-font">{{ $valor }}</span>
    @if ($detalle)
        @if ($detalleTono === 'texto')
            <span class="text-caption font-caption text-subtext-color">{{ $detalle }}</span>
        @else
            <x-ui.badge :tono="$detalleTono">{{ $detalle }}</x-ui.badge>
        @endif
    @endif
</div>
