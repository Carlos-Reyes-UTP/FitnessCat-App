@extends('layouts.app')
@section('titulo', 'Devoluciones')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial · Tesorería</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Devoluciones</h1>
        </div>
        @permiso('ventas.anular')
            <x-ui.button @click="$dispatch('abrir-modal', 'nueva-devolucion')">Registrar devolución</x-ui.button>
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-ventas')

    <div class="w-full space-y-1.5 rounded-card bg-surface-lowest p-4">
        @forelse ($devoluciones as $dev)
            <article class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3">
                <div>
                    <p class="text-body-bold font-body-bold text-default-font">
                        Devolución #{{ $dev->id }} · Pago #{{ $dev->pago_id }} · {{ $dev->pago?->metodo }} @if ($dev->referencia) · Ref. {{ $dev->referencia }} @endif
                    </p>
                    <p class="text-caption font-caption text-subtext-color">
                        Motivo: {{ $dev->motivo }} · {{ \Illuminate\Support\Carbon::parse($dev->devuelto_en)->timezone('America/Lima')->format('d/m/Y H:i') }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <x-ui.badge tono="rojo">
                        -{{ \App\Support\Dinero::formato($dev->importe_centimos) }}
                    </x-ui.badge>
                </div>
            </article>
        @empty
            <x-ui.empty-state icono="cash" titulo="Sin devoluciones" descripcion="No se han registrado devoluciones de dinero." />
        @endforelse

        @if ($devoluciones->hasPages())
            <div class="border-t border-solid border-surface-high pt-3">
                <x-ui.pagination :paginator="$devoluciones" />
            </div>
        @endif
    </div>
@endsection

@permiso('ventas.anular')
    @push('modales')
        <x-ui.modal id="nueva-devolucion" titulo="Registrar devolución" subtitulo="Selecciona el pago y el motivo de la devolución">
            @if ($turnosAbiertos->isEmpty())
                <x-ui.empty-state icono="warning" titulo="Sin turno abierto" descripcion="Abre un turno de caja para registrar devoluciones." />
            @else
                <form method="POST" action="{{ route('devoluciones.store') }}" class="space-y-4">
                    @csrf
                    <x-ui.idempotency />
                    <x-ui.select name="turno_caja_id" label="Turno de caja" required>
                        @foreach ($turnosAbiertos as $t)
                            <option value="{{ $t->id }}">Turno #{{ $t->id }} · {{ $t->puntoVenta?->nombre }}</option>
                        @endforeach
                    </x-ui.select>

                    <x-ui.select name="pago_id" label="Pago a devolver" required>
                        @foreach ($pagosReembolsables as $p)
                            <option value="{{ $p->id }}">
                                {{ $p->venta_id ? 'Venta #'.$p->venta_id : 'Membresía #'.$p->membresia_id }} · Pago #{{ $p->id }} · {{ $p->metodo }} · Saldo {{ \App\Support\Dinero::formato($p->saldoCentimos()) }}
                            </option>
                        @endforeach
                    </x-ui.select>

                    <x-ui.input name="importe" label="Importe a devolver (S/)" type="number" min="0.01" step="0.01" hint="Déjalo vacío para devolver todo el saldo por el medio original." />
                    <x-ui.input name="referencia" label="Referencia de devolución (opcional)" maxlength="100" />
                    <x-ui.input name="motivo" label="Motivo" placeholder="Ej. Producto en mal estado" required />

                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nueva-devolucion')">Cancelar</x-ui.button>
                        <x-ui.button type="submit" variant="danger">Confirmar devolución</x-ui.button>
                    </div>
                </form>
            @endif
        </x-ui.modal>
    @endpush
@endpermiso
