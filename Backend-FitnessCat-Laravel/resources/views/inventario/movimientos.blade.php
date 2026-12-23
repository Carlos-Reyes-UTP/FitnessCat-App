@extends('layouts.app')
@section('titulo', 'Movimientos de inventario')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial · Catálogo e inventario</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Movimientos de inventario</h1>
        </div>
        @permiso('inventario.ingresar')
            <x-ui.button :href="route('inventario.movimientos.crear')">Registrar movimiento</x-ui.button>
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-catalogo')

    @php
        $tiposDisponibles = [
            'apertura' => 'Apertura',
            'ingreso' => 'Ingreso',
            'venta' => 'Venta',
            'reversion' => 'Reversión',
            'compra' => 'Compra',
            'merma' => 'Merma',
            'consumo' => 'Consumo interno',
            'cortesia' => 'Cortesía',
            'vencimiento' => 'Vencimiento',
            'dano' => 'Daño',
            'perdida' => 'Pérdida',
            'ajuste' => 'Ajuste',
        ];
        $tiposBadge = [
            'apertura' => ['azul', 'Apertura'],
            'ingreso' => ['verde', 'Ingreso'],
            'venta' => ['gris', 'Venta'],
            'reversion' => ['ambar', 'Reversión'],
            'compra' => ['verde', 'Compra'],
            'merma' => ['rojo', 'Merma'],
            'consumo' => ['rojo', 'Consumo interno'],
            'cortesia' => ['rojo', 'Cortesía'],
            'vencimiento' => ['rojo', 'Vencimiento'],
            'dano' => ['rojo', 'Daño'],
            'perdida' => ['rojo', 'Pérdida'],
            'ajuste' => ['ambar', 'Ajuste'],
        ];
        $hayFiltros = $filtros['tipo'] !== ''
            || $filtros['producto_id'] !== ''
            || $filtros['almacen_id'] !== ''
            || $filtros['desde'] !== ''
            || $filtros['hasta'] !== ''
            || $filtros['sede_id'] !== '';
    @endphp

    <x-ui.table :headers="['Fecha', 'Tipo', 'Producto', 'Almacén', 'Variación', 'Origen / Nota']">
        <x-slot:filtros>
            <form method="GET" action="{{ route('inventario.movimientos') }}" class="flex flex-wrap items-center gap-2">
                @if ($filtros['sede_id'] !== '')
                    <input type="hidden" name="sede_id" value="{{ $filtros['sede_id'] }}">
                @endif

                <select name="tipo"
                        onchange="this.form.submit()"
                        aria-label="Filtrar por tipo de movimiento"
                        class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">
                    <option value="">Todos los tipos</option>
                    @foreach ($tiposDisponibles as $valorTipo => $etiquetaTipo)
                        <option value="{{ $valorTipo }}" @selected($filtros['tipo'] === $valorTipo)>{{ $etiquetaTipo }}</option>
                    @endforeach
                </select>

                <div class="min-w-56"><x-ui.combobox name="producto_id" label="Producto" :endpoint="route('buscar.productos')" :params="['incluir_retirados' => 1]" :selected="$productoSeleccionado ? ['id' => $productoSeleccionado->id, 'label' => $productoSeleccionado->nombre] : null" /></div>

                <select name="almacen_id"
                        onchange="this.form.submit()"
                        aria-label="Filtrar por almacén"
                        class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">
                    <option value="">Todos los almacenes</option>
                    @foreach ($almacenes as $almacen)
                        <option value="{{ $almacen->id }}" @selected((int) $filtros['almacen_id'] === (int) $almacen->id)>
                            {{ $almacen->sede?->nombre }} · {{ $almacen->nombre }}
                        </option>
                    @endforeach
                </select>

                <input type="date"
                       name="desde"
                       value="{{ $filtros['desde'] }}"
                       aria-label="Desde fecha"
                       class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">

                <input type="date"
                       name="hasta"
                       value="{{ $filtros['hasta'] }}"
                       aria-label="Hasta fecha"
                       class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">

                <button type="submit"
                        class="rounded-pill bg-surface-container px-4 py-1.5 text-caption font-caption text-default-font cursor-pointer transition hover:bg-surface-high">
                    Filtrar
                </button>

                @if ($hayFiltros)
                    <a href="{{ route('inventario.movimientos') }}"
                       class="rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-subtext-color transition hover:bg-surface-container hover:text-default-font">
                        Limpiar
                    </a>
                @endif
            </form>
        </x-slot:filtros>

        @forelse ($movimientos as $mov)
            @php
                [$tonoBadge, $etiquetaBadge] = $tiposBadge[$mov->tipo] ?? ['gris', ucfirst((string) $mov->tipo)];
            @endphp
            <tr @class(['fc-list-deferred' => $loop->index >= 10])>
                <td class="px-6 py-4 text-caption font-caption tabular-nums text-default-font whitespace-nowrap">
                    {{ $mov->ocurrido_en?->timezone(config('fitnesscat.zona_horaria', 'America/Lima'))->format('d/m/Y H:i') ?? '—' }}
                </td>

                <td class="px-6 py-4">
                    <x-ui.badge :tono="$tonoBadge">{{ $etiquetaBadge }}</x-ui.badge>
                </td>

                <td class="px-6 py-4">
                    <span class="block text-body-bold font-body-bold text-default-font">{{ $mov->producto?->nombre ?? 'Producto' }}</span>
                    @if ($mov->producto?->sku)
                        <span class="block font-mono text-caption text-subtext-color">{{ $mov->producto->sku }}</span>
                    @endif
                </td>

                <td class="px-6 py-4 text-caption font-caption text-subtext-color">
                    <span class="text-body font-body text-default-font">{{ $mov->almacen?->nombre ?? '—' }}</span>
                    @if ($mov->sede?->nombre)
                        · {{ $mov->sede->nombre }}
                    @endif
                </td>

                <td class="px-6 py-4 whitespace-nowrap">
                    @if ($mov->variacion > 0)
                        <span class="text-body-bold font-body-bold tabular-nums text-success-text">+{{ $mov->variacion }}</span>
                    @elseif ($mov->variacion < 0)
                        <span class="text-body-bold font-body-bold tabular-nums text-error-text">{{ $mov->variacion }}</span>
                    @else
                        <span class="text-body-bold font-body-bold tabular-nums text-subtext-color">0</span>
                    @endif
                </td>

                <td class="px-6 py-4">
                    <div class="space-y-0.5">
                        @if ($mov->detalleVenta?->venta_id)
                            <div>
                                @permiso('ventas.crear', 'ventas.cobrar', 'ingresos.ver')
                                    @funcion('ventas')
                                        <a href="{{ route('ventas.show', $mov->detalleVenta->venta_id) }}"
                                           class="text-body-bold font-body-bold text-brand-primary hover:underline">
                                            {{ $mov->detalleVenta->venta?->numero_ticket }} · Ticket #{{ $mov->detalleVenta->venta_id }}
                                        </a>
                                    @else
                                        <span class="text-body-bold font-body-bold text-default-font">Ticket #{{ $mov->detalleVenta->venta_id }}</span>
                                    @endfuncion
                                @else
                                    <span class="text-body-bold font-body-bold text-default-font">Ticket #{{ $mov->detalleVenta->venta_id }}</span>
                                @endpermiso
                            </div>
                        @endif

                        @if ($mov->nota)
                            <p class="text-caption font-caption text-default-font">{{ $mov->nota }}</p>
                        @endif

                        @if ($mov->personal?->usuario?->nombre)
                            <p class="text-caption font-caption text-subtext-color">Por {{ $mov->personal->usuario->nombre }}</p>
                        @endif

                        @if (! $mov->detalleVenta?->venta_id && ! $mov->nota && ! $mov->personal?->usuario?->nombre)
                            <span class="text-caption font-caption text-subtext-color">—</span>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="p-6">
                    <x-ui.empty-state icono="receipt"
                                      titulo="Sin movimientos registrados"
                                      descripcion="No hay movimientos de inventario que coincidan con los filtros seleccionados." />
                </td>
            </tr>
        @endforelse

        @if ($movimientos->hasPages())
            <x-slot:pie>
                <x-ui.pagination :paginator="$movimientos" />
            </x-slot:pie>
        @endif
    </x-ui.table>
@endsection
