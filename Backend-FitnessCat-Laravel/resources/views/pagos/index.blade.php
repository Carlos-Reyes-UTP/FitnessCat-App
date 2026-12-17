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
                @foreach (['Efectivo', 'Tarjeta', 'Yape / Plin', 'Transferencia'] as $met)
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
                        {{ $p->metodo }} · Turno #{{ $p->turno_caja_id }} · {{ \Illuminate\Support\Carbon::parse($p->pagado_en)->format('d/m/Y H:i') }}
                    </p>
                </div>

                <div class="flex items-center gap-2.5">
                    <x-ui.money :centimos="(int) $p->importe_centimos" class="text-body-bold font-body-bold text-default-font" />
                    @if ($p->devolucion)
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
        <x-ui.modal id="nuevo-pago" titulo="Registrar cobro" subtitulo="Asocia un pago único exacto a una membresía o venta pendiente">
            @if ($turnosAbiertos->isEmpty())
                <x-ui.empty-state icono="warning" titulo="Sin turno abierto" descripcion="Abre un turno de caja antes de registrar un cobro.">
                    <x-slot:accion>
                        <x-ui.button :href="route('caja.index')">Ir a Caja</x-ui.button>
                    </x-slot:accion>
                </x-ui.empty-state>
            @else
                <form method="POST" action="{{ route('pagos.store') }}" class="space-y-4">
                    @csrf
                    <x-ui.idempotency />
                    <x-ui.select name="turno_caja_id" label="Turno de caja" required>
                        @foreach ($turnosAbiertos as $t)
                            <option value="{{ $t->id }}">Turno #{{ $t->id }} · {{ $t->puntoVenta?->nombre }}</option>
                        @endforeach
                    </x-ui.select>

                    <x-ui.select name="documento" label="Documento pendiente" required>
                        @foreach ($membresiasPendientes as $m)
                            <option value="membresia:{{ $m->id }}">
                                Membresía #{{ $m->id }} · {{ $m->socio?->nombre_completo }} ({{ \App\Support\Dinero::formato((int) $m->precio_centimos) }})
                            </option>
                        @endforeach
                        @foreach ($ventasPendientes as $v)
                            <option value="venta:{{ $v->id }}">
                                Venta #{{ $v->id }} · {{ $v->puntoVenta?->nombre }} ({{ \App\Support\Dinero::formato((int) $v->total_centimos) }})
                            </option>
                        @endforeach
                    </x-ui.select>

                    <x-ui.select name="metodo" label="Método de pago" value="Efectivo" :options="[
                        'Efectivo' => 'Efectivo',
                        'Tarjeta' => 'Tarjeta',
                        'Yape / Plin' => 'Yape / Plin',
                        'Transferencia' => 'Transferencia',
                    ]" required />

                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-pago')">Cancelar</x-ui.button>
                        <x-ui.button type="submit">Registrar cobro</x-ui.button>
                    </div>
                </form>
            @endif
        </x-ui.modal>
    @endpush
@endpermiso
