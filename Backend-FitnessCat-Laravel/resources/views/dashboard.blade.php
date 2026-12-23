@extends('layouts.app')
@section('titulo', 'Dashboard')

@php
    $personal = request()->attributes->get('personal_actual');
    $sedeActivaId = request()->attributes->get('sede_activa_id');
    $sedesDisponibles = request()->attributes->get('sedes_disponibles', collect());
    $fechaFormateada = \Illuminate\Support\Carbon::parse($resumen['fecha'])
        ->locale('es')
        ->translatedFormat('l, d \d\e F');
    $puedeAbrirCaja = $personal?->tienePermiso('caja.operar', $sedeActivaId) ?? false;
    $destinoPos = ($resumen['turno_abierto_actual'] || ! $puedeAbrirCaja) ? route('pos.index') : route('caja.index');
    $etiquetaPos = ($resumen['turno_abierto_actual'] || ! $puedeAbrirCaja) ? 'Abrir Caja POS' : 'Abrir turno de caja';
@endphp

@section('contenido')
<div class="flex w-full flex-col items-start gap-6"
     @cambiar-vista-dashboard.window="vistaDashboard = $event.detail">

    @permiso('caja.operar', 'ingresos.ver')
        @funcion('cierre_caja')
            <div role="alert" x-data="alertasCaja" data-url="{{ route('caja.alertas', ['sede_id' => $sedeActivaId], false) }}"
                 data-org="{{ $personal->organizacion_id }}" data-total="{{ $resumen['alertas_caja'] }}"
                 x-show="total > 0" @if (! $resumen['alertas_caja']) x-cloak @endif
                 class="flex w-full flex-wrap items-center justify-between gap-3 rounded-card bg-alert-bg px-5 py-3.5 text-alert-text">
                <div class="flex items-center gap-3">
                    <x-ui.icon name="warning" class="flex-none text-[20px]" />
                    <div>
                        <p class="text-body-bold font-body-bold" x-text="titulo">{{ $resumen['alertas_caja'] ? 'Revisión de caja pendiente' : '' }}</p>
                        <p class="text-caption" x-text="detalle"></p>
                    </div>
                </div>
                <x-ui.button variant="outlined" :href="route('caja.index', ['sede_id' => $sedeActivaId])">Revisar caja</x-ui.button>
            </div>
        @endfuncion
    @endpermiso

    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:justify-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="w-full text-caption font-caption text-subtext-color"
                  :class="{ 'capitalize': vistaDashboard === 'admin' }"
                  x-text="vistaDashboard === 'recepcion' ? 'Turno actual · Recepción' : @js($fechaFormateada)">
                {{ ($resumen['vista_defecto'] ?? 'admin') === 'recepcion' ? 'Turno actual · Recepción' : $fechaFormateada }}
            </span>
            <h1 class="w-full text-headline-small font-headline-small text-default-font"
                x-text="vistaDashboard === 'recepcion' ? 'Dashboard Recepción' : 'Dashboard Admin'">
                {{ ($resumen['vista_defecto'] ?? 'admin') === 'recepcion' ? 'Dashboard Recepción' : 'Dashboard Admin' }}
            </h1>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            @permiso('ventas.crear')
                @funcion('ventas')
                    <x-ui.button variant="secondary" :href="$destinoPos" class="whitespace-nowrap">{{ $etiquetaPos }}</x-ui.button>
                @endfuncion
            @endpermiso

            @permiso('accesos.registrar')
                @funcion('acceso')
                    <button type="button" @click="$dispatch('abrir-modal', 'checkin-qr')"
                            class="fc-btn flex items-center justify-center whitespace-nowrap rounded-pill bg-brand-primary px-5 py-2.5 text-body-bold font-body-bold text-on-brand-primary cursor-pointer transition duration-[160ms] ease-[var(--fc-spring)] hover:opacity-90 active:scale-[0.98] motion-reduce:transition-none motion-reduce:active:scale-100">
                        Registrar check-in
                    </button>
                @endfuncion
            @endpermiso
        </div>
    </header>

    {{-- ================= VISTA ADMIN (Subframe DashboardAdmin.tsx) ================= --}}
    <div x-show="vistaDashboard === 'admin'"
         x-transition:enter="transition-[opacity,transform] duration-[180ms] ease-[var(--fc-spring)] motion-reduce:transition-none"
         x-transition:enter-start="opacity-0 translate-y-1"
         x-transition:enter-end="opacity-100 translate-y-0"
         @if (($resumen['vista_defecto'] ?? 'admin') !== 'admin') style="display: none" @endif
         class="flex w-full flex-col items-start gap-6">
        {{-- Barra de sedes: solo muestra selector si tiene más de 1 sede --}}
        @if ($sedesDisponibles->count() > 1)
            <div class="flex w-full flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    @if ($personal?->tieneAccesoATodasLasSedes())
                        <form method="POST" action="{{ route('sedes.seleccionar') }}">
                            @csrf
                            <input type="hidden" name="sede_id" value="">
                            <button type="submit"
                                    @class([
                                        'flex items-center justify-center rounded-pill px-4 py-2 text-caption font-caption cursor-pointer transition active:scale-[0.98] motion-reduce:transition-none',
                                        'bg-brand-primary text-on-brand-primary' => $sedeActivaId === null,
                                        'bg-surface-low text-subtext-color hover:bg-surface-container' => $sedeActivaId !== null,
                                    ])>
                                Todas las sedes
                            </button>
                        </form>
                    @endif

                    @foreach ($sedesDisponibles as $sede)
                        <form method="POST" action="{{ route('sedes.seleccionar') }}">
                            @csrf
                            <input type="hidden" name="sede_id" value="{{ $sede->id }}">
                            <button type="submit"
                                    @class([
                                        'flex items-center justify-center rounded-pill px-4 py-2 text-caption font-caption cursor-pointer transition active:scale-[0.98] motion-reduce:transition-none',
                                        'bg-brand-primary text-on-brand-primary' => (int) $sedeActivaId === (int) $sede->id,
                                        'bg-surface-low text-subtext-color hover:bg-surface-container' => (int) $sedeActivaId !== (int) $sede->id,
                                    ])>
                                {{ $sede->nombre }} ({{ $sede->codigo }})
                            </button>
                        </form>
                    @endforeach
                </div>

                <span class="text-caption font-caption text-subtext-color">
                    Resumen en tiempo real · Moneda {{ $personal?->organizacion?->moneda ?? 'PEN' }}
                </span>
            </div>
        @else
            <div class="flex w-full items-center justify-between">
                <span class="text-caption font-caption text-subtext-color">
                    @if ($sedesDisponibles->first())
                        {{ $sedesDisponibles->first()->nombre }} ({{ $sedesDisponibles->first()->codigo }}) ·
                    @endif
                    Resumen en tiempo real · Moneda {{ $personal?->organizacion?->moneda ?? 'PEN' }}
                </span>
            </div>
        @endif

        {{-- Grid de 4 KPIs --}}
        <div class="grid w-full grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 items-stretch gap-4">
            <x-ui.stat titulo="Socios activos"
                       :valor="$resumen['socios_activos']"
                       badge="Activos"
                       badgeTono="verde"
                       detalle="Al día sin desactivar"
                       detalleTono="texto" />

            <x-ui.stat titulo="Membresías vigentes"
                       :valor="$resumen['membresias_vigentes']"
                       badge="7d"
                       badgeTono="azul"
                       :detalle="$resumen['membresias_por_vencer']->count().' por vencer en 7 días'"
                       detalleTono="texto" />

            <x-ui.stat titulo="Accesos hoy"
                       :valor="$resumen['accesos_hoy']['permitidos'] + $resumen['accesos_hoy']['rechazados']"
                       badge="Hoy"
                       badgeTono="gris"
                       :detalle="$resumen['accesos_hoy']['permitidos'].' permitidos · '.$resumen['accesos_hoy']['rechazados'].' rechazados'"
                       detalleTono="texto" />

            @if ($resumen['ventas_hoy'] !== null)
                <x-ui.stat titulo="Ventas hoy"
                           :valor="\App\Support\Dinero::formato($resumen['ventas_hoy']['total_centimos'])"
                           badge="Caja"
                           badgeTono="verde"
                           :detalle="$resumen['turnos_abiertos'].' turnos de caja abiertos'"
                           detalleTono="texto" />
            @endif
        </div>

        {{-- Grid inferior 2 columnas --}}
        <div class="grid w-full grid-cols-1 xl:grid-cols-2 items-stretch gap-6">
            {{-- Columna izquierda: Productos bajo mínimo o Membresías por vencer --}}
            <div class="flex flex-col items-start overflow-hidden rounded-card bg-surface-lowest">
                @if (auth()->user() && request()->attributes->get('organizacion_actual_id'))
                    @funcion('bajo_inventario')
                        <div class="flex w-full items-center justify-between gap-2 px-6 py-4">
                            <h2 class="text-title-medium font-title-medium text-default-font">Productos bajo mínimo</h2>
                            <span class="shrink-0 whitespace-nowrap rounded-pill bg-alert-bg px-2.5 py-1 text-caption font-caption text-alert-text">
                                {{ is_countable($resumen['productos_bajo_minimo']) ? count($resumen['productos_bajo_minimo']) : 0 }} alertas · Plan Plus
                            </span>
                        </div>
                        @if (empty($resumen['productos_bajo_minimo']) || count($resumen['productos_bajo_minimo']) === 0)
                            <div class="w-full p-6">
                                <x-ui.empty-state icono="box" titulo="Inventario saludable" descripcion="Todos los productos superan su stock mínimo." />
                            </div>
                        @else
                            <ul class="w-full">
                                @foreach ($resumen['productos_bajo_minimo'] as $ex)
                                    <li class="flex w-full items-center justify-between gap-3 px-6 py-3.5 transition hover:bg-surface-low/60">
                                        <div class="flex min-w-0 flex-col items-start gap-0.5">
                                            <span class="truncate text-body-bold font-body-bold text-default-font">
                                                {{ $ex->producto?->nombre }} ({{ $ex->producto?->sku }})
                                            </span>
                                            <span class="truncate text-caption font-caption text-subtext-color">
                                                {{ $ex->almacen?->nombre }} · {{ $ex->sede?->nombre }}
                                            </span>
                                        </div>
                                        <span class="shrink-0 whitespace-nowrap rounded-pill bg-alert-bg px-2.5 py-1 text-caption font-caption tabular-nums text-alert-text">
                                            Stock {{ $ex->cantidad }} / Mín {{ $ex->minimo }}
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @else
                        <div class="flex w-full items-center justify-between gap-2 px-6 py-4">
                            <h2 class="text-title-medium font-title-medium text-default-font">Membresías por vencer (7 días)</h2>
                            <span class="shrink-0 whitespace-nowrap rounded-pill bg-surface-container px-2.5 py-1 text-caption font-caption text-subtext-color">Próximas</span>
                        </div>
                        @if ($resumen['membresias_por_vencer']->isEmpty())
                            <div class="w-full p-6">
                                <x-ui.empty-state icono="card" titulo="Sin vencimientos próximos" descripcion="No hay membresías activas por vencer en los próximos 7 días." />
                            </div>
                        @else
                            <ul class="w-full">
                                @foreach ($resumen['membresias_por_vencer'] as $m)
                                    <li class="flex w-full items-center justify-between gap-3 px-6 py-3.5 transition hover:bg-surface-low/60">
                                        <div class="flex min-w-0 flex-col items-start gap-0.5">
                                            <span class="truncate text-body-bold font-body-bold text-default-font">{{ $m->socio?->nombre_completo ?? 'Socio' }}</span>
                                            <span class="truncate text-caption font-caption text-subtext-color">{{ $m->plan?->nombre }}</span>
                                        </div>
                                        <span class="shrink-0 whitespace-nowrap rounded-pill bg-alert-bg px-2.5 py-1 text-caption font-caption tabular-nums text-alert-text">
                                            Vence {{ \Illuminate\Support\Carbon::parse($m->fin_exclusivo)->subDay()->format('d/m') }}
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    @endfuncion
                @endif
            </div>

            {{-- Columna derecha: Turnos de caja y accesos recientes --}}
            <div class="flex flex-col items-start overflow-hidden rounded-card bg-surface-lowest">
                <div class="flex w-full items-center justify-between gap-2 px-6 py-4">
                    <h2 class="text-title-medium font-title-medium text-default-font">Turnos de caja y accesos recientes</h2>
                    <span class="shrink-0 whitespace-nowrap text-caption font-caption text-subtext-color">Tiempo real</span>
                </div>

                @if ($resumen['turno_abierto_actual'] || $resumen['accesos_recientes']->isNotEmpty())
                    <ul class="w-full">
                        @if ($resumen['turno_abierto_actual'])
                            <li class="flex w-full items-center justify-between gap-3 px-6 py-3.5 transition hover:bg-surface-low/60">
                                <div class="flex min-w-0 flex-col items-start gap-0.5">
                                    <span class="text-body-bold font-body-bold text-default-font">
                                        Turno #{{ $resumen['turno_abierto_actual']->id }} abierto
                                    </span>
                                    <span class="text-caption font-caption text-subtext-color tabular-nums">
                                        Apertura {{ \App\Support\Dinero::formato((int) $resumen['turno_abierto_actual']->apertura_centimos) }}
                                    </span>
                                </div>
                                <span class="shrink-0 whitespace-nowrap rounded-pill bg-success-bg px-2.5 py-1 text-caption font-caption text-success-text">En curso</span>
                            </li>
                        @endif

                        @foreach ($resumen['accesos_recientes'] as $a)
                            <li class="flex w-full items-center justify-between gap-3 px-6 py-3.5 transition hover:bg-surface-low/60">
                                <div class="flex min-w-0 flex-col items-start gap-0.5">
                                    <span class="truncate text-body-bold font-body-bold text-default-font">
                                        {{ $a->socio?->nombre_completo ?? 'Socio' }} (#{{ $a->socio?->numero_socio }}) · {{ $a->sede?->nombre }}
                                    </span>
                                    <span class="truncate text-caption font-caption text-subtext-color tabular-nums">
                                        {{ $a->resultado === 'rechazado' ? 'Motivo: '.($a->motivo ?? 'Rechazado').' · ' : '' }}
                                        {{ \Illuminate\Support\Carbon::parse($a->ocurrido_en)->timezone('America/Lima')->format('H:i') }}
                                    </span>
                                </div>
                                @if ($a->resultado === 'permitido')
                                    <span class="shrink-0 whitespace-nowrap rounded-pill bg-success-bg px-2.5 py-1 text-caption font-caption text-success-text">Permitido</span>
                                @else
                                    <span class="shrink-0 whitespace-nowrap rounded-pill bg-error-bg px-2.5 py-1 text-caption font-caption text-error-text">Rechazado</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @else
                    <div class="w-full p-6">
                        <x-ui.empty-state icono="qr" titulo="Sin accesos recientes" descripcion="Los ingresos QR aparecerán aquí." />
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- ================= VISTA RECEPCIÓN (Subframe DashboardRecepcion.tsx) ================= --}}
    <div x-show="vistaDashboard === 'recepcion'"
         x-transition:enter="transition-[opacity,transform] duration-[180ms] ease-[var(--fc-spring)] motion-reduce:transition-none"
         x-transition:enter-start="opacity-0 translate-y-1"
         x-transition:enter-end="opacity-100 translate-y-0"
         @if (($resumen['vista_defecto'] ?? 'admin') !== 'recepcion') style="display: none" @endif
         class="flex w-full flex-col items-start gap-6">
        {{-- Banner oscuro de Turno (idéntico a Subframe DashboardRecepcion) --}}
        <div class="flex w-full items-center justify-between rounded-card bg-brand-primary px-6 py-4">
            <div class="flex flex-col items-start gap-0.5">
                @if ($resumen['turno_abierto_actual'])
                    <span class="text-body-bold font-body-bold text-on-brand-primary">
                        Turno #{{ $resumen['turno_abierto_actual']->id }} abierto · Caja activa
                    </span>
                    <span class="text-caption font-caption text-outline-variant">
                        Apertura {{ \App\Support\Dinero::formato((int) $resumen['turno_abierto_actual']->apertura_centimos) }}
                    </span>
                @else
                    <span class="text-body-bold font-body-bold text-on-brand-primary">
                        Sin turno de caja abierto en esta sede
                    </span>
                    <span class="text-caption font-caption text-outline-variant">
                        Abre un turno de caja para registrar ventas y cobros del día.
                    </span>
                @endif
            </div>
            <span class="shrink-0 whitespace-nowrap rounded-pill bg-surface-highest px-3 py-1 text-caption font-caption text-default-font">
                {{ $resumen['turno_abierto_actual'] ? 'Turno activo' : 'En espera' }}
            </span>
        </div>

        {{-- 3 KPIs de Recepción --}}
        <div class="grid w-full grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 items-stretch gap-4">
            <x-ui.stat titulo="Check-ins en turno"
                       :valor="$resumen['accesos_hoy']['permitidos'] + $resumen['accesos_hoy']['rechazados']"
                       badge="Turno"
                       badgeTono="verde"
                       :detalle="$resumen['accesos_hoy']['permitidos'].' permitidos · '.$resumen['accesos_hoy']['rechazados'].' rechazados'"
                       detalleTono="texto" />

            @if ($resumen['ventas_hoy'] !== null)
                <x-ui.stat titulo="Ventas del turno"
                           :valor="\App\Support\Dinero::formato($resumen['ventas_hoy']['total_centimos'])"
                           badge="Tickets"
                           badgeTono="gris"
                           :detalle="$resumen['ventas_hoy']['cantidad'].' tickets emitidos'"
                           detalleTono="texto" />
            @endif

            <x-ui.stat titulo="Turnos abiertos"
                       :valor="$resumen['turnos_abiertos']"
                       :badge="$resumen['turno_abierto_actual'] ? 'Activo' : 'En espera'"
                       :badgeTono="$resumen['turno_abierto_actual'] ? 'verde' : 'ambar'"
                       :detalle="$resumen['turno_abierto_actual'] ? 'Turno #'.$resumen['turno_abierto_actual']->id.' activo' : 'Sin turno abierto en esta sede'"
                       :detalleTono="$resumen['turno_abierto_actual'] ? 'verde' : 'ambar'" />
        </div>

        <div class="grid w-full grid-cols-1 xl:grid-cols-2 items-stretch gap-6">
            @if ($resumen['ventas_hoy'] !== null)
                <div class="flex flex-col items-start overflow-hidden rounded-card bg-surface-lowest">
                    <div class="flex w-full items-center justify-between gap-2 px-6 py-4">
                        <h2 class="text-title-medium font-title-medium text-default-font">Ventas recientes del turno</h2>
                    </div>
                    @if ($resumen['ventas_recientes']->isEmpty())
                        <div class="w-full p-6">
                            <x-ui.empty-state icono="receipt" titulo="Sin ventas hoy" descripcion="Las ventas registradas en el turno aparecerán aquí." />
                        </div>
                    @else
                        <ul class="w-full">
                            @foreach ($resumen['ventas_recientes'] as $v)
                                <li class="flex w-full items-center justify-between gap-3 px-6 py-3.5 transition hover:bg-surface-low/60">
                                    <div class="flex min-w-0 flex-col items-start gap-0.5">
                                        <span class="truncate text-body-bold font-body-bold text-default-font">{{ $v->puntoVenta?->nombre ?? 'Punto de venta' }}</span>
                                        <span class="text-caption font-caption text-subtext-color tabular-nums">{{ \Illuminate\Support\Carbon::parse($v->vendido_en)->format('H:i') }}</span>
                                    </div>
                                    <span class="shrink-0 whitespace-nowrap rounded-pill bg-success-bg px-2.5 py-1 text-caption font-caption tabular-nums text-success-text">
                                        {{ \App\Support\Dinero::formato((int) $v->total_centimos) }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            <div class="flex flex-col items-start overflow-hidden rounded-card bg-surface-lowest">
                <div class="flex w-full items-center justify-between gap-2 px-6 py-4">
                    <h2 class="text-title-medium font-title-medium text-default-font">Últimos accesos QR</h2>
                </div>
                @if ($resumen['accesos_recientes']->isEmpty())
                    <div class="w-full p-6">
                        <x-ui.empty-state icono="qr" titulo="Sin accesos todavía" descripcion="Usa Registrar check-in para validar al primer socio." />
                    </div>
                @else
                    <ul class="w-full">
                        @foreach ($resumen['accesos_recientes'] as $a)
                            <li class="flex w-full items-center justify-between gap-3 px-6 py-3.5 transition hover:bg-surface-low/60">
                                <div class="flex min-w-0 flex-col items-start gap-0.5">
                                    <span class="truncate text-body-bold font-body-bold text-default-font">{{ $a->socio?->nombre_completo ?? 'Socio' }} (#{{ $a->socio?->numero_socio }})</span>
                                    <span class="truncate text-caption font-caption text-subtext-color tabular-nums">{{ $a->sede?->nombre }} · {{ \Illuminate\Support\Carbon::parse($a->ocurrido_en)->timezone('America/Lima')->format('H:i') }}</span>
                                </div>
                                @if ($a->resultado === 'permitido')
                                    <span class="shrink-0 whitespace-nowrap rounded-pill bg-success-bg px-2.5 py-1 text-caption font-caption text-success-text">Permitido</span>
                                @else
                                    <span class="shrink-0 whitespace-nowrap rounded-pill bg-error-bg px-2.5 py-1 text-caption font-caption text-error-text">Rechazado</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('modales')
    {{-- Modal Check-in QR (Subframe ModalCheckInQr.tsx) --}}
    @permiso('accesos.registrar')
        @funcion('acceso')
            <x-ui.modal id="checkin-qr"
                        titulo="Registrar Check-in QR"
                        :subtitulo="$sedesDisponibles->count() <= 1 && $sedesDisponibles->first() ? $sedesDisponibles->first()->nombre.' ('.$sedesDisponibles->first()->codigo.') · Validación por membresía' : 'Validación de acceso por sede y membresía'"
                        maxWidth="max-w-[460px]">
                <form method="POST" action="{{ route('dashboard.checkin') }}"
                      x-data
                      @abrir-modal.window="if ($event.detail === 'checkin-qr') $nextTick(() => $refs.checkinInput?.focus())"
                      class="flex w-full flex-col gap-4">
                    @csrf
                    <input type="hidden" name="clave_solicitud" value="{{ \Illuminate\Support\Str::uuid() }}">
                    @if ($sedesDisponibles->count() > 1)
                        <div class="flex w-full flex-wrap items-center gap-2">
                            @foreach ($sedesDisponibles as $sede)
                                <span @class([
                                    'rounded-pill px-3.5 py-1.5 text-caption font-caption',
                                    'bg-brand-primary text-on-brand-primary' => (int) ($sedeActivaId ?? $sedesDisponibles->first()?->id) === (int) $sede->id,
                                    'bg-surface-low text-subtext-color' => (int) ($sedeActivaId ?? $sedesDisponibles->first()?->id) !== (int) $sede->id,
                                ])>
                                    {{ $sede->nombre }} ({{ $sede->codigo }})
                                </span>
                            @endforeach
                        </div>
                    @endif

                    <input x-ref="checkinInput" name="busqueda" type="text" required autofocus
                           class="w-full rounded-control px-3.5 py-2.5 text-body font-body text-default-font outline-none"
                           placeholder="Número de socio (ej. 001) o nombre...">

                    <div class="flex w-full items-center justify-end gap-3 pt-1">
                        <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'checkin-qr')">Cancelar</x-ui.button>
                        <x-ui.button type="submit">Confirmar entrada</x-ui.button>
                    </div>
                </form>
            </x-ui.modal>
        @endfuncion
    @endpermiso
@endpush
