@props(['centimos', 'moneda' => null])
<span {{ $attributes->merge(['class' => 'tabular-nums whitespace-nowrap']) }}>{{ \App\Support\Dinero::formato($centimos, $moneda) }}</span>
