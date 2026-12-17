@props(['cantidad' => 0, 'minimo' => 0])
@php
    $estado = $cantidad <= 0 ? 'Agotado' : ($cantidad < $minimo ? 'Bajo mínimo' : 'Disponible');
    $tono = $cantidad <= 0 ? 'text-error-text' : ($cantidad < $minimo ? 'text-alert-text' : 'text-success-text');
@endphp
<span {{ $attributes->class(['inline-flex flex-col text-body', $tono]) }}>
    <span>{{ $cantidad }} <span class="text-caption text-subtext-color">/ mín. {{ $minimo }}</span></span>
    <span class="text-caption">{{ $estado }}</span>
</span>
