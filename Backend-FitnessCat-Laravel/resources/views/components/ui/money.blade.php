@props(['centimos', 'moneda' => null])
<span {{ $attributes->merge(['class' => 'tabular-nums']) }}>{{ \App\Support\Dinero::formato($centimos, $moneda) }}</span>
