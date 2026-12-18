@extends('layouts.app')
@section('titulo', 'Reporte de ventas')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Mi gimnasio · Análisis</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Reporte de ventas</h1>
        </div>

        @funcion('exportacion')
            @if (Route::has('reportes.ventas.exportar'))
                <x-ui.button variant="outlined" :href="route('reportes.ventas.exportar', request()->query())">
                    Exportar CSV
                </x-ui.button>
            @endif
        @endfuncion
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-gimnasio')

    @php
        $ingresosTotales = (int) ($reporte['ingresos_totales_centimos'] ?? 0);
        $totalTransacciones = (int) ($reporte['total_transacciones'] ?? 0);
        $ticketPromedio = $totalTransacciones > 0 ? (int) round($ingresosTotales / $totalTransacciones) : 0;

        $tendenciaDiaria = collect($reporte['tendencia_diaria'] ?? []);
        $porCategoria = collect($reporte['por_categoria'] ?? []);
        $porEmpleado = collect($reporte['por_empleado'] ?? []);
        $topProductos = collect($reporte['top_productos'] ?? []);
        $porPuntoVenta = collect($reporte['por_punto_venta'] ?? []);

        $maxDiaCentimos = max(1, (int) $tendenciaDiaria->max(fn ($d) => (int) data_get($d, 'total_centimos', 0)));
        $maxCategoriaCentimos = max(1, (int) $porCategoria->max(fn ($c) => (int) data_get($c, 'total_centimos', 0)));
        $maxEmpleadoCentimos = max(1, (int) $porEmpleado->max(fn ($e) => (int) data_get($e, 'total_centimos', 0)));
        $maxProductoUnidades = max(1, (int) $topProductos->max(fn ($p) => (int) data_get($p, 'unidades_vendidas', 0)));
        $maxPuntoVentaCentimos = max(1, (int) $porPuntoVenta->max(fn ($pv) => (int) data_get($pv, 'total_centimos', 0)));
    @endphp

    {{-- Filtros --}}
    <div class="w-full rounded-card bg-surface-lowest px-5 py-4">
        <form method="GET" action="{{ route('reportes.ventas') }}" class="flex flex-wrap items-end gap-3">
            <div class="flex flex-col gap-1">
                <label for="filtro-desde" class="text-caption font-caption text-subtext-color">Desde</label>
                <input id="filtro-desde"
                       type="date"
                       name="desde"
                       value="{{ $filtros['desde'] ?? '' }}"
                       class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none transition focus:border-brand-primary">
            </div>

            <div class="flex flex-col gap-1">
                <label for="filtro-hasta" class="text-caption font-caption text-subtext-color">Hasta</label>
                <input id="filtro-hasta"
                       type="date"
                       name="hasta"
                       value="{{ $filtros['hasta'] ?? '' }}"
                       class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none transition focus:border-brand-primary">
            </div>

            <div class="flex flex-col gap-1">
                <label for="filtro-sede" class="text-caption font-caption text-subtext-color">Sede</label>
                <select id="filtro-sede"
                        name="sede_id"
                        class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none transition focus:border-brand-primary">
                    @if (($totalSedes ?? $sedes->count()) > 1)
                        <option value="consolidado" @selected(($filtros['sede_id'] ?? '') === 'consolidado')>
                            Todas las sedes (consolidado)
                        </option>
                    @endif
                    @foreach ($sedes as $sede)
                        <option value="{{ $sede->id }}" @selected((string) ($filtros['sede_id'] ?? '') === (string) $sede->id)>
                            {{ $sede->nombre }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex flex-col gap-1">
                <label for="filtro-metodo" class="text-caption font-caption text-subtext-color">Método de pago</label>
                <select id="filtro-metodo"
                        name="metodo"
                        class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none transition focus:border-brand-primary">
                    <option value="">Todos los métodos</option>
                    @foreach ($metodos as $metodo)
                        <option value="{{ $metodo }}" @selected(($filtros['metodo'] ?? '') === $metodo)>
                            {{ $metodo }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-2">
                <button type="submit"
                        class="cursor-pointer rounded-pill bg-brand-primary px-4 py-1.5 text-caption font-body-bold text-on-brand-primary transition hover:opacity-90">
                    Filtrar
                </button>
                <a href="{{ route('reportes.ventas') }}"
                   class="rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-subtext-color transition hover:bg-surface-container hover:text-default-font">
                    Limpiar
                </a>
            </div>
        </form>

        @if (($totalSedes ?? 0) > 1 && empty($incluyeConsolidados))
            <p class="mt-2.5 text-caption font-caption text-subtext-color">
                El reporte consolidado entre múltiples sedes requiere la función <span class="font-medium text-default-font">informes_consolidados</span> (Plan Profesional).
            </p>
        @endif
    </div>

    @if (!empty($reporte['neto_por_medio_centimos']))
        <div class="space-y-2 rounded-card bg-surface-lowest p-4">
            <p class="text-body-bold text-default-font">Cobros netos de las ventas seleccionadas</p>
            <div class="flex flex-wrap gap-4 text-body">
                @foreach ($reporte['neto_por_medio_centimos'] as $medio => $neto)
                    <span>{{ ucfirst($medio) }} · {{ \App\Support\Dinero::formato($neto, $moneda ?? null) }}</span>
                @endforeach
            </div>
            <p class="text-caption text-subtext-color">Incluyen devoluciones posteriores. Las cifras de ventas muestran el ticket completo, aunque filtres por un solo medio.</p>
        </div>
    @endif

    {{-- 3 KPIs --}}
    <div class="grid w-full grid-cols-3 items-stretch gap-4 mobile:grid-cols-1">
        <x-ui.stat titulo="Ventas del periodo"
                   :valor="\App\Support\Dinero::formato($ingresosTotales, $moneda ?? null)"
                   :detalle="($reporte['rango']['desde'] ?? ($filtros['desde'] ?? '')).' al '.($reporte['rango']['hasta'] ?? ($filtros['hasta'] ?? ''))"
                   detalleTono="texto" />

        <x-ui.stat titulo="Transacciones"
                   :valor="$totalTransacciones"
                   detalle="Ventas completadas"
                   detalleTono="verde" />

        <x-ui.stat titulo="Ticket promedio"
                   :valor="\App\Support\Dinero::formato($ticketPromedio, $moneda ?? null)"
                   detalle="Importe medio por ticket"
                   detalleTono="azul" />
    </div>

    {{-- 3 gráficos visuales sin librerías externas --}}
    <div class="grid w-full grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- 1. Ventas por día --}}
        <x-ui.card titulo="Ventas por día" subtitulo="Evolución diaria de ingresos">
            @if ($tendenciaDiaria->isEmpty())
                <x-ui.empty-state icono="chart" titulo="Sin ventas en el periodo" descripcion="No se registraron movimientos diarios en este rango." />
            @else
                @php
                    $totalDias = $tendenciaDiaria->count();
                    $slotAncho = 360 / max(1, $totalDias);
                    $barraAncho = max(6, min(28, $slotAncho * 0.65));
                @endphp
                <div class="space-y-4">
                    <div class="rounded-2xl bg-surface-low p-3">
                        <svg viewBox="0 0 360 120" class="h-32 w-full" role="img" aria-label="Gráfico de barras de ventas por día">
                            <line x1="0" y1="54" x2="360" y2="54" class="stroke-surface-high" stroke-width="1" stroke-dasharray="3 3" />
                            <line x1="0" y1="108" x2="360" y2="108" class="stroke-surface-high" stroke-width="1" />
                            @foreach ($tendenciaDiaria as $i => $dia)
                                @php
                                    $fechaDia = (string) data_get($dia, 'fecha', '');
                                    $txDia = (int) data_get($dia, 'transacciones', 0);
                                    $totalDia = (int) data_get($dia, 'total_centimos', 0);
                                    $alto = $totalDia > 0 ? max(5, (int) round(($totalDia / $maxDiaCentimos) * 94)) : 2;
                                    $posX = round(($i * $slotAncho) + (($slotAncho - $barraAncho) / 2), 2);
                                    $posY = 106 - $alto;
                                @endphp
                                <rect x="{{ $posX }}"
                                      y="{{ $posY }}"
                                      width="{{ round($barraAncho, 2) }}"
                                      height="{{ $alto }}"
                                      rx="4"
                                      class="{{ $totalDia > 0 ? 'fill-brand-primary' : 'fill-surface-high' }}">
                                    <title>{{ $fechaDia }} · {{ $txDia }} ventas · {{ \App\Support\Dinero::formato($totalDia, $moneda ?? null) }}</title>
                                </rect>
                            @endforeach
                        </svg>
                    </div>

                    <div class="max-h-52 space-y-2 overflow-y-auto pr-1">
                        @foreach ($tendenciaDiaria as $dia)
                            @php
                                $fechaDia = (string) data_get($dia, 'fecha', '');
                                $txDia = (int) data_get($dia, 'transacciones', 0);
                                $totalDia = (int) data_get($dia, 'total_centimos', 0);
                                $pctDia = $totalDia > 0 ? max(3, (int) round(($totalDia / $maxDiaCentimos) * 100)) : 0;
                            @endphp
                            <div class="space-y-1 rounded-2xl bg-surface-low px-3.5 py-2.5">
                                <div class="flex items-center justify-between gap-2 text-caption font-caption">
                                    <span class="font-mono text-default-font">
                                        {{ $fechaDia !== '' ? \Illuminate\Support\Carbon::parse($fechaDia)->format('d/m/Y') : '—' }}
                                    </span>
                                    <span class="tabular-nums text-subtext-color">
                                        {{ $txDia }} {{ $txDia === 1 ? 'venta' : 'ventas' }}
                                    </span>
                                    <span class="tabular-nums font-medium text-default-font">
                                        {{ \App\Support\Dinero::formato($totalDia, $moneda ?? null) }}
                                    </span>
                                </div>
                                <div class="h-1.5 w-full overflow-hidden rounded-pill bg-surface-high">
                                    <div class="h-full rounded-pill bg-brand-primary" style="width: {{ $pctDia }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </x-ui.card>

        {{-- 2. Ventas por categoría --}}
        <x-ui.card titulo="Ventas por categoría" subtitulo="Distribución por línea de producto">
            @if ($porCategoria->isEmpty())
                <x-ui.empty-state icono="tag" titulo="Sin ventas por categoría" descripcion="No hay detalle de productos vendidos en este periodo." />
            @else
                <div class="space-y-3">
                    @foreach ($porCategoria as $cat)
                        @php
                            $nombreCat = (string) data_get($cat, 'categoria', 'Sin categoría');
                            $unidadesCat = (int) data_get($cat, 'unidades', 0);
                            $totalCat = (int) data_get($cat, 'total_centimos', 0);
                            $pctCat = $totalCat > 0 ? max(4, (int) round(($totalCat / $maxCategoriaCentimos) * 100)) : 0;
                        @endphp
                        <div class="space-y-1.5 rounded-2xl bg-surface-low px-3.5 py-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="truncate text-body-bold font-body-bold text-default-font">{{ $nombreCat }}</span>
                                <span class="shrink-0 text-caption font-caption tabular-nums text-default-font">
                                    {{ \App\Support\Dinero::formato($totalCat, $moneda ?? null) }}
                                </span>
                            </div>
                            <div class="h-2.5 w-full overflow-hidden rounded-pill bg-surface-high">
                                <div class="h-full rounded-pill bg-brand-primary transition-all" style="width: {{ $pctCat }}%"></div>
                            </div>
                            <div class="flex items-center justify-between text-caption font-caption text-subtext-color tabular-nums">
                                <span>{{ $unidadesCat }} {{ $unidadesCat === 1 ? 'unidad' : 'unidades' }}</span>
                                <span>{{ $pctCat }}% del máximo</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.card>

        {{-- 3. Ventas por cajero --}}
        <x-ui.card titulo="Ventas por cajero" subtitulo="Rendimiento por integrante del equipo">
            @if (! empty($incluyeDetallados))
                @if ($porEmpleado->isEmpty())
                    <x-ui.empty-state icono="users" titulo="Sin ventas por cajero" descripcion="No se registraron cobros por personal en este rango." />
                @else
                    <div class="space-y-3">
                        @foreach ($porEmpleado as $emp)
                            @php
                                $nombreEmp = (string) data_get($emp, 'nombre', '—');
                                $txEmp = (int) data_get($emp, 'transacciones', 0);
                                $totalEmp = (int) data_get($emp, 'total_centimos', 0);
                                $pctEmp = $totalEmp > 0 ? max(4, (int) round(($totalEmp / $maxEmpleadoCentimos) * 100)) : 0;
                            @endphp
                            <div class="space-y-1.5 rounded-2xl bg-surface-low px-3.5 py-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="truncate text-body-bold font-body-bold text-default-font">{{ $nombreEmp }}</span>
                                    <span class="shrink-0 text-caption font-caption tabular-nums text-default-font">
                                        {{ \App\Support\Dinero::formato($totalEmp, $moneda ?? null) }}
                                    </span>
                                </div>
                                <div class="h-2.5 w-full overflow-hidden rounded-pill bg-surface-high">
                                    <div class="h-full rounded-pill bg-brand-primary transition-all" style="width: {{ $pctEmp }}%"></div>
                                </div>
                                <div class="flex items-center justify-between text-caption font-caption text-subtext-color tabular-nums">
                                    <span>{{ $txEmp }} {{ $txEmp === 1 ? 'transacción' : 'transacciones' }}</span>
                                    <span>{{ $pctEmp }}% del máximo</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            @else
                <x-ui.empty-state icono="star"
                                  titulo="Desglose disponible en Plus o Profesional"
                                  descripcion="El desglose de ventas por cajero requiere la función reportes_detallados incluida en los planes Plus y Profesional." />
            @endif
        </x-ui.card>
    </div>

    {{-- 2 tarjetas extra si $incluyeDetallados --}}
    @if (! empty($incluyeDetallados))
        <div class="grid w-full grid-cols-1 gap-6 lg:grid-cols-2">
            <x-ui.card titulo="Top productos" subtitulo="Artículos con mayor salida en el periodo">
                @if ($topProductos->isEmpty())
                    <x-ui.empty-state icono="box" titulo="Sin productos vendidos" descripcion="No hay detalle de productos en el rango seleccionado." />
                @else
                    <div class="space-y-2.5">
                        @foreach ($topProductos as $prod)
                            @php
                                $nombreProd = (string) data_get($prod, 'nombre', 'Producto');
                                $skuProd = (string) data_get($prod, 'sku', '');
                                $unidadesProd = (int) data_get($prod, 'unidades_vendidas', 0);
                                $totalProd = (int) data_get($prod, 'total_centimos', 0);
                                $pctProd = $unidadesProd > 0 ? max(4, (int) round(($unidadesProd / $maxProductoUnidades) * 100)) : 0;
                            @endphp
                            <div class="space-y-1.5 rounded-2xl bg-surface-low px-4 py-3">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="truncate text-body-bold font-body-bold text-default-font">{{ $nombreProd }}</p>
                                        @if ($skuProd !== '')
                                            <p class="font-mono text-caption text-subtext-color">{{ $skuProd }}</p>
                                        @endif
                                    </div>
                                    <div class="shrink-0 text-right tabular-nums">
                                        <p class="text-body-bold font-body-bold text-default-font">
                                            {{ \App\Support\Dinero::formato($totalProd, $moneda ?? null) }}
                                        </p>
                                        <p class="text-caption font-caption text-subtext-color">
                                            {{ $unidadesProd }} {{ $unidadesProd === 1 ? 'unidad' : 'unidades' }}
                                        </p>
                                    </div>
                                </div>
                                <div class="h-1.5 w-full overflow-hidden rounded-pill bg-surface-high">
                                    <div class="h-full rounded-pill bg-brand-primary" style="width: {{ $pctProd }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-ui.card>

            <x-ui.card titulo="Por punto de venta" subtitulo="Ingresos por caja o mostrador">
                @if ($porPuntoVenta->isEmpty())
                    <x-ui.empty-state icono="building" titulo="Sin ventas por punto de venta" descripcion="No se registraron ventas por punto de venta en este periodo." />
                @else
                    <div class="space-y-2.5">
                        @foreach ($porPuntoVenta as $pv)
                            @php
                                $nombrePv = (string) data_get($pv, 'nombre', 'Punto de venta');
                                $txPv = (int) data_get($pv, 'transacciones', 0);
                                $totalPv = (int) data_get($pv, 'total_centimos', 0);
                                $pctPv = $totalPv > 0 ? max(4, (int) round(($totalPv / $maxPuntoVentaCentimos) * 100)) : 0;
                            @endphp
                            <div class="space-y-1.5 rounded-2xl bg-surface-low px-4 py-3">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="truncate text-body-bold font-body-bold text-default-font">{{ $nombrePv }}</p>
                                        <p class="text-caption font-caption tabular-nums text-subtext-color">
                                            {{ $txPv }} {{ $txPv === 1 ? 'transacción' : 'transacciones' }}
                                        </p>
                                    </div>
                                    <span class="shrink-0 text-body-bold font-body-bold tabular-nums text-default-font">
                                        {{ \App\Support\Dinero::formato($totalPv, $moneda ?? null) }}
                                    </span>
                                </div>
                                <div class="h-1.5 w-full overflow-hidden rounded-pill bg-surface-high">
                                    <div class="h-full rounded-pill bg-brand-primary" style="width: {{ $pctPv }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-ui.card>
        </div>
    @endif

    {{-- Tabla detallada de ventas --}}
    <x-ui.table :headers="['Ticket', 'Fecha', 'Sede / Punto', 'Cliente', 'Cajero', 'Método(s)', 'Total']">
        @forelse ($ventas as $v)
            @php
                $metodosVenta = $v->pagos->pluck('metodo')->filter()->unique()->values();
            @endphp
            <tr @class(['fc-list-deferred' => $loop->index >= 10])>
                <td class="px-6 py-4 whitespace-nowrap">
                    <a href="{{ route('ventas.show', $v->id) }}" class="text-body-bold font-body-bold text-default-font hover:underline">
                        {{ $v->numero_ticket }} · Ticket #{{ $v->id }}
                    </a>
                </td>

                <td class="px-6 py-4 font-mono text-caption text-subtext-color whitespace-nowrap">
                    {{ \Illuminate\Support\Carbon::parse($v->vendido_en)->format('d/m/Y H:i') }}
                </td>

                <td class="px-6 py-4">
                    <span class="block text-body font-body text-default-font">{{ $v->sede?->nombre ?? '—' }}</span>
                    <span class="block text-caption font-caption text-subtext-color">{{ $v->puntoVenta?->nombre ?? '—' }}</span>
                </td>

                <td class="px-6 py-4 text-body font-body text-default-font">
                    {{ $v->socio?->nombre_completo ?? 'Público general' }}
                </td>

                <td class="px-6 py-4 text-caption font-caption text-subtext-color">
                    {{ $v->personal?->usuario?->nombre ?? '—' }}
                </td>

                <td class="px-6 py-4">
                    @if ($metodosVenta->isNotEmpty())
                        <div class="flex flex-wrap gap-1">
                            @foreach ($metodosVenta as $m)
                                <x-ui.badge tono="gris">{{ $m }}</x-ui.badge>
                            @endforeach
                        </div>
                    @else
                        <x-ui.badge tono="ambar">Pendiente</x-ui.badge>
                    @endif
                </td>

                <td class="px-6 py-4 whitespace-nowrap">
                    <x-ui.money :centimos="(int) $v->total_centimos" :moneda="$moneda ?? null" class="text-body-bold font-body-bold text-default-font" />
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="7" class="p-6">
                    <x-ui.empty-state icono="receipt"
                                      titulo="Sin ventas registradas"
                                      descripcion="No se encontraron ventas con los filtros seleccionados." />
                </td>
            </tr>
        @endforelse

        @if ($ventas->hasPages())
            <x-slot:pie>
                <x-ui.pagination :paginator="$ventas" />
            </x-slot:pie>
        @endif
    </x-ui.table>
@endsection
