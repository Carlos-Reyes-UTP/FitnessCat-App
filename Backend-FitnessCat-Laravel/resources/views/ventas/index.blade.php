@extends('layouts.app')
@section('titulo', 'Ventas')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial · Ventas</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Historial de ventas</h1>
        </div>
        @permiso('ventas.crear')
            <x-ui.button :href="route('pos.index')">Ir al Punto de Venta</x-ui.button>
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-ventas')

    <div class="w-full rounded-card bg-surface-lowest px-4 py-3">
        <form method="GET" action="{{ route('ventas.index') }}" class="flex flex-wrap items-center gap-2">
            <input name="ticket" value="{{ $filtros['ticket'] }}" placeholder="T001-00000001" aria-label="Número de ticket" maxlength="40"
                   class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
            <input type="date" name="fecha" value="{{ $filtros['fecha'] }}" aria-label="Filtrar por fecha" onchange="this.form.submit()"
                   class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
            <select name="estado" aria-label="Filtrar por estado" onchange="this.form.submit()"
                    class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                <option value="todas" @selected($filtros['estado'] === 'todas')>Todas</option>
                <option value="activas" @selected($filtros['estado'] === 'activas')>Completadas</option>
                <option value="anuladas" @selected($filtros['estado'] === 'anuladas')>Anuladas</option>
            </select>
            @if ($filtros['ticket'] !== '' || $filtros['fecha'] !== '' || $filtros['estado'] !== 'todas')
                <a href="{{ route('ventas.index') }}"
                   class="rounded-pill px-3 py-1.5 text-caption font-caption text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                    Limpiar ×
                </a>
            @endif
        </form>
    </div>

    <div class="w-full space-y-1.5 rounded-card bg-surface-lowest p-4">
        @forelse ($ventas as $v)
            <article @class(['flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3', 'fc-list-deferred' => $loop->index >= 8])>
                <div>
                    <a href="{{ route('ventas.show', $v->id) }}" class="text-body-bold font-body-bold text-default-font hover:underline">
                        {{ $v->numero_ticket }} · Ticket #{{ $v->id }} · {{ $v->puntoVenta?->nombre }}
                    </a>
                    <p class="text-caption font-caption text-subtext-color">
                        {{ \Illuminate\Support\Carbon::parse($v->vendido_en)->timezone('America/Lima')->format('d/m/Y H:i') }}
                        · {{ $v->socio?->nombre_completo ?? 'Público general' }}
                        · {{ $v->detalles->sum('cantidad') }} ítems
                    </p>
                </div>

                <div class="flex items-center gap-2.5">
                    <x-ui.money :centimos="(int) $v->total_centimos" class="text-body-bold font-body-bold text-default-font" />
                    @if ($v->anulado_en !== null)
                        <x-ui.badge tono="rojo">Anulada</x-ui.badge>
                    @elseif ($v->pagos->sum(fn ($p) => $p->saldoCentimos()) === $v->total_centimos && $v->pagos->isNotEmpty())
                        <x-ui.badge tono="verde">Pagada</x-ui.badge>
                    @elseif ($v->pagos->contains(fn ($p) => $p->saldoCentimos() > 0))
                        <x-ui.badge tono="ambar">Devolución parcial</x-ui.badge>
                    @else
                        <x-ui.badge tono="ambar">Pendiente pago</x-ui.badge>
                    @endif
                    <a href="{{ route('ventas.show', $v->id) }}"
                       class="rounded-pill bg-surface-lowest px-3.5 py-1 text-caption font-caption text-default-font hover:bg-surface-container">
                        Ver ticket
                    </a>
                </div>
            </article>
        @empty
            <x-ui.empty-state icono="receipt" titulo="Sin ventas registradas" descripcion="Las ventas realizadas en el punto de venta aparecerán aquí." />
        @endforelse

        @if ($ventas->hasPages())
            <div class="border-t border-solid border-surface-high pt-3">
                <x-ui.pagination :paginator="$ventas" />
            </div>
        @endif
    </div>
@endsection
