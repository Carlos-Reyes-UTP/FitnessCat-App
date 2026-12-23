@extends('layouts.app')
@section('titulo', 'Cobros y pagos')

@php
    $cola = collect($membresiasPendientes->map(fn ($m) => [
        'documento' => 'membresia:'.$m->id,
        'tipo' => 'membresia',
        'nombre' => $m->socio?->nombre_completo ?? 'Socio',
        'detalle' => ($m->plan?->nombre ?? 'Membresía').' · Membresía #'.$m->id,
        'numero' => $m->socio?->numero_socio,
        'fecha' => $m->fin_exclusivo?->subDay()->format('d/m/Y'),
        'saldo' => $m->saldo_centimos,
        'permiso' => 'membresias.cobrar',
    ]))->concat($ventasPendientes->map(fn ($v) => [
        'documento' => 'venta:'.$v->id,
        'tipo' => 'venta',
        'nombre' => $v->socio?->nombre_completo ?? 'Público general',
        'detalle' => 'Venta #'.$v->id.' · '.($v->puntoVenta?->nombre ?? 'POS'),
        'numero' => $v->socio?->numero_socio,
        'fecha' => $v->vendido_en?->timezone('America/Lima')->format('d/m/Y H:i'),
        'saldo' => $v->total_centimos,
        'permiso' => 'ventas.cobrar',
    ]));
    $colaIndice = $cola->map(fn ($fila) => [
        'tipo' => $fila['tipo'],
        'texto' => $fila['nombre'].' '.$fila['numero'].' '.$fila['detalle'],
    ])->all();
    $turnosData = $turnosAbiertos->map(fn ($t) => [
        'id' => $t->id,
        'sede_id' => $t->sede_id,
        'label' => 'Turno #'.$t->id.' · '.($t->puntoVenta?->nombre ?? 'Caja'),
    ])->values()->all();
    $metodos = ['Efectivo', 'Yape', 'Plin', 'Tarjeta', 'Transferencia'];
    $numFiltros = count(array_filter(\Illuminate\Support\Arr::only($filtros, ['metodo', 'desde', 'hasta'])));
    $hayFiltros = $numFiltros || $filtros['buscar'] !== '';
@endphp

@section('encabezado')
    <header class="flex w-full flex-wrap items-center justify-between gap-3">
        <h1 class="text-headline-small font-headline-small text-default-font">Cobros y pagos</h1>
        @permiso('membresias.cobrar', 'ventas.cobrar')
            <x-ui.button variant="primary" @click="$dispatch('seleccionar-cobro', ''); $dispatch('abrir-modal', 'nuevo-pago')">
                <x-ui.icon name="plus" /> Cobro manual
            </x-ui.button>
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-ventas')

    @if ($cobrarInicial !== '' && $turnosAbiertos->isNotEmpty())
        <div x-data x-init="$nextTick(() => $dispatch('abrir-modal', 'nuevo-pago'))" class="hidden"></div>
    @endif

    @if ($cola->isEmpty())
        <p class="-my-2 flex items-center gap-1.5 text-caption text-subtext-color">
            <x-ui.icon name="check" /> Sin cobros pendientes
        </p>
    @else
        <section class="w-full overflow-hidden rounded-card bg-surface-lowest" aria-label="Cobros pendientes" x-data="colaCobros(@js($colaIndice))">
            <div class="flex flex-wrap items-center gap-3 px-4 pt-4 pb-1 md:px-5">
                <h2 class="mr-auto flex items-center gap-2 text-title-medium font-title-medium">
                    Por cobrar
                    <span class="inline-flex min-h-6 min-w-6 items-center justify-center rounded-pill bg-alert-text px-1.5 font-sans text-body font-semibold tabular-nums whitespace-nowrap text-alert-bg">
                        {{ $cola->count() }}
                        <span class="sr-only">{{ $cola->count() === 1 ? 'cobro pendiente' : 'cobros pendientes' }}</span>
                    </span>
                </h2>
                <div class="flex flex-wrap gap-1.5" role="group" aria-label="Filtrar pendientes">
                    @foreach (['todos' => 'Todos', 'membresia' => 'Membresías', 'venta' => 'Ventas'] as $tipo => $label)
                        <x-ui.chip-filtro @click="filtro = '{{ $tipo }}'"
                            ::aria-pressed="filtro === '{{ $tipo }}' ? 'true' : 'false'"
                            class="cursor-pointer border-transparent! hover:bg-surface-container aria-pressed:bg-surface-highest aria-pressed:font-medium">
                            {{ $label }}
                        </x-ui.chip-filtro>
                    @endforeach
                </div>
                <div class="w-full lg:max-w-xs">
                    <x-ui.input name="pendiente" type="search" x-model="q" autocomplete="off"
                                aria-label="Buscar socio, plan o venta pendiente" placeholder="Buscar socio, plan o venta…" />
                </div>
            </div>
            <ul aria-label="Documentos pendientes" tabindex="0" class="max-h-[25dvh] overflow-y-auto focus-visible:-outline-offset-2 md:max-h-[40dvh]">
                @foreach ($cola as $i => $fila)
                    <li x-show="coincide(items[{{ $i }}].tipo, items[{{ $i }}].texto)"
                        class="fc-transaction grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 px-4 py-3 hover:bg-surface-low md:px-5 lg:grid-cols-[minmax(0,1fr)_12rem_auto_12rem] lg:gap-x-6">
                        <div class="min-w-0">
                            <p class="wrap-anywhere font-medium">
                                {{ $fila['nombre'] }} @if ($fila['numero'])<span class="text-caption text-subtext-color">· {{ $fila['numero'] }}</span>@endif
                            </p>
                            <p class="wrap-anywhere text-caption text-subtext-color">{{ $fila['detalle'] }}</p>
                        </div>
                        <x-ui.money :centimos="$fila['saldo']" class="text-right font-sans tabular-nums text-body font-medium lg:col-start-3 lg:row-start-1" />
                        <span class="text-caption tabular-nums text-subtext-color lg:col-start-2 lg:row-start-1">
                            {{ $fila['tipo'] === 'venta' ? 'Venta' : 'Vence' }} {{ $fila['fecha'] ?? 'Sin fecha' }}
                        </span>
                        @permiso($fila['permiso'])
                            <x-ui.button variant="secondary" class="justify-self-end px-3! py-1.5! lg:col-start-4 lg:row-start-1"
                                         aria-label="Cobrar {{ $fila['detalle'] }} de {{ $fila['nombre'] }}"
                                         @click="$dispatch('seleccionar-cobro', '{{ $fila['documento'] }}'); $dispatch('abrir-modal', 'nuevo-pago')">
                                Cobrar
                            </x-ui.button>
                        @endpermiso
                    </li>
                @endforeach
            </ul>
            <div x-cloak x-show="visiblesCount === 0" class="px-4 py-3 text-center text-subtext-color">
                <span role="status">Sin coincidencias.</span>
                <x-ui.button variant="ghost" @click="limpiar()">Limpiar filtro</x-ui.button>
            </div>
        </section>
    @endif

    <section id="historial" aria-labelledby="titulo-historial" class="w-full scroll-mt-4 overflow-hidden rounded-card bg-surface-lowest">
        <div class="flex flex-wrap items-center justify-between gap-x-1 gap-y-1 px-4 pt-3 md:px-5">
            <h2 id="titulo-historial" class="text-body font-medium md:text-title-medium">Historial de cobros</h2>
            @permiso('ventas.anular', 'ventas.cobrar', 'membresias.cobrar', 'ingresos.ver')
                @funcion('pagos')
                    <a href="{{ route('devoluciones.index') }}" class="ml-auto inline-flex min-h-8 items-center gap-1 text-caption font-medium text-subtext-color underline-offset-4 hover:text-default-font hover:underline">
                        Historial de devoluciones <x-ui.icon name="arrow_right" />
                    </a>
                @endfuncion
            @endpermiso
        </div>
        <form method="GET" action="{{ route('pagos.index') }}#historial" role="search" aria-label="Historial de cobros"
              class="flex items-start gap-2 px-4 pb-1 pt-2 md:px-5">
            <div class="relative min-w-0 flex-1">
                <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-subtext-color" />
                <x-ui.input name="buscar" type="search" aria-label="Buscar en el historial de cobros" :value="$filtros['buscar']"
                            class="py-2! pl-10! rounded-pill!" maxlength="100" placeholder="Buscar cobros…" enterkeyhint="search"
                            autocomplete="off" @keydown.enter.prevent="$el.form.requestSubmit()"
                            @input="if (!$el.value && $el.defaultValue) $el.form.requestSubmit()" />
            </div>
            <x-ui.button variant="ghost" popovertarget="filtros-cobros" class="min-h-9.5 shrink-0 px-4! py-2!">
                Filtros
                @if ($numFiltros)
                    <span class="rounded-pill bg-surface-highest px-1.5 text-caption tabular-nums whitespace-nowrap">{{ $numFiltros }}</span>
                @endif
            </x-ui.button>
            <div id="filtros-cobros" popover="auto" role="group" aria-label="Filtros del historial"
                 @change="$el.closest('form').requestSubmit()"
                 class="fc-filter-panel space-y-3 rounded-card border-0 bg-surface-lowest p-4 text-default-font">
                <x-ui.select id="historial-metodo" name="metodo" label="Método" aria-label="Método de pago" placeholder="Todos"
                             :options="array_combine($metodos, $metodos)" :value="$filtros['metodo']" />
                <x-ui.input name="desde" type="date" label="Desde" aria-label="Desde" :value="$filtros['desde']" />
                <x-ui.input name="hasta" type="date" label="Hasta" aria-label="Hasta" :value="$filtros['hasta']" />
                @if ($hayFiltros)
                    <a class="inline-block text-body font-medium underline underline-offset-4" href="{{ route('pagos.index') }}#historial">Limpiar filtros</a>
                @endif
            </div>
        </form>
        <ul x-data="{ abierta: null }">
            @forelse ($pagos as $p)
                @php
                    $saldoPago = $p->saldoCentimos();
                    $cliente = $p->membresia?->socio?->nombre_completo ?? $p->venta?->socio?->nombre_completo ?? 'Público general';
                    $titulo = $p->membresia ? $cliente : 'Venta #'.$p->venta_id.($p->venta?->socio ? ' · '.$cliente : '');
                    $detalle = $p->membresia ? ($p->membresia->plan?->nombre ?? 'Membresía') : ($p->venta?->puntoVenta?->nombre ?? 'POS');
                    $fecha = $p->pagado_en->timezone('America/Lima');
                    $devuelto = $p->importe_centimos - $saldoPago;
                    $devolucion = [
                        'pago_id' => $p->id,
                        'sede_id' => $p->sede_id,
                        'titulo' => $titulo.' · '.$detalle,
                        'metodo' => $p->metodo,
                        'saldo_centimos' => $saldoPago,
                    ];
                @endphp
                <li x-data="{ pagoId: '{{ $p->id }}' }">
                    <button type="button" id="pago-{{ $p->id }}-boton"
                            aria-controls="pago-{{ $p->id }}-detalle" :aria-expanded="abierta === pagoId"
                            @click="abierta = abierta === pagoId ? null : pagoId"
                            class="flex w-full cursor-pointer items-center gap-3 px-4 py-3 text-left transition-colors duration-200 hover:bg-surface-container/60 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-primary motion-reduce:transition-none md:px-5">
                        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span class="truncate text-body font-medium text-default-font">{{ $titulo }}</span>
                            <span class="flex min-w-0 gap-1 text-caption whitespace-nowrap text-subtext-color">
                                <span class="truncate" title="{{ $detalle }}">{{ $detalle }}</span>
                                <span class="max-w-full truncate">· {{ $p->metodo }} · {{ $fecha->format('H:i') }}</span>
                            </span>
                        </span>
                        <span class="flex shrink-0 flex-col items-end gap-0.5">
                            <x-ui.money :centimos="$p->importe_centimos" class="font-sans tabular-nums text-body font-medium text-default-font" />
                            @if ($saldoPago === 0)
                                <span class="text-caption text-subtext-color">Anulado</span>
                            @elseif ($devuelto > 0)
                                <span class="font-sans tabular-nums text-caption font-medium whitespace-nowrap text-alert-text">Neto {{ \App\Support\Dinero::formato($saldoPago) }}</span>
                            @endif
                        </span>
                        <span aria-hidden="true"
                              class="fc-chevron text-subtext-color transition-transform duration-200 ease-[var(--fc-spring)] motion-reduce:transition-none"
                              :class="{ 'rotate-180': abierta === pagoId }"></span>
                    </button>

                    <div id="pago-{{ $p->id }}-detalle" x-cloak :inert="abierta !== pagoId"
                         class="grid transition-[grid-template-rows,opacity] duration-200 ease-[var(--fc-spring)] motion-reduce:transition-none"
                         :class="abierta === pagoId ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0'">
                        <div class="min-h-0 overflow-hidden">
                            <div class="grid items-center gap-x-6 gap-y-3 px-4 pb-4 pt-1 font-sans text-caption text-subtext-color md:px-5 lg:grid-cols-[minmax(0,1fr)_auto_auto]">
                                <div class="min-w-0 space-y-1">
                                    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1 tabular-nums">
                                        <span>Pago #{{ $p->id }}</span>
                                        <span>Turno #{{ $p->turno_caja_id }}</span>
                                        <time datetime="{{ $fecha->toIso8601String() }}">{{ $fecha->format('d/m/Y H:i') }}</time>
                                    </div>
                                    @if ($p->referencia)
                                        <p class="wrap-anywhere">Referencia · {{ $p->referencia }}</p>
                                    @endif
                                    @foreach ($p->devoluciones as $reembolso)
                                        <p class="wrap-anywhere">
                                            Motivo · {{ $reembolso->motivo }}
                                            @if ($reembolso->referencia) · {{ $reembolso->referencia }} @endif
                                        </p>
                                    @endforeach
                                </div>
                                @if ($devuelto > 0)
                                    <dl class="flex flex-wrap justify-between gap-x-5 gap-y-2">
                                        @foreach (['Cobrado' => $p->importe_centimos, 'Devuelto' => $devuelto, 'Neto' => $saldoPago] as $concepto => $monto)
                                            <div class="space-y-0.5">
                                                <dt>{{ $concepto }}</dt>
                                                <dd><x-ui.money :centimos="$monto" class="font-sans tabular-nums text-body font-medium text-default-font" /></dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                @endif
                                <div class="flex flex-wrap items-center justify-between gap-4 lg:col-start-3 lg:justify-end">
                                    <a href="{{ $p->membresia ? route('socios.show', $p->membresia->socio_id) : route('ventas.show', $p->venta_id) }}"
                                       class="font-medium text-default-font underline-offset-4 hover:underline">
                                        {{ $p->membresia ? 'Ver socio' : 'Ver venta' }}
                                    </a>
                                    @permiso('ventas.anular')
                                        @if ($saldoPago > 0)
                                            <x-ui.button variant="secondary" class="px-4! py-2!" aria-label="Devolver pago #{{ $p->id }}"
                                                         data-pago="{{ json_encode($devolucion) }}"
                                                         @click="$dispatch('preparar-devolucion', JSON.parse($el.dataset.pago)); $dispatch('abrir-modal', 'devolver-pago')">
                                                Devolver
                                            </x-ui.button>
                                        @endif
                                    @endpermiso
                                </div>
                            </div>
                        </div>
                    </div>
                </li>
            @empty
                <li class="p-5 text-center text-subtext-color">{{ $hayFiltros ? 'Ningún cobro coincide con los filtros.' : 'Sin pagos registrados' }}</li>
            @endforelse
        </ul>
        @if ($pagos->hasPages())
            <div class="px-4 py-3"><x-ui.pagination :paginator="$pagos" /></div>
        @endif
    </section>
@endsection

@permiso('membresias.cobrar', 'ventas.cobrar')
    @push('modales')
        @php
            $subtituloCobro = $turnosAbiertos->count() === 1
                ? 'Turno #'.$turnosAbiertos->first()->id.', '.$turnosAbiertos->first()->puntoVenta?->nombre
                : null;
        @endphp
        <x-ui.modal id="nuevo-pago" titulo="Registrar cobro" :subtitulo="$subtituloCobro" :autoFocusClose="false" maxWidth="max-w-[460px]">
            @if ($turnosAbiertos->isEmpty())
                <x-ui.empty-state icono="warning" titulo="Sin turno abierto" descripcion="Abre un turno de caja antes de registrar un cobro.">
                    <x-slot:accion>
                        <x-ui.button :href="route('caja.index')">Ir a Caja</x-ui.button>
                    </x-slot:accion>
                </x-ui.empty-state>
            @elseif ($membresiasPendientes->isEmpty() && $ventasPendientes->isEmpty())
                <x-ui.empty-state icono="check" titulo="Sin cobros pendientes" descripcion="Todas las membresías y ventas registradas están al día.">
                    <x-slot:accion>
                        <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-pago')">Cerrar</x-ui.button>
                    </x-slot:accion>
                </x-ui.empty-state>
            @else
                <form x-data="mediosPago"
                      x-init="turnos = @js($turnosData); $nextTick(() => sincronizarDocumento($refs.selectDocumento))"
                      @seleccionar-cobro.window="seleccionarPorValor($refs.selectDocumento, $event.detail)"
                      method="POST"
                      action="{{ route('pagos.store') }}"
                      class="space-y-4">
                    @csrf
                    <x-ui.idempotency />
                    @if (! empty($volver))
                        <input type="hidden" name="volver" value="{{ $volver }}">
                    @endif

                    <x-ui.select id="pago-documento" x-ref="selectDocumento" name="documento" @change="seleccionarPorValor($el, $el.value)" label="Pendiente" required>
                        @if ($membresiasPendientes->isNotEmpty())
                            <optgroup label="Membresías">
                                @foreach ($membresiasPendientes as $m)
                                    <option data-sede="{{ $m->sede_id }}" data-total="{{ $m->saldo_centimos }}"
                                            value="membresia:{{ $m->id }}"
                                            @selected((string) old('documento', $cobrarInicial) === 'membresia:'.$m->id)>
                                        Membresía #{{ $m->id }} · {{ $m->socio?->nombre_completo }}, {{ $m->plan?->nombre ?? 'Membresía' }} ({{ \App\Support\Dinero::formato((int) $m->saldo_centimos) }})
                                    </option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if ($ventasPendientes->isNotEmpty())
                            <optgroup label="Ventas">
                                @foreach ($ventasPendientes as $v)
                                    <option data-sede="{{ $v->sede_id }}" data-total="{{ $v->total_centimos }}"
                                            value="venta:{{ $v->id }}"
                                            @selected((string) old('documento', $cobrarInicial) === 'venta:'.$v->id)>
                                        Venta #{{ $v->id }} · {{ $v->socio?->nombre_completo ?? 'Público general' }}, {{ $v->puntoVenta?->nombre }} ({{ \App\Support\Dinero::formato((int) $v->total_centimos) }})
                                    </option>
                                @endforeach
                            </optgroup>
                        @endif
                    </x-ui.select>

                    @if ($turnoUnicoId)
                        <input type="hidden" name="turno_caja_id" value="{{ $turnoUnicoId }}">
                    @else
                        <div x-show="turnosSede.length > 0">
                            <x-ui.select id="pago-turno" name="turno_caja_id" label="Turno de caja" x-model="turnoCajaId" required>
                                <template x-for="t in turnosSede" :key="t.id">
                                    <option :value="String(t.id)" :selected="String(t.id) === turnoCajaId" x-text="t.label"></option>
                                </template>
                            </x-ui.select>
                        </div>
                    @endif
                    <p x-cloak x-show="sedeId && !turnosSede.length" role="status" class="text-alert-text">
                        Sin turno abierto en esta sede. <a class="underline" href="{{ route('caja.index') }}">Ir a Caja</a>
                    </p>

                    <div class="py-1">
                        <div class="flex items-baseline justify-between gap-3">
                            <span class="text-caption font-caption text-subtext-color">Monto a cobrar</span>
                            <x-ui.button variant="ghost" x-cloak x-show="membresia"
                                         @click="activarParcial(!parcial); if (parcial) $nextTick(() => $refs.inputAbono.focus())">
                                <span x-text="parcial ? 'Usar total' : 'Pagar parcial'"></span>
                            </x-ui.button>
                        </div>

                        <div x-show="!parcial" class="mt-1 flex flex-wrap items-baseline justify-between gap-3">
                            <span class="text-kpi-value font-kpi-value tabular-nums whitespace-nowrap text-default-font" x-text="fmt(documentoTotal)">S/ 0.00</span>
                            <span class="text-caption font-caption text-subtext-color" x-show="documentoTotal" x-text="membresia ? 'Saldo completo' : 'Monto completo'"></span>
                        </div>

                        <fieldset x-cloak x-show="membresia" :disabled="!membresia">
                            <legend class="sr-only">Importe del abono</legend>
                            <input type="hidden" name="importe_centimos" :value="importeCobro">

                            <div class="fc-collapse" :data-open="parcial ? 'true' : 'false'" :inert="!parcial">
                                <div class="fc-collapse-inner">
                                    <div class="mt-1 space-y-2 p-1">
                                        <div class="flex items-center gap-2">
                                            <x-ui.input id="pago-abono" name="abono_visual" aria-label="Monto a abonar en soles"
                                                        x-ref="inputAbono" x-model="abono" ::disabled="!parcial" inputmode="decimal"
                                                        enterkeyhint="done" autocomplete="off" pattern="[0-9]{1,12}([.,][0-9]{1,2})?"
                                                        class="tabular-nums" placeholder="S/ 0.00" />
                                            <x-ui.button variant="secondary" @click="aplicarPorcentaje(50)" class="tabular-nums whitespace-nowrap">
                                                50%
                                            </x-ui.button>
                                        </div>

                                        <p class="text-caption tabular-nums"
                                           aria-live="polite"
                                           :class="abono === '' ? 'text-subtext-color' : (importeCobro <= 0 || importeCobro > documentoTotal ? 'text-error-text font-body-bold' : (importeCobro < documentoTotal ? 'text-alert-text font-body-bold' : 'text-success-text font-body-bold'))"
                                           x-text="abono === ''
                                               ? 'Saldo disponible: ' + fmt(documentoTotal)
                                               : (importeCobro <= 0 || importeCobro > documentoTotal
                                                   ? 'Ingresa un monto entre S/ 0.01 y ' + fmt(documentoTotal) + '.'
                                                   : (importeCobro < documentoTotal
                                                       ? 'Quedará pendiente: ' + fmt(documentoTotal - importeCobro)
                                                       : 'Cubre el total pendiente'))"></p>
                                    </div>
                                </div>
                            </div>
                        </fieldset>
                    </div>

                    @include('partials.medios-pago', ['importe' => 'importeCobro', 'prefijo' => 'pago'])

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                        <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-pago')">Cancelar</x-ui.button>
                        <x-ui.button type="submit" data-submit-lock ::disabled="!turnoCajaId || importeCobro <= 0 || importeCobro > documentoTotal || !!aviso(importeCobro)">
                            <span x-text="importeCobro > 0 && importeCobro <= documentoTotal
                                ? (parcial && importeCobro < documentoTotal ? 'Abonar ' + fmt(importeCobro) : 'Cobrar ' + fmt(importeCobro))
                                : 'Registrar cobro'">Registrar cobro</span>
                        </x-ui.button>
                    </div>
                </form>
            @endif
        </x-ui.modal>
    @endpush
@endpermiso

@permiso('ventas.anular')
    @push('modales')
        <x-ui.modal id="devolver-pago" titulo="Devolver pago" subtitulo="Registra una devolución total o parcial" :autoFocusClose="false" maxWidth="max-w-[460px]">
            <div x-data="modalDevolucion(@js(['turnos' => $turnosData]))"
                 @preparar-devolucion.window="preparar($event.detail)">
                <template x-if="turnosSede.length === 0">
                    <x-ui.empty-state icono="warning" titulo="Sin turno abierto en esta sede" descripcion="Abre un turno de caja en la sede del pago para registrar la devolución.">
                        <x-slot:accion>
                            <x-ui.button :href="route('caja.index')">Ir a Caja</x-ui.button>
                        </x-slot:accion>
                    </x-ui.empty-state>
                </template>

                <template x-if="turnosSede.length > 0">
                    <form method="POST" action="{{ route('devoluciones.store') }}" class="space-y-4">
                        @csrf
                        <x-ui.idempotency />
                        <input type="hidden" name="pago_id" :value="pagoId">

                        <div class="wrap-anywhere rounded-control bg-surface-low px-4 py-3 text-caption">
                            <p class="font-body-bold text-default-font" x-text="'Pago #' + pagoId + ' · ' + titulo"></p>
                            <p class="mt-0.5 tabular-nums text-subtext-color" x-text="metodo + ' · Saldo disponible: ' + fmt(saldoCentimos)"></p>
                        </div>

                        @if ($turnoUnicoId)
                            <input type="hidden" name="turno_caja_id" value="{{ $turnoUnicoId }}">
                            <p class="text-caption text-subtext-color">{{ $turnosData[0]['label'] }}</p>
                        @else
                            <x-ui.select id="devolver-turno" name="turno_caja_id" label="Turno de caja" x-model="turnoCajaId" required>
                                <template x-for="t in turnosSede" :key="t.id">
                                    <option :value="String(t.id)" :selected="String(t.id) === turnoCajaId" x-text="t.label"></option>
                                </template>
                            </x-ui.select>
                        @endif

                        <x-ui.input id="devolver-importe" name="importe" label="Importe a devolver (S/)" x-model="importe" @input="$el.value = $el.value.replace(',', '.')"
                                    inputmode="decimal" placeholder="Saldo completo" class="tabular-nums"
                                    hint="Déjalo vacío para devolver todo el saldo por el medio original." />
                        <p x-show="avisoImporte" x-text="avisoImporte" aria-live="polite" class="text-caption text-error-text"></p>
                        <x-ui.input id="devolver-referencia" name="referencia" label="Referencia de devolución (opcional)"
                                    x-model="referencia" maxlength="100" placeholder="N.º de operación" />
                        <x-ui.input id="devolver-motivo" name="motivo" label="Motivo" x-model="motivo" required
                                    maxlength="255" placeholder="Ej. Cambio de plan" />

                        <div class="flex flex-wrap items-center justify-end gap-2 pt-2">
                            <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'devolver-pago')">Cancelar</x-ui.button>
                            <x-ui.button type="submit" variant="danger" data-submit-lock ::disabled="!puedeEnviar">Confirmar devolución</x-ui.button>
                        </div>
                    </form>
                </template>
            </div>
        </x-ui.modal>
    @endpush
@endpermiso
