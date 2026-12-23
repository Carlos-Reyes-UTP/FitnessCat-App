@extends('layouts.app')
@section('titulo', 'Cobros y pagos')

@php
    $totalMembresias = $membresiasPendientes->count();
    $totalVentas = $ventasPendientes->count();
    $totalPendientes = $totalMembresias + $totalVentas;

    $colaIndice = collect()
        ->merge($membresiasPendientes->map(fn ($m): array => [
            'documento' => 'membresia:'.$m->id,
            'tipo' => 'membresia',
            'texto' => trim(($m->socio?->nombre_completo ?? '').' '.($m->socio?->numero_socio ?? '').' '.($m->plan?->nombre ?? 'Membresía')),
        ]))
        ->merge($ventasPendientes->map(fn ($v): array => [
            'documento' => 'venta:'.$v->id,
            'tipo' => 'venta',
            'texto' => trim('Venta #'.$v->id.' '.($v->puntoVenta?->nombre ?? '').' '.($v->socio?->nombre_completo ?? '')),
        ]))
        ->values()
        ->all();

    $turnosData = $turnosAbiertos->map(fn ($t): array => [
        'id' => (int) $t->id,
        'sede_id' => (int) $t->sede_id,
        'label' => 'Turno #'.$t->id.' · '.($t->puntoVenta?->nombre ?? 'Caja'),
    ])->values()->all();
@endphp

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Gestión · Caja y cobros</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Cobros y pagos</h1>
        </div>
        @permiso('membresias.cobrar', 'ventas.cobrar')
            <x-ui.button :variant="$totalPendientes > 0 ? 'outlined' : 'primary'" @click="$dispatch('abrir-modal', 'nuevo-pago')">
                Cobro manual
            </x-ui.button>
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-ventas')

    @if (! empty($cobrarInicial) && $turnosAbiertos->isNotEmpty())
        <div x-data x-init="$nextTick(() => $dispatch('abrir-modal', 'nuevo-pago'))" class="hidden"></div>
    @endif

    {{-- Nivel 1: Cola accionable "Por cobrar" --}}
    @if ($totalPendientes === 0)
        <div class="flex w-full items-center justify-between gap-3 rounded-card bg-surface-lowest px-5 py-3.5 text-caption font-caption text-subtext-color dark:border dark:border-solid dark:border-surface-high">
            <div class="flex items-center gap-2.5">
                <span class="grid size-7 shrink-0 place-items-center rounded-pill bg-success-bg text-success-text">
                    <x-ui.icon name="check" class="text-[16px]" />
                </span>
                <span><strong class="font-body-bold text-default-font">Sin cobros pendientes</strong> · Todas las membresías y ventas están al día.</span>
            </div>
        </div>
    @else
        <section aria-label="Cobros pendientes"
                 x-data="colaCobros(@js($colaIndice))"
                 class="w-full space-y-3 rounded-card bg-surface-lowest p-4 dark:border dark:border-solid dark:border-surface-high sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <h2 class="text-title-medium font-title-medium text-default-font">Por cobrar</h2>
                    <span class="rounded-pill bg-alert-bg px-2.5 py-0.5 text-caption font-body-bold tabular-nums text-alert-text">
                        {{ $totalPendientes }}
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filtrar pendientes">
                    <button type="button"
                            @click="filtro = 'todos'"
                            :aria-pressed="filtro === 'todos' ? 'true' : 'false'"
                            :class="filtro === 'todos' ? 'bg-brand-primary font-body-bold text-on-brand-primary' : 'bg-surface-low font-caption text-subtext-color hover:bg-surface-container hover:text-default-font'"
                            class="cursor-pointer rounded-pill px-3 py-1.5 text-caption tabular-nums transition active:scale-[0.98]">
                        Todos ({{ $totalPendientes }})
                    </button>
                    <button type="button"
                            @click="filtro = 'membresia'"
                            :aria-pressed="filtro === 'membresia' ? 'true' : 'false'"
                            :class="filtro === 'membresia' ? 'bg-brand-primary font-body-bold text-on-brand-primary' : 'bg-surface-low font-caption text-subtext-color hover:bg-surface-container hover:text-default-font'"
                            class="cursor-pointer rounded-pill px-3 py-1.5 text-caption tabular-nums transition active:scale-[0.98]">
                        Membresías ({{ $totalMembresias }})
                    </button>
                    <button type="button"
                            @click="filtro = 'venta'"
                            :aria-pressed="filtro === 'venta' ? 'true' : 'false'"
                            :class="filtro === 'venta' ? 'bg-brand-primary font-body-bold text-on-brand-primary' : 'bg-surface-low font-caption text-subtext-color hover:bg-surface-container hover:text-default-font'"
                            class="cursor-pointer rounded-pill px-3 py-1.5 text-caption tabular-nums transition active:scale-[0.98]">
                        Ventas ({{ $totalVentas }})
                    </button>
                </div>
            </div>

            <div class="relative">
                <x-ui.icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-[17px] text-subtext-color" />
                <input type="search"
                       x-model="q"
                       aria-label="Buscar socio o venta pendiente"
                       placeholder="Buscar socio, plan o venta pendiente..."
                       class="fc-control-sm w-full rounded-control-sm py-2 pl-10 pr-4 text-caption font-caption text-default-font outline-none">
            </div>

            <div class="space-y-1.5">
                @foreach ($membresiasPendientes as $m)
                    @php
                        $textoM = trim(($m->socio?->nombre_completo ?? '').' '.($m->socio?->numero_socio ?? '').' '.($m->plan?->nombre ?? 'Membresía'));
                        $venceM = $m->fin_exclusivo ? \Illuminate\Support\Carbon::parse($m->fin_exclusivo)->subDay()->format('d/m/Y') : null;
                    @endphp
                    <article x-show="coincide('membresia', @js($textoM))"
                             class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3">
                        <div class="min-w-0">
                            <p class="truncate text-body-bold font-body-bold text-default-font">
                                {{ $m->socio?->nombre_completo }} · {{ $m->plan?->nombre ?? 'Membresía' }}
                            </p>
                            <p class="text-caption font-caption text-subtext-color">
                                Membresía @if ($m->socio?->numero_socio) · N° {{ $m->socio->numero_socio }} @endif @if ($venceM) · Vigente hasta {{ $venceM }} @endif
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-3">
                            <x-ui.money :centimos="(int) $m->saldo_centimos" class="text-body-bold font-body-bold tabular-nums text-default-font" />
                            @permiso('membresias.cobrar')
                                <x-ui.button type="button"
                                             @click="$dispatch('seleccionar-cobro', 'membresia:{{ $m->id }}'); $dispatch('abrir-modal', 'nuevo-pago')"
                                             class="px-4 py-1.5 text-caption active:scale-[0.98]">
                                    Cobrar
                                </x-ui.button>
                            @endpermiso
                        </div>
                    </article>
                @endforeach

                @foreach ($ventasPendientes as $v)
                    @php
                        $textoV = trim('Venta #'.$v->id.' '.($v->puntoVenta?->nombre ?? '').' '.($v->socio?->nombre_completo ?? ''));
                        $horaV = $v->vendido_en ? \Illuminate\Support\Carbon::parse($v->vendido_en)->timezone('America/Lima')->format('d/m H:i') : null;
                    @endphp
                    <article x-show="coincide('venta', @js($textoV))"
                             class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3">
                        <div class="min-w-0">
                            <p class="truncate text-body-bold font-body-bold text-default-font">
                                Venta #{{ $v->id }} · {{ $v->puntoVenta?->nombre ?? 'POS' }}
                            </p>
                            <p class="text-caption font-caption text-subtext-color">
                                {{ $v->socio?->nombre_completo ?? 'Público general' }} @if ($horaV) · {{ $horaV }} @endif
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-3">
                            <x-ui.money :centimos="(int) $v->total_centimos" class="text-body-bold font-body-bold tabular-nums text-default-font" />
                            @permiso('ventas.cobrar')
                                <x-ui.button type="button"
                                             @click="$dispatch('seleccionar-cobro', 'venta:{{ $v->id }}'); $dispatch('abrir-modal', 'nuevo-pago')"
                                             class="px-4 py-1.5 text-caption active:scale-[0.98]">
                                    Cobrar
                                </x-ui.button>
                            @endpermiso
                        </div>
                    </article>
                @endforeach
            </div>

            <div x-cloak x-show="visiblesCount === 0" class="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-surface-low px-4 py-3 text-caption text-subtext-color">
                <span>No hay cobros pendientes que coincidan con el filtro actual.</span>
                <button type="button" @click="limpiar()" class="cursor-pointer rounded-pill bg-surface-lowest px-3 py-1 font-body-bold text-default-font transition hover:bg-surface-container">
                    Limpiar filtro
                </button>
            </div>
        </section>
    @endif

    {{-- Nivel 2: Historial de cobros + Devolución inline --}}
    <div class="w-full rounded-card bg-surface-lowest px-4 py-3 dark:border dark:border-solid dark:border-surface-high">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <form method="GET" action="{{ route('pagos.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="date" name="fecha" value="{{ $filtros['fecha'] }}" aria-label="Filtrar por fecha" onchange="this.form.submit()"
                       class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                <select name="metodo" aria-label="Filtrar por método de pago" onchange="this.form.submit()"
                        class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                    <option value="">Todos los métodos</option>
                    @foreach (['Efectivo', 'Yape', 'Plin', 'Tarjeta', 'Transferencia'] as $met)
                        <option value="{{ $met }}" @selected($filtros['metodo'] === $met)>{{ $met }}</option>
                    @endforeach
                </select>
                @if ($filtros['fecha'] !== '' || $filtros['metodo'] !== '')
                    <a href="{{ route('pagos.index') }}"
                       class="rounded-pill px-3 py-1.5 text-caption font-caption text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                        Limpiar ×
                    </a>
                @endif
            </form>

            @permiso('ventas.anular', 'ventas.cobrar', 'membresias.cobrar', 'ingresos.ver')
                @funcion('pagos')
                    @if (Route::has('devoluciones.index'))
                        <a href="{{ route('devoluciones.index') }}"
                           class="inline-flex items-center gap-1.5 rounded-pill px-3 py-1.5 text-caption font-caption text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                            <x-ui.icon name="receipt" class="text-[16px]" />
                            <span>Historial de devoluciones</span>
                        </a>
                    @endif
                @endfuncion
            @endpermiso
        </div>
    </div>

    <section aria-label="Historial de cobros" class="w-full space-y-2 rounded-card bg-surface-lowest p-4 dark:border dark:border-solid dark:border-surface-high">
        <div class="flex items-center justify-between px-1 pb-1">
            <h2 class="text-title-medium font-title-medium text-default-font">Historial de cobros</h2>
            <span class="text-caption font-caption tabular-nums text-subtext-color">{{ $pagos->total() }} {{ $pagos->total() === 1 ? 'registro' : 'registros' }}</span>
        </div>

        @forelse ($pagos as $p)
            @php
                $saldoPago = $p->saldoCentimos();
                $tituloPago = $p->membresia
                    ? ($p->membresia->socio?->nombre_completo ?? 'Socio').' · '.($p->membresia->plan?->nombre ?? 'Membresía')
                    : ($p->venta ? 'Venta #'.$p->venta_id : 'Pago #'.$p->id);
            @endphp
            <article @class(['flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3', 'fc-list-deferred' => $loop->index >= 8])>
                <div class="min-w-0">
                    <p class="text-body-bold font-body-bold text-default-font">
                        @if ($p->membresia)
                            Membresía ·
                            <a href="{{ route('socios.show', $p->membresia->socio_id) }}" class="hover:underline">{{ $p->membresia->socio?->nombre_completo }}</a>
                            ({{ $p->membresia->plan?->nombre }})
                        @elseif ($p->venta)
                            <a href="{{ route('ventas.show', $p->venta_id) }}" class="hover:underline">Venta #{{ $p->venta_id }}</a>
                            · {{ $p->venta->puntoVenta?->nombre }}
                        @else
                            Pago #{{ $p->id }}
                        @endif
                    </p>
                    <p class="text-caption font-caption text-subtext-color">
                        {{ $p->metodo }} @if ($p->referencia) · Ref. {{ $p->referencia }} @endif · Turno #{{ $p->turno_caja_id }} · {{ \Illuminate\Support\Carbon::parse($p->pagado_en)->timezone('America/Lima')->format('d/m/Y H:i') }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <x-ui.money :centimos="(int) $p->importe_centimos" class="text-body-bold font-body-bold tabular-nums text-default-font" />
                    @if ($saldoPago > 0 && $saldoPago < $p->importe_centimos)
                        <x-ui.badge tono="ambar">Neto {{ \App\Support\Dinero::formato($saldoPago) }}</x-ui.badge>
                    @elseif ($saldoPago === 0)
                        <x-ui.badge tono="rojo">Devuelto</x-ui.badge>
                    @else
                        <x-ui.badge tono="verde">Cobrado</x-ui.badge>
                    @endif

                    @if ($saldoPago > 0)
                        @permiso('ventas.anular')
                            <button type="button"
                                    aria-label="Devolver pago #{{ $p->id }}"
                                    @click="$dispatch('preparar-devolucion', @js([
                                        'pago_id' => $p->id,
                                        'sede_id' => $p->sede_id,
                                        'titulo' => $tituloPago,
                                        'metodo' => $p->metodo,
                                        'saldo_centimos' => $saldoPago,
                                    ])); $dispatch('abrir-modal', 'devolver-pago')"
                                    class="cursor-pointer rounded-pill border border-solid border-surface-high bg-surface-lowest px-3 py-1 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98]">
                                Devolver
                            </button>
                        @endpermiso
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
                      x-init="$nextTick(() => sincronizarDocumento($refs.selectDocumento))"
                      @seleccionar-cobro.window="seleccionarPorValor($refs.selectDocumento, $event.detail)"
                      method="POST"
                      action="{{ route('pagos.store') }}"
                      class="space-y-4">
                    @csrf
                    <x-ui.idempotency />
                    @if (! empty($volver))
                        <input type="hidden" name="volver" value="{{ $volver }}">
                    @endif

                    @if ($turnosAbiertos->count() === 1)
                        <input type="hidden" name="turno_caja_id" value="{{ $turnoUnicoId }}">
                    @else
                        <x-ui.select id="pago-turno" name="turno_caja_id" label="Turno de caja" required>
                            @foreach ($turnosAbiertos as $t)
                                <option value="{{ $t->id }}" @selected((string) old('turno_caja_id') === (string) $t->id)>Turno #{{ $t->id }}, {{ $t->puntoVenta?->nombre }}</option>
                            @endforeach
                        </x-ui.select>
                    @endif

                    <x-ui.select id="pago-documento" x-ref="selectDocumento" name="documento" autofocus @change="seleccionarDocumento($event.target.selectedOptions[0])" label="Pendiente" required>
                        @if ($membresiasPendientes->isNotEmpty())
                            <optgroup label="Membresías">
                                @foreach ($membresiasPendientes as $m)
                                    <option data-total="{{ $m->saldo_centimos }}"
                                            value="membresia:{{ $m->id }}"
                                            @selected((string) old('documento', $cobrarInicial) === 'membresia:'.$m->id)>
                                        {{ $m->socio?->nombre_completo }}, {{ $m->plan?->nombre ?? 'Membresía' }} ({{ \App\Support\Dinero::formato((int) $m->saldo_centimos) }})
                                    </option>
                                @endforeach
                            </optgroup>
                        @endif
                        @if ($ventasPendientes->isNotEmpty())
                            <optgroup label="Ventas">
                                @foreach ($ventasPendientes as $v)
                                    <option data-total="{{ $v->total_centimos }}"
                                            value="venta:{{ $v->id }}"
                                            @selected((string) old('documento', $cobrarInicial) === 'venta:'.$v->id)>
                                        Venta #{{ $v->id }}, {{ $v->puntoVenta?->nombre }} ({{ \App\Support\Dinero::formato((int) $v->total_centimos) }})
                                    </option>
                                @endforeach
                            </optgroup>
                        @endif
                    </x-ui.select>

                    <div class="border-y border-solid border-surface-high py-4">
                        <div class="flex items-baseline justify-between gap-3">
                            <span class="text-caption font-caption text-subtext-color">Monto a cobrar</span>
                            <button type="button"
                                    x-cloak
                                    x-show="membresia"
                                    @click="activarParcial(!parcial); if (parcial) $nextTick(() => $refs.inputAbono?.focus())"
                                    class="cursor-pointer text-caption font-body-bold text-default-font underline decoration-surface-high underline-offset-4 transition hover:decoration-default-font"
                                    x-text="parcial ? 'Usar total' : 'Pagar parcial'"></button>
                        </div>

                        <div x-show="!parcial" class="mt-1 flex items-baseline justify-between gap-3">
                            <span class="text-kpi-value font-kpi-value tabular-nums text-default-font" x-text="fmt(documentoTotal)">S/ 0.00</span>
                            <span class="text-caption font-caption text-subtext-color" x-text="membresia ? 'Saldo completo' : 'Monto completo'"></span>
                        </div>

                        <fieldset x-cloak x-show="membresia" :disabled="!membresia">
                            <legend class="sr-only">Importe del abono</legend>
                            <input type="hidden" name="importe_centimos" :value="importeCobro">

                            <div x-show="parcial" class="mt-2 space-y-2">
                                <div class="flex items-center gap-2">
                                    <label for="pago-abono" class="sr-only">Monto a abonar en soles</label>
                                    <div class="relative flex-1">
                                        <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-body-bold text-subtext-color">S/</span>
                                        <input id="pago-abono"
                                               x-ref="inputAbono"
                                               type="text"
                                               x-model="abono"
                                               inputmode="decimal"
                                               enterkeyhint="done"
                                               autocorrect="off"
                                               autocapitalize="none"
                                               spellcheck="false"
                                               pattern="[0-9]{1,12}([.,][0-9]{1,2})?"
                                               class="w-full rounded-control py-2 pl-9 pr-3 text-title-large font-title-large tabular-nums text-default-font outline-none"
                                               placeholder="0.00">
                                    </div>
                                    <button type="button"
                                            @click="aplicarPorcentaje(50)"
                                            class="min-h-10 cursor-pointer rounded-pill border border-solid border-surface-high bg-surface-low px-3 text-caption font-body-bold tabular-nums text-default-font transition hover:bg-surface-container">
                                        50%
                                    </button>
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
                        </fieldset>
                    </div>

                    @include('partials.medios-pago', ['importe' => 'importeCobro', 'prefijo' => 'pago'])

                    <div class="flex items-center justify-between gap-3 pt-1">
                        <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-pago')">Cancelar</x-ui.button>
                        <x-ui.button type="submit" data-submit-lock ::disabled="importeCobro <= 0 || importeCobro > documentoTotal || !!aviso(importeCobro)">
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

                        <div class="rounded-2xl bg-surface-low px-4 py-3 text-caption">
                            <p class="font-body-bold text-default-font" x-text="'Pago #' + pagoId + ' · ' + titulo"></p>
                            <p class="mt-0.5 tabular-nums text-subtext-color" x-text="metodo + ' · Saldo disponible: ' + fmt(saldoCentimos)"></p>
                        </div>

                        <template x-if="turnoUnico">
                            <div>
                                <input type="hidden" name="turno_caja_id" :value="turnoUnico.id">
                                <p class="text-caption font-caption text-subtext-color" x-text="'Se registrará en ' + turnoUnico.label"></p>
                            </div>
                        </template>

                        <template x-if="!turnoUnico">
                            <div class="flex flex-col gap-1.5">
                                <label for="devolver-turno" class="text-body-bold font-body-bold text-default-font">Turno de caja</label>
                                <select id="devolver-turno"
                                        name="turno_caja_id"
                                        x-model="turnoCajaId"
                                        required
                                        class="fc-select rounded-control px-3.5 py-2.5 text-body font-body text-default-font outline-none">
                                    <template x-for="t in turnosSede" :key="t.id">
                                        <option :value="String(t.id)" x-text="t.label"></option>
                                    </template>
                                </select>
                            </div>
                        </template>

                        <div class="flex flex-col gap-1.5">
                            <label for="devolver-importe" class="text-body-bold font-body-bold text-default-font">Importe a devolver (S/)</label>
                            <input id="devolver-importe"
                                   type="text"
                                   name="importe"
                                   x-model="importe"
                                   inputmode="decimal"
                                   placeholder="Saldo completo"
                                   class="w-full rounded-control px-3.5 py-2.5 text-body font-body tabular-nums text-default-font outline-none">
                            <p class="text-caption font-caption text-subtext-color">Déjalo vacío para devolver todo el saldo por el medio original.</p>
                            <p x-show="avisoImporte" x-text="avisoImporte" class="text-caption font-body-bold text-error-text"></p>
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <label for="devolver-referencia" class="text-body-bold font-body-bold text-default-font">Referencia de devolución (opcional)</label>
                            <input id="devolver-referencia"
                                   type="text"
                                   name="referencia"
                                   x-model="referencia"
                                   maxlength="100"
                                   placeholder="N.º de operación"
                                   class="w-full rounded-control px-3.5 py-2.5 text-body font-body text-default-font outline-none">
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <label for="devolver-motivo" class="text-body-bold font-body-bold text-default-font">Motivo</label>
                            <input id="devolver-motivo"
                                   type="text"
                                   name="motivo"
                                   x-model="motivo"
                                   required
                                   maxlength="255"
                                   placeholder="Ej. Producto en mal estado o cambio de plan"
                                   class="w-full rounded-control px-3.5 py-2.5 text-body font-body text-default-font outline-none">
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2">
                            <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'devolver-pago')">Cancelar</x-ui.button>
                            <x-ui.button type="submit" variant="danger" data-submit-lock ::disabled="!puedeEnviar">Confirmar devolución</x-ui.button>
                        </div>
                    </form>
                </template>
            </div>
        </x-ui.modal>
    @endpush
@endpermiso
