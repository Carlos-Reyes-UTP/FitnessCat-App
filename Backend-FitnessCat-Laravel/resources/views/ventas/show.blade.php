@extends('layouts.app')
@section('titulo', 'Ticket '.$venta->numero_ticket)

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div>
            <x-ui.breadcrumbs :items="[['label' => 'Ventas', 'url' => route('ventas.index')], ['label' => 'Ticket '.$venta->numero_ticket]]" />
            <div class="flex items-center gap-3">
                <h1 class="text-headline-small font-headline-small text-default-font">Ticket {{ $venta->numero_ticket }}</h1>
                @if ($venta->anulado_en !== null)
                    <x-ui.badge tono="rojo">Anulada</x-ui.badge>
                @else
                    <x-ui.badge tono="verde">Completada</x-ui.badge>
                @endif
            </div>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button variant="outlined" :href="route('ventas.ticket', $venta->id)">Imprimir ticket</x-ui.button>
            @permiso('ventas.anular')
                @if ($venta->anulado_en === null && $venta->turnoCaja->cerrado_en === null)
                    <form method="POST" action="{{ route('ventas.anular', $venta->id) }}"
                          data-confirmar="Se repondrá el stock. Si hay un pago vigente, registra también su devolución antes de cerrar caja."
                          data-confirmar-titulo="¿Anular esta venta?"
                          data-confirmar-boton="Sí, anular venta">
                        @csrf
                        @method('PATCH')
                        <x-ui.button type="submit" variant="danger">Anular venta</x-ui.button>
                    </form>
                @endif
            @endpermiso
        </div>
    </header>
@endsection

@section('contenido')
    <div class="grid w-full max-w-3xl gap-6">
        <x-ui.card titulo="Detalle de la venta" subtitulo="{{ $venta->puntoVenta?->nombre }} · {{ $venta->sede?->nombre }} · {{ \Illuminate\Support\Carbon::parse($venta->vendido_en)->timezone('America/Lima')->format('d/m/Y H:i') }}">
            <div class="mb-4 grid gap-3 rounded-2xl bg-surface-low p-4 sm:grid-cols-2 text-caption font-caption">
                <div>
                    <span class="text-subtext-color">Cliente:</span>
                    <span class="font-medium text-default-font">{{ $venta->socio?->nombre_completo ?? 'Público general' }}</span>
                </div>
                <div>
                    <span class="text-subtext-color">Atendido por:</span>
                    <span class="font-medium text-default-font">{{ $venta->personal?->usuario?->nombre ?? '—' }}</span>
                </div>
            </div>

            <div class="space-y-2">
                @foreach ($venta->detalles as $d)
                    <div class="flex items-center justify-between rounded-2xl bg-surface-low px-4 py-3">
                        <div>
                            <p class="text-body-bold font-body-bold text-default-font">{{ $d->nombre_ticket ?? $d->producto?->nombre }}</p>
                            <p class="text-caption font-caption tabular-nums text-subtext-color">
                                {{ $d->cantidad }} × {{ \App\Support\Dinero::formato((int) $d->precio_unitario_centimos) }}
                            </p>
                        </div>
                        <x-ui.money :centimos="(int) ($d->cantidad * $d->precio_unitario_centimos)" class="text-body-bold font-body-bold text-default-font" />
                    </div>
                @endforeach
            </div>

            <div class="mt-4 flex items-center justify-between border-t border-solid border-surface-high pt-4">
                <span class="text-title-medium font-title-medium text-default-font">Total</span>
                <x-ui.money :centimos="(int) $venta->total_centimos" class="text-headline-small font-headline-small text-default-font" />
            </div>
        </x-ui.card>

        <x-ui.card titulo="Pagos asociados">
            @forelse ($venta->pagos as $p)
                <div class="flex items-center justify-between rounded-2xl bg-surface-low px-4 py-3">
                    <div>
                        <p class="text-body-bold font-body-bold text-default-font">{{ $p->metodo }} · Pago #{{ $p->id }} @if ($p->referencia) · Ref. {{ $p->referencia }} @endif</p>
                        <p class="text-caption font-caption tabular-nums text-subtext-color">{{ \Illuminate\Support\Carbon::parse($p->pagado_en)->timezone('America/Lima')->format('d/m/Y H:i') }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <x-ui.money :centimos="(int) $p->importe_centimos" class="text-body-bold font-body-bold text-default-font" />
                        @if ($p->saldoCentimos() > 0 && $p->saldoCentimos() < $p->importe_centimos)
                            <x-ui.badge tono="ambar">Neto {{ \App\Support\Dinero::formato($p->saldoCentimos()) }}</x-ui.badge>
                        @elseif ($p->saldoCentimos() === 0)
                            <x-ui.badge tono="rojo">Devuelto</x-ui.badge>
                        @endif
                    </div>
                </div>
            @empty
                <x-ui.empty-state icono="cash" titulo="Sin pagos registrados" descripcion="Esta venta aún figura como pendiente de cobro." />
            @endforelse
        </x-ui.card>
    </div>
@endsection
