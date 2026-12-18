@php
    $cabecera = $venta->cabecera_ticket;
    $dinero = static fn (int $valor): string => \App\Support\Dinero::formato($valor, $cabecera['moneda']);
    $neto = $venta->pagos->sum(fn ($pago) => $pago->saldoCentimos());
    $estado = match (true) {
        $venta->anulado_en !== null => 'ANULADA',
        $neto === $venta->total_centimos => 'PAGADA',
        $venta->pagos->isEmpty() => 'PENDIENTE DE COBRO',
        $neto === 0 => 'REEMBOLSADA',
        default => 'DEVOLUCIÓN PARCIAL',
    };
@endphp
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ticket {{ $venta->numero_ticket }}</title>
    <style>
        * { box-sizing: border-box }
        body { margin: 0; padding: 24px 0; background: #eef1f6; color: #101827; font: 14px system-ui, sans-serif }
        nav { display: flex; align-items: center; justify-content: center; flex-wrap: wrap; gap: 12px; margin: 0 auto 24px }
        a, button { color: inherit; text-decoration: none; padding: 10px 14px; background: white; border-radius: 9px; font: inherit; border: 0; cursor: pointer }
        button { color: white; background: #173d34; font-weight: 600 }
        a[aria-current] { box-shadow: inset 0 0 0 2px #173d34 }
        main { width: {{ $papel }}mm; max-width: 100%; color: #000; margin: auto; background: white; padding: 4mm 3mm;
               box-shadow: 0 4px 18px #10182716; font: {{ $papel === 58 ? '9pt' : '10pt' }}/1.4 monospace; overflow-wrap: anywhere }
        header, footer { text-align: center }
        h1 { margin: 0; font-size: 1.3em }
        h2 { margin: 2mm 0; font-size: 1.1em }
        section, footer { border-top: 1px dashed; padding-top: 2.5mm; margin-top: 2.5mm }
        .linea { display: flex; gap: 2mm; justify-content: space-between; flex-wrap: wrap }
        .linea b { margin-left: auto; white-space: nowrap }
        .estado { display: inline-block; border: 1px solid; padding: 1mm 2mm; font-weight: bold }
        .producto + .producto { margin-top: 2mm }
        .producto, .pago, footer { break-inside: avoid }
        @page { margin: 0 }
        @media print {
            nav { display: none }
            body { background: white; padding: 0 }
            main { margin: 0; box-shadow: none }
        }
    </style>
</head>
<body>
<nav aria-label="Opciones del ticket">
    <a href="{{ route('ventas.show', $venta->id) }}">Volver a la venta</a>
    @foreach ([58, 80] as $ancho)
        <a href="{{ route('ventas.ticket', ['id' => $venta->id, 'papel' => $ancho, 'copia' => (int) $copia]) }}" @if ($ancho === $papel) aria-current="page" @endif>{{ $ancho }} mm</a>
    @endforeach
    <a href="{{ route('ventas.ticket', ['id' => $venta->id, 'papel' => $papel, 'copia' => (int) ! $copia]) }}">{{ $copia ? 'Ver original' : 'Ver copia' }}</a>
    <button type="button" onclick="window.print()">{{ $copia ? 'Imprimir copia' : 'Imprimir ticket' }}</button>
</nav>
<main>
    <header>
        <h1>{{ $cabecera['organizacion'] }}</h1>
        {{ $cabecera['sede'] }} · {{ $cabecera['punto'] }}
        <h2>TICKET DE VENTA @if ($copia) · COPIA @endif<br>{{ $venta->numero_ticket }}</h2>
        <span class="estado">{{ $estado }}</span>
    </header>
    <section>
        <div>{{ $venta->vendido_en->timezone('America/Lima')->format('d/m/Y H:i') }} · Turno #{{ $venta->turno_caja_id }}</div>
        <div>Atendió {{ $cabecera['cajero'] }}</div>
        <div>Cliente · {{ $cabecera['cliente'] ?? 'Público general' }}</div>
        @if ($venta->anulado_en)
            <strong>Anulada el {{ $venta->anulado_en->timezone('America/Lima')->format('d/m/Y H:i') }}</strong>
        @endif
    </section>
    <section>
        @foreach ($venta->detalles->sortBy('id') as $detalle)
            <div class="producto">
                {{ $detalle->nombre_ticket ?? $detalle->producto?->nombre }}
                <div class="linea"><span>{{ $detalle->cantidad }} × {{ $dinero($detalle->precio_unitario_centimos) }}</span><b>{{ $dinero($detalle->cantidad * $detalle->precio_unitario_centimos) }}</b></div>
            </div>
        @endforeach
    </section>
    <section>
        <h2 class="linea">TOTAL <b>{{ $dinero($venta->total_centimos) }}</b></h2>
        @foreach ($venta->pagos->sortBy('id') as $pago)
            <div class="pago">
                <div class="linea"><span>{{ $pago->metodo }}</span><b>{{ $dinero($pago->importe_centimos) }}</b></div>
                @if ($pago->referencia)<div>Ref. {{ $pago->referencia }}</div>@endif
                @foreach ($pago->devoluciones->sortBy('id') as $devolucion)
                    <div class="linea"><span>Dev. {{ $pago->metodo }}</span><b>−{{ $dinero($devolucion->importe_centimos) }}</b></div>
                @endforeach
            </div>
        @endforeach
        <div class="linea">Neto cobrado <b>{{ $dinero($neto) }}</b></div>
        @if ($venta->anulado_en && $neto > 0)
            <strong>Devolución pendiente · {{ $dinero($neto) }}</strong>
        @endif
    </section>
    <footer>Ticket interno de venta<br>Sin valor fiscal</footer>
</main>
</body>
</html>
