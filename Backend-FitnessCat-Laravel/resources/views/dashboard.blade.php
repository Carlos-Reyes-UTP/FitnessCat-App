@extends('layouts.app')
@section('titulo', 'Dashboard')

@php
    $personal = request()->attributes->get('personal_actual');
    $sedeActivaId = request()->attributes->get('sede_activa_id');
    $sedesDisponibles = request()->attributes->get('sedes_disponibles', collect());
    $fechaFormateada = \Illuminate\Support\Carbon::parse($resumen['fecha'])
        ->locale('es')
        ->translatedFormat('l, d \d\e F');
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

    {{-- ================= VISTA ADMIN (Subframe DashboardAdmin.tsx) ================= --}}
    <div x-show="vistaDashboard === 'admin'"
         @if (($resumen['vista_defecto'] ?? 'admin') !== 'admin') style="display: none" @endif
         class="flex w-full flex-col items-start gap-6">
        <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:justify-start mobile:gap-3">
            <div class="flex flex-col items-start gap-0.5">
                <span class="w-full text-caption font-caption capitalize text-subtext-color">
                    {{ $fechaFormateada }}
                </span>
                <h1 class="w-full text-headline-small font-headline-small text-default-font">
                    Dashboard Admin
                </h1>
            </div>

            <div class="flex items-center gap-3">
                @permiso('ventas.crear')
                    @funcion('ventas')
                        <button type="button" @click="$dispatch('abrir-modal', 'caja-pos')"
                                class="flex items-center justify-center rounded-pill bg-surface-container px-4 py-2.5 text-body-bold font-body-bold text-default-font cursor-pointer hover:bg-surface-high">
                            Abrir Caja POS
                        </button>
                    @endfuncion
                @endpermiso

                @permiso('accesos.registrar')
                    @funcion('acceso')
                        <button type="button" @click="$dispatch('abrir-modal', 'checkin-qr')"
                                class="flex items-center justify-center rounded-pill bg-brand-primary px-5 py-2.5 text-body-bold font-body-bold text-on-brand-primary cursor-pointer hover:opacity-90">
                            Registrar check-in
                        </button>
                    @endfuncion
                @endpermiso
            </div>
        </header>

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
                                        'flex items-center justify-center rounded-pill px-4 py-2 text-caption font-caption cursor-pointer transition',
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
                                        'flex items-center justify-center rounded-pill px-4 py-2 text-caption font-caption cursor-pointer transition',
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
        <div class="grid w-full grid-cols-4 items-stretch gap-4 mobile:grid-cols-1">
            <x-ui.stat titulo="Socios activos"
                       :valor="$resumen['socios_activos']"
                       detalle="Al día sin desactivar"
                       detalleTono="verde" />

            <x-ui.stat titulo="Membresías vigentes"
                       :valor="$resumen['membresias_vigentes']"
                       :detalle="$resumen['membresias_por_vencer']->count().' por vencer (7d)'"
                       detalleTono="azul" />

            <x-ui.stat titulo="Accesos hoy"
                       :valor="$resumen['accesos_hoy']['permitidos'] + $resumen['accesos_hoy']['rechazados']"
                       :detalle="$resumen['accesos_hoy']['permitidos'].' permitidos · '.$resumen['accesos_hoy']['rechazados'].' rechazados'"
                       detalleTono="texto" />

            @if ($resumen['ventas_hoy'] !== null)
                <x-ui.stat titulo="Ventas hoy"
                           :valor="\App\Support\Dinero::formato($resumen['ventas_hoy']['total_centimos'])"
                           :detalle="$resumen['turnos_abiertos'].' turnos de caja abiertos'"
                           detalleTono="verde" />
            @endif
        </div>

        {{-- Grid inferior 2 columnas --}}
        <div class="grid w-full grid-cols-2 items-stretch gap-6 mobile:grid-cols-1">
            {{-- Columna izquierda: Productos bajo mínimo o Membresías por vencer --}}
            <div class="flex flex-col items-start gap-4 rounded-card bg-surface-lowest px-6 py-6">
                @if (auth()->user() && request()->attributes->get('organizacion_actual_id'))
                    @funcion('bajo_inventario')
                        <div class="flex w-full items-center justify-between">
                            <span class="text-title-medium font-title-medium text-default-font">Productos bajo mínimo</span>
                            <span class="rounded-pill bg-alert-bg px-2.5 py-1 text-caption font-caption text-alert-text">
                                {{ is_countable($resumen['productos_bajo_minimo']) ? count($resumen['productos_bajo_minimo']) : 0 }} alertas · Plan Plus
                            </span>
                        </div>
                        @if (empty($resumen['productos_bajo_minimo']) || count($resumen['productos_bajo_minimo']) === 0)
                            <x-ui.empty-state icono="box" titulo="Inventario saludable" descripcion="Todos los productos superan su stock mínimo." />
                        @else
                            @foreach ($resumen['productos_bajo_minimo'] as $ex)
                                <div class="flex w-full items-center justify-between rounded-2xl bg-surface-low px-4 py-3.5">
                                    <div class="flex flex-col items-start gap-0.5">
                                        <span class="text-body-bold font-body-bold text-default-font">
                                            {{ $ex->producto?->nombre }} ({{ $ex->producto?->sku }})
                                        </span>
                                        <span class="text-caption font-caption text-subtext-color">
                                            {{ $ex->almacen?->nombre }} · {{ $ex->sede?->nombre }}
                                        </span>
                                    </div>
                                    <span class="rounded-pill bg-alert-bg px-2.5 py-1 text-caption font-caption text-alert-text">
                                        Stock {{ $ex->cantidad }} / Mín {{ $ex->minimo }}
                                    </span>
                                </div>
                            @endforeach
                        @endif
                    @else
                        <div class="flex w-full items-center justify-between">
                            <span class="text-title-medium font-title-medium text-default-font">Membresías por vencer (7 días)</span>
                            <span class="rounded-pill bg-surface-container px-2.5 py-1 text-caption font-caption text-subtext-color">Próximas</span>
                        </div>
                        @if ($resumen['membresias_por_vencer']->isEmpty())
                            <x-ui.empty-state icono="card" titulo="Sin vencimientos próximos" descripcion="No hay membresías activas por vencer en los próximos 7 días." />
                        @else
                            @foreach ($resumen['membresias_por_vencer'] as $m)
                                <div class="flex w-full items-center justify-between rounded-2xl bg-surface-low px-4 py-3.5">
                                    <div class="flex flex-col items-start gap-0.5">
                                        <span class="text-body-bold font-body-bold text-default-font">{{ $m->socio?->nombre_completo ?? 'Socio' }}</span>
                                        <span class="text-caption font-caption text-subtext-color">{{ $m->plan?->nombre }}</span>
                                    </div>
                                    <span class="rounded-pill bg-alert-bg px-2.5 py-1 text-caption font-caption text-alert-text">
                                        Vence {{ \Illuminate\Support\Carbon::parse($m->fin_exclusivo)->subDay()->format('d/m') }}
                                    </span>
                                </div>
                            @endforeach
                        @endif
                    @endfuncion
                @endif
            </div>

            {{-- Columna derecha: Turnos de caja y accesos recientes --}}
            <div class="flex flex-col items-start gap-4 rounded-card bg-surface-lowest px-6 py-6">
                <div class="flex w-full items-center justify-between">
                    <span class="text-title-medium font-title-medium text-default-font">Turnos de caja y accesos recientes</span>
                    <span class="text-caption font-caption text-subtext-color">Tiempo real</span>
                </div>

                @if ($resumen['turno_abierto_actual'])
                    <div class="flex w-full items-center justify-between rounded-2xl bg-surface-low px-4 py-3.5">
                        <div class="flex flex-col items-start gap-0.5">
                            <span class="text-body-bold font-body-bold text-default-font">
                                Turno #{{ $resumen['turno_abierto_actual']->id }} abierto
                            </span>
                            <span class="text-caption font-caption text-subtext-color">
                                Apertura {{ \App\Support\Dinero::formato((int) $resumen['turno_abierto_actual']->apertura_centimos) }}
                            </span>
                        </div>
                        <span class="rounded-pill bg-success-bg px-2.5 py-1 text-caption font-caption text-success-text">En curso</span>
                    </div>
                @endif

                @forelse ($resumen['accesos_recientes'] as $a)
                    <div class="flex w-full items-center justify-between rounded-2xl bg-surface-low px-4 py-3.5">
                        <div class="flex flex-col items-start gap-0.5">
                            <span class="text-body-bold font-body-bold text-default-font">
                                {{ $a->socio?->nombre_completo ?? 'Socio' }} (#{{ $a->socio?->numero_socio }}) · {{ $a->sede?->nombre }}
                            </span>
                            <span class="text-caption font-caption text-subtext-color">
                                {{ $a->resultado === 'rechazado' ? 'Motivo: '.($a->motivo ?? 'Rechazado').' · ' : '' }}
                                {{ \Illuminate\Support\Carbon::parse($a->ocurrido_en)->timezone('America/Lima')->format('H:i') }}
                            </span>
                        </div>
                        @if ($a->resultado === 'permitido')
                            <span class="rounded-pill bg-success-bg px-2.5 py-1 text-caption font-caption text-success-text">Permitido</span>
                        @else
                            <span class="rounded-pill bg-error-bg px-2.5 py-1 text-caption font-caption text-error-text">Rechazado</span>
                        @endif
                    </div>
                @empty
                    <x-ui.empty-state icono="qr" titulo="Sin accesos recientes" descripcion="Los ingresos QR aparecerán aquí." />
                @endforelse
            </div>
        </div>
    </div>

    {{-- ================= VISTA RECEPCIÓN (Subframe DashboardRecepcion.tsx) ================= --}}
    <div x-show="vistaDashboard === 'recepcion'"
         @if (($resumen['vista_defecto'] ?? 'admin') !== 'recepcion') style="display: none" @endif
         class="flex w-full flex-col items-start gap-6">
        <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:justify-start mobile:gap-3">
            <div class="flex flex-col items-start gap-0.5">
                <span class="w-full text-caption font-caption text-subtext-color">Turno actual · Recepción</span>
                <h1 class="w-full text-headline-small font-headline-small text-default-font">Dashboard Recepción</h1>
            </div>
            <div class="flex items-center gap-3">
                @permiso('ventas.crear')
                    @funcion('ventas')
                        <button type="button" @click="$dispatch('abrir-modal', 'caja-pos')"
                                class="flex items-center justify-center rounded-pill bg-surface-container px-4 py-2.5 text-body-bold font-body-bold text-default-font cursor-pointer hover:bg-surface-high">
                            Abrir Caja POS
                        </button>
                    @endfuncion
                @endpermiso
                @permiso('accesos.registrar')
                    @funcion('acceso')
                        <button type="button" @click="$dispatch('abrir-modal', 'checkin-qr')"
                                class="flex items-center justify-center rounded-pill bg-brand-primary px-5 py-2.5 text-body-bold font-body-bold text-on-brand-primary cursor-pointer hover:opacity-90">
                            Registrar check-in
                        </button>
                    @endfuncion
                @endpermiso
            </div>
        </header>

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
            <span class="rounded-pill bg-surface-highest px-3 py-1 text-caption font-caption text-default-font">
                {{ $resumen['turno_abierto_actual'] ? 'Turno activo' : 'En espera' }}
            </span>
        </div>

        {{-- 3 KPIs de Recepción --}}
        <div class="grid w-full grid-cols-3 items-stretch gap-4 mobile:grid-cols-1">
            <x-ui.stat titulo="Check-ins en turno"
                       :valor="$resumen['accesos_hoy']['permitidos'] + $resumen['accesos_hoy']['rechazados']"
                       :detalle="$resumen['accesos_hoy']['permitidos'].' permitidos · '.$resumen['accesos_hoy']['rechazados'].' rechazados'"
                       detalleTono="verde" />

            @if ($resumen['ventas_hoy'] !== null)
                <x-ui.stat titulo="Ventas del turno"
                           :valor="\App\Support\Dinero::formato($resumen['ventas_hoy']['total_centimos'])"
                           :detalle="$resumen['ventas_hoy']['cantidad'].' tickets emitidos'"
                           detalleTono="texto" />
            @endif

            <x-ui.stat titulo="Turnos abiertos"
                       :valor="$resumen['turnos_abiertos']"
                       :detalle="$resumen['membresias_por_vencer']->count().' membresías por vencer'"
                       detalleTono="ambar" />
        </div>

        <div class="grid w-full grid-cols-2 items-stretch gap-6 mobile:grid-cols-1">
            @if ($resumen['ventas_hoy'] !== null)
                <div class="flex flex-col items-start gap-4 rounded-card bg-surface-lowest px-6 py-6">
                    <span class="text-title-medium font-title-medium text-default-font">Ventas recientes del turno</span>
                    @forelse ($resumen['ventas_recientes'] as $v)
                        <div class="flex w-full items-center justify-between rounded-2xl bg-surface-low px-4 py-3.5">
                            <div class="flex flex-col items-start gap-0.5">
                                <span class="text-body-bold font-body-bold text-default-font">{{ $v->puntoVenta?->nombre ?? 'Punto de venta' }}</span>
                                <span class="text-caption font-caption text-subtext-color">{{ \Illuminate\Support\Carbon::parse($v->vendido_en)->format('H:i') }}</span>
                            </div>
                            <span class="rounded-pill bg-success-bg px-2.5 py-1 text-caption font-caption text-success-text">
                                {{ \App\Support\Dinero::formato((int) $v->total_centimos) }}
                            </span>
                        </div>
                    @empty
                        <x-ui.empty-state icono="receipt" titulo="Sin ventas hoy" descripcion="Las ventas registradas en el turno aparecerán aquí." />
                    @endforelse
                </div>
            @endif

            <div class="flex flex-col items-start gap-4 rounded-card bg-surface-lowest px-6 py-6">
                <span class="text-title-medium font-title-medium text-default-font">Últimos accesos QR registrados</span>
                @forelse ($resumen['accesos_recientes'] as $a)
                    <div class="flex w-full items-center justify-between rounded-2xl bg-surface-low px-4 py-3.5">
                        <div class="flex flex-col items-start gap-0.5">
                            <span class="text-body-bold font-body-bold text-default-font">{{ $a->socio?->nombre_completo ?? 'Socio' }} (#{{ $a->socio?->numero_socio }})</span>
                            <span class="text-caption font-caption text-subtext-color">{{ $a->sede?->nombre }} · {{ \Illuminate\Support\Carbon::parse($a->ocurrido_en)->timezone('America/Lima')->format('H:i') }}</span>
                        </div>
                        @if ($a->resultado === 'permitido')
                            <span class="rounded-pill bg-success-bg px-2.5 py-1 text-caption font-caption text-success-text">Permitido</span>
                        @else
                            <span class="rounded-pill bg-error-bg px-2.5 py-1 text-caption font-caption text-error-text">Rechazado</span>
                        @endif
                    </div>
                @empty
                    <x-ui.empty-state icono="qr" titulo="Sin accesos todavía" descripcion="Usa Registrar check-in para validar al primer socio." />
                @endforelse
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
                <form method="POST" action="{{ route('dashboard.checkin') }}" class="flex w-full flex-col gap-4">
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

                    <input name="busqueda" type="text" required autofocus
                           class="w-full rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-3 text-body font-body text-default-font outline-none placeholder:text-[#a3a3a3] focus:border-brand-primary"
                           placeholder="Número de socio (ej. 001) o nombre...">

                    <div class="flex w-full items-center justify-end gap-3 pt-1">
                        <button type="button" @click="$dispatch('cerrar-modal', 'checkin-qr')"
                                class="flex items-center justify-center rounded-pill bg-surface-low px-5 py-2.5 text-body-bold font-body-bold text-default-font cursor-pointer hover:bg-surface-container">
                            Cancelar
                        </button>
                        <button type="submit"
                                class="flex items-center justify-center rounded-pill bg-brand-primary px-5 py-2.5 text-body-bold font-body-bold text-on-brand-primary cursor-pointer hover:opacity-90">
                            Confirmar entrada
                        </button>
                    </div>
                </form>
            </x-ui.modal>
        @endfuncion
    @endpermiso

    {{-- Modal Caja POS (Subframe ModalCajaPos.tsx) --}}
    @permiso('ventas.crear')
        @funcion('ventas')
            <x-ui.modal id="caja-pos"
                        titulo="Caja POS {{ $resumen['turno_abierto_actual'] ? '· Turno #'.$resumen['turno_abierto_actual']->id : '' }}"
                        subtitulo="Moneda {{ $personal?->organizacion?->moneda ?? 'PEN' }} · Calculadora rápida de ticket"
                        maxWidth="max-w-[920px]">
                <div x-data="{
                    q: '',
                    items: @js($productosRapidos->map(fn ($p) => ['id' => $p->id, 'nombre' => $p->nombre, 'sku' => $p->sku, 'precio' => (int) $p->precio_centimos])),
                    carrito: [],
                    agregar(p) {
                        const found = this.carrito.find(i => i.id === p.id);
                        if (found) found.qty++;
                        else this.carrito.push({ ...p, qty: 1 });
                    },
                    quitar(id) { this.carrito = this.carrito.filter(i => i.id !== id); },
                    get total() { return this.carrito.reduce((s, i) => s + i.precio * i.qty, 0); },
                    fmt(c) { return 'S/ ' + (c / 100).toFixed(2); }
                }" class="flex w-full items-start gap-6 mobile:flex-col">
                    <div class="flex flex-col items-start gap-4 self-stretch grow">
                        <input type="search" x-model="q"
                               placeholder="Buscar por SKU o nombre..."
                               class="w-full rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-2.5 text-body font-body text-default-font outline-none placeholder:text-[#a3a3a3]">
                        <div class="grid w-full grid-cols-2 items-stretch gap-3 max-h-72 overflow-y-auto">
                            <template x-for="p in items.filter(i => i.nombre.toLowerCase().includes(q.toLowerCase()) || (i.sku || '').toLowerCase().includes(q.toLowerCase()))" :key="p.id">
                                <button type="button" @click="agregar(p)"
                                        class="flex flex-col items-start gap-1 rounded-card bg-surface-low px-4 py-4 text-left cursor-pointer hover:bg-surface-container">
                                    <span class="w-full text-body-bold font-body-bold text-default-font" x-text="p.nombre"></span>
                                    <span class="w-full text-caption font-caption text-subtext-color">
                                        <span x-text="p.sku || 'SKU'"></span> · <span x-text="fmt(p.precio)"></span>
                                    </span>
                                </button>
                            </template>
                            <p x-show="items.length === 0" class="col-span-2 py-6 text-center text-caption font-caption text-subtext-color">
                                No hay productos activos registrados todavía.
                            </p>
                        </div>
                    </div>

                    <div class="flex w-72 flex-none flex-col items-start justify-between gap-4 self-stretch rounded-card bg-surface-low px-5 py-5 mobile:w-full">
                        <div class="flex w-full flex-col items-start gap-3">
                            <span class="w-full text-title-medium font-title-medium text-default-font">Ticket actual</span>
                            <template x-for="c in carrito" :key="c.id">
                                <div class="flex w-full items-center justify-between gap-2">
                                    <span class="text-body font-body text-default-font truncate" x-text="c.qty + 'x ' + c.nombre"></span>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <span class="text-body-bold font-body-bold text-default-font" x-text="fmt(c.precio * c.qty)"></span>
                                        <button type="button" @click="quitar(c.id)" class="text-subtext-color hover:text-default-font">&times;</button>
                                    </div>
                                </div>
                            </template>
                            <p x-show="carrito.length === 0" class="py-4 text-caption font-caption text-subtext-color">Selecciona productos del catálogo.</p>
                        </div>

                        <div class="flex w-full flex-col items-start gap-3 border-t border-solid border-surface-high pt-3">
                            <div class="flex w-full items-center justify-between">
                                <span class="text-body-bold font-body-bold text-default-font">Total a cobrar</span>
                                <span class="text-headline-small font-headline-small text-default-font" x-text="fmt(total)"></span>
                            </div>
                            <button type="button" @click="$dispatch('cerrar-modal', 'caja-pos')"
                                    class="flex h-11 w-full items-center justify-center rounded-pill bg-brand-primary px-4 text-body-bold font-body-bold text-on-brand-primary cursor-pointer hover:opacity-90">
                                Cerrar vista previa
                            </button>
                        </div>
                    </div>
                </div>
            </x-ui.modal>
        @endfuncion
    @endpermiso
@endpush
