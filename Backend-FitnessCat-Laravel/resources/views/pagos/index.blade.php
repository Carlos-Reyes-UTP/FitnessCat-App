@extends('layouts.app')
@section('titulo', 'Pagos')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial · Tesorería</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Pagos recibidos</h1>
        </div>
        @permiso('membresias.cobrar', 'ventas.cobrar')
            <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-pago')">Registrar cobro</x-ui.button>
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-ventas')

    <div class="w-full rounded-card bg-surface-lowest px-4 py-3">
        <form method="GET" action="{{ route('pagos.index') }}" class="flex flex-wrap items-center gap-2">
            <input type="date" name="fecha" value="{{ $filtros['fecha'] }}"
                   class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
            <select name="metodo" onchange="this.form.submit()"
                    class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                <option value="">Todos los métodos</option>
                @foreach (['Efectivo', 'Tarjeta', 'Yape', 'Plin', 'Yape / Plin', 'Transferencia'] as $met)
                    <option value="{{ $met }}" @selected($filtros['metodo'] === $met)>{{ $met }}</option>
                @endforeach
            </select>
            <button type="submit" class="rounded-pill bg-surface-container px-4 py-1.5 text-caption font-caption text-default-font cursor-pointer hover:bg-surface-high">Filtrar</button>
        </form>
    </div>

    <div class="w-full space-y-1.5 rounded-card bg-surface-lowest p-4">
        @forelse ($pagos as $p)
            <article @class(['flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3', 'fc-list-deferred' => $loop->index >= 8])>
                <div>
                    <p class="text-body-bold font-body-bold text-default-font">
                        @if ($p->membresia)
                            Membresía · {{ $p->membresia->socio?->nombre_completo }} ({{ $p->membresia->plan?->nombre }})
                        @elseif ($p->venta)
                            Venta #{{ $p->venta_id }} · {{ $p->venta->puntoVenta?->nombre }}
                        @else
                            Pago #{{ $p->id }}
                        @endif
                    </p>
                    <p class="text-caption font-caption text-subtext-color">
                        {{ $p->metodo }} @if ($p->referencia) · Ref. {{ $p->referencia }} @endif · Turno #{{ $p->turno_caja_id }} · {{ \Illuminate\Support\Carbon::parse($p->pagado_en)->timezone('America/Lima')->format('d/m/Y H:i') }}
                    </p>
                </div>

                <div class="flex items-center gap-2.5">
                    <x-ui.money :centimos="(int) $p->importe_centimos" class="text-body-bold font-body-bold text-default-font" />
                    @if ($p->saldoCentimos() > 0 && $p->saldoCentimos() < $p->importe_centimos)
                        <x-ui.badge tono="ambar">Neto {{ \App\Support\Dinero::formato($p->saldoCentimos()) }}</x-ui.badge>
                    @elseif ($p->saldoCentimos() === 0)
                        <x-ui.badge tono="rojo">Devuelto</x-ui.badge>
                    @else
                        <x-ui.badge tono="verde">Cobrado</x-ui.badge>
                    @endif
                </div>
            </article>
        @empty
            <x-ui.empty-state icono="cash" titulo="Sin pagos registrados" descripcion="Los cobros de membresías y ventas aparecerán aquí." />
        @endforelse

        @if ($pagos->hasPages())
            <div class="border-t border-solid border-surface-high pt-3">
                <x-ui.pagination :paginator="$pagos" />
            </div>
        @endif
    </div>
@endsection

@permiso('membresias.cobrar', 'ventas.cobrar')
    @push('modales')
        <x-ui.modal id="nuevo-pago" titulo="Registrar cobro" subtitulo="Abona a una membresía o paga una venta completa">
            @if ($turnosAbiertos->isEmpty())
                <x-ui.empty-state icono="warning" titulo="Sin turno abierto" descripcion="Abre un turno de caja antes de registrar un cobro.">
                    <x-slot:accion>
                        <x-ui.button :href="route('caja.index')">Ir a Caja</x-ui.button>
                    </x-slot:accion>
                </x-ui.empty-state>
            @else
                <form x-data="mediosPago" method="POST" action="{{ route('pagos.store') }}" class="space-y-4">
                    @csrf
                    <x-ui.idempotency />
                    <x-ui.select name="turno_caja_id" label="Turno de caja" required>
                        @foreach ($turnosAbiertos as $t)
                            <option value="{{ $t->id }}">Turno #{{ $t->id }} · {{ $t->puntoVenta?->nombre }}</option>
                        @endforeach
                    </x-ui.select>

                    <x-ui.select name="documento" @change="seleccionarDocumento($event.target.selectedOptions[0])" label="Documento pendiente" required>
                        @foreach ($membresiasPendientes as $m)
                            <option data-total="{{ $m->saldo_centimos }}" value="membresia:{{ $m->id }}">
                                Saldo de membresía #{{ $m->id }} · {{ $m->socio?->nombre_completo }} ({{ \App\Support\Dinero::formato((int) $m->saldo_centimos) }})
                            </option>
                        @endforeach
                        @foreach ($ventasPendientes as $v)
                            <option data-total="{{ $v->total_centimos }}" value="venta:{{ $v->id }}">
                                Venta #{{ $v->id }} · {{ $v->puntoVenta?->nombre }} ({{ \App\Support\Dinero::formato((int) $v->total_centimos) }})
                            </option>
                        @endforeach
                    </x-ui.select>

                    <fieldset x-cloak x-show="membresia" :disabled="!membresia">
                        <label class="text-body-bold">Abono en soles
                            <input type="text" x-model="abono" inputmode="decimal" pattern="[0-9]{1,12}([.,][0-9]{1,2})?" class="w-full rounded-xl bg-surface-low p-3" placeholder="Vacío para pagar todo el saldo">
                        </label>
                        <input type="hidden" name="importe_centimos" :value="importeCobro">
                        <p class="text-caption" aria-live="polite" x-text="importeCobro > 0 && importeCobro <= documentoTotal ? 'Saldo después del pago · S/ ' + ((documentoTotal - importeCobro) / 100).toFixed(2) : 'Ingresa un abono positivo que no supere el saldo.'"></p>
                    </fieldset>
                    @include('partials.medios-pago', ['importe' => 'importeCobro'])

                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-pago')">Cancelar</x-ui.button>
                        <x-ui.button type="submit" ::disabled="importeCobro <= 0 || importeCobro > documentoTotal || !!aviso(importeCobro)">Registrar cobro</x-ui.button>
                    </div>
                </form>
            @endif
        </x-ui.modal>
    @endpush
@endpermiso
