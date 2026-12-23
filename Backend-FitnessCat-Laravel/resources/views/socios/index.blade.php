@extends('layouts.app')
@section('titulo', 'Socios')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Socios</h1>
        </div>
        @permiso('socios.registrar')
            <div class="flex flex-wrap gap-2">
                @permiso('personal.gestionar')
                    @funcion('membresias')
                        <x-ui.button variant="outlined" :href="route('socios.importar')">Importar CSV</x-ui.button>
                    @endfuncion
                @endpermiso
                <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-socio')">Registrar socio</x-ui.button>
            </div>
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-socios')

    {{-- Barra de búsqueda y filtros compacta --}}
    <div class="w-full rounded-card bg-surface-lowest px-3.5 py-2.5 dark:border dark:border-solid dark:border-surface-high">
        <form method="GET" action="{{ route('socios.index') }}" class="flex flex-wrap items-center gap-2">
            <input type="search" name="q" value="{{ $filtros['q'] }}" placeholder="Buscar por nombre, N° de socio o correo..."
                   aria-label="Buscar socio"
                   class="fc-control-sm min-w-52 flex-1 rounded-control-sm px-3.5 py-1.5 text-caption font-caption text-default-font outline-none">

            <select name="vigencia" aria-label="Filtrar por vigencia" onchange="this.form.submit()"
                    class="fc-control-sm rounded-control-sm px-3 py-1.5 text-caption font-caption text-default-font">
                <option value="todos" @selected($filtros['vigencia'] === 'todos')>Todas las vigencias</option>
                <option value="vigente" @selected($filtros['vigencia'] === 'vigente')>Con membresía vigente</option>
                <option value="sin_membresia" @selected($filtros['vigencia'] === 'sin_membresia')>Sin membresía vigente</option>
            </select>

            <select name="estado" aria-label="Filtrar por estado" onchange="this.form.submit()"
                    class="fc-control-sm rounded-control-sm px-3 py-1.5 text-caption font-caption text-default-font">
                <option value="activos" @selected($filtros['estado'] === 'activos')>Activos</option>
                <option value="inactivos" @selected($filtros['estado'] === 'inactivos')>Inactivos</option>
                <option value="todos" @selected($filtros['estado'] === 'todos')>Todos</option>
            </select>

            @if ($filtros['q'] !== '' || $filtros['vigencia'] !== 'todos' || $filtros['estado'] !== 'activos')
                <a href="{{ route('socios.index') }}"
                   title="Limpiar filtros"
                   class="rounded-pill px-3 py-1.5 text-caption font-caption text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                    Limpiar ×
                </a>
            @endif

            <span class="ml-auto px-2 text-caption font-caption text-subtext-color">
                {{ $socios->total() }} {{ $socios->total() === 1 ? 'socio' : 'socios' }}
            </span>
        </form>
    </div>

    @if ($socios->isEmpty())
        <div class="w-full rounded-card bg-surface-lowest p-6">
            <x-ui.empty-state icono="users" titulo="Sin socios registrados" descripcion="Registra tu primer socio para emitir su carnet QR y asignarle una membresía." />
        </div>
    @else
        {{-- Listado compacto de ancho completo estilo M3 con detalle bajo demanda en <dialog> top-layer --}}
        <div class="w-full"
             x-data="{
                 socioActivo: null,
                 abrirDetalle(s) {
                     this.socioActivo = s;
                     const dlg = this.$refs.drawerSocio;
                     if (dlg && !dlg.open) {
                         dlg.removeAttribute('data-closing');
                         dlg.showModal();
                     }
                 },
                 cerrarDetalle() {
                     window.closeTopLayer(this.$refs.drawerSocio);
                 },
                 abrirRenovar(s) {
                     if (this.$refs.drawerSocio?.open) {
                         this.$refs.drawerSocio.close();
                     }
                     this.socioActivo = null;
                     this.$dispatch('seleccionar-socio-renovar', s);
                     this.$dispatch('abrir-modal', 'renovar-socio');
                 },
                 async enviarWhatsApp(s) {
                     if (!s) return;
                     await window.enviarQrPorWhatsApp({
                         qrUrl: s.qr_url,
                         nombre: s.nombre,
                         telefono: s.telefono_raw,
                         gimnasio: s.gimnasio,
                     });
                 }
             }">

            <ul class="w-full overflow-hidden rounded-card bg-surface-lowest divide-y divide-surface-high/60 dark:border dark:border-solid dark:border-surface-high">
                @foreach ($socios as $socio)
                    @php
                        $membresiaActiva = $socio->membresias->first(fn ($m) => $m->cancelado_en === null && $m->fecha_inicio->toDateString() <= $hoy && $m->fin_exclusivo->toDateString() > $hoy && !$m->pausada($hoy));
                        $saldoCentimos = $membresiaActiva ? (int) $membresiaActiva->saldo_centimos : 0;
                        $impedimentoPago = $membresiaActiva?->impedimentoPago($hoy);
                        $partes = preg_split('/\s+/', trim($socio->nombre_completo)) ?: [];
                        $iniciales = strtoupper(mb_substr($partes[0] ?? '?', 0, 1).mb_substr($partes[1] ?? '', 0, 1));
                        $datosSocio = [
                            'id' => $socio->id,
                            'nombre' => $socio->nombre_completo,
                            'iniciales' => $iniciales,
                            'numero' => $socio->numero_socio,
                            'alta' => \Illuminate\Support\Carbon::parse($socio->fecha_alta)->format('d/m/Y'),
                            'telefono' => $socio->telefono ?: 'No registrado',
                            'telefono_raw' => $socio->telefono ?? '',
                            'gimnasio' => $organizacionActual->nombre ?? config('app.name', 'FitnessCat'),
                            'correo' => $socio->correo ?: 'No registrado',
                            'activo' => $socio->desactivado_en === null,
                            'plan' => $membresiaActiva?->plan?->nombre,
                            'vigencia_desde' => $membresiaActiva ? \Illuminate\Support\Carbon::parse($membresiaActiva->fecha_inicio)->format('d/m/Y') : null,
                            'vigencia_hasta' => $membresiaActiva ? \Illuminate\Support\Carbon::parse($membresiaActiva->fin_exclusivo)->subDay()->format('d/m/Y') : null,
                            'saldo_centimos' => $saldoCentimos,
                            'saldo_texto' => $saldoCentimos > 0 ? \App\Support\Dinero::formato($saldoCentimos) : null,
                            'impedimento_pago' => $impedimentoPago,
                            'qr_url' => route('socios.qr', $socio->id),
                            'qr_descarga_url' => route('socios.qr', ['id' => $socio->id, 'descargar' => 1]),
                            'ficha_url' => route('socios.show', $socio->id),
                        ];
                    @endphp

                    <li @class([
                             'flex w-full items-center justify-between gap-4 px-4 py-2.5 transition hover:bg-surface-low',
                             'fc-list-deferred' => $loop->index >= 10,
                         ])>
                        {{-- Leading + Texto principal y secundario + Membresía resumida (abre drawer al hacer clic) --}}
                        <button type="button"
                                @click='abrirDetalle(@json($datosSocio))'
                                class="flex min-w-0 flex-1 items-center justify-between gap-4 text-left cursor-pointer focus:outline-none">
                            <div class="flex min-w-0 flex-1 items-center gap-3">
                                <span @class([
                                    'grid size-9 shrink-0 place-items-center rounded-pill bg-surface-low text-caption font-body-bold text-default-font ring-2',
                                    'ring-success-text/70' => $socio->desactivado_en === null && $membresiaActiva && ! $impedimentoPago,
                                    'ring-alert-text/70' => $socio->desactivado_en === null && (! $membresiaActiva || $impedimentoPago),
                                    'ring-error-text/50 opacity-60' => $socio->desactivado_en !== null,
                                ])>
                                    {{ $iniciales }}
                                </span>

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <p class="truncate text-body-bold font-body-bold text-default-font">{{ $socio->nombre_completo }}</p>
                                        <span class="hidden shrink-0 font-caption text-[11px] tabular-nums text-subtext-color sm:inline">N° {{ $socio->numero_socio }}</span>
                                    </div>
                                    <p class="truncate text-caption font-caption text-subtext-color">
                                        <span class="tabular-nums sm:hidden">N° {{ $socio->numero_socio }} · </span>
                                        {{ $socio->telefono ?: ($socio->correo ?: 'Sin contacto registrado') }}
                                        @if ($socio->telefono && $socio->correo)
                                            · {{ $socio->correo }}
                                        @endif
                                    </p>
                                </div>
                            </div>

                            {{-- Membresía resumida en desktop --}}
                            <div class="hidden shrink-0 flex-col items-end md:flex">
                                @if ($membresiaActiva)
                                    <span class="text-caption font-body-bold text-default-font">{{ $membresiaActiva->plan?->nombre }}</span>
                                    <span class="text-[11px] text-subtext-color">
                                        Hasta {{ \Illuminate\Support\Carbon::parse($membresiaActiva->fin_exclusivo)->subDay()->format('d/m/Y') }}
                                    </span>
                                @else
                                    <span class="text-caption font-caption text-subtext-color">Sin membresía</span>
                                    <span class="text-[11px] text-subtext-color">Alta {{ \Illuminate\Support\Carbon::parse($socio->fecha_alta)->format('d/m/Y') }}</span>
                                @endif
                            </div>
                        </button>

                        {{-- Trailing: Badge estado + acciones rápidas (hermanas del botón de detalle) --}}
                        <div class="flex shrink-0 items-center justify-end gap-2">
                            @if ($socio->desactivado_en !== null)
                                <span class="rounded-pill bg-error-bg px-2.5 py-0.5 text-[11px] font-caption text-error-text">Inactivo</span>
                            @elseif ($membresiaActiva && $impedimentoPago)
                                <span class="rounded-pill bg-alert-bg px-2.5 py-0.5 text-[11px] font-caption text-alert-text">Saldo pendiente</span>
                            @elseif ($membresiaActiva)
                                <span class="rounded-pill bg-success-bg px-2.5 py-0.5 text-[11px] font-caption text-success-text">Vigente</span>
                            @else
                                <span class="rounded-pill bg-alert-bg px-2.5 py-0.5 text-[11px] font-caption text-alert-text">Sin plan</span>
                            @endif

                            @php
                                $personalActual = request()->attributes->get('personal_actual');
                                $puedeCobrarSaldo = $membresiaActiva && $membresiaActiva->saldo_centimos > 0 && ($personalActual?->cubrePermiso('membresias.cobrar') ?? false);
                                $puedeAsignarMembresia = ! $membresiaActiva && $socio->desactivado_en === null && ($personalActual?->cubrePermiso('membresias.renovar') ?? false);
                            @endphp
                            @if ($puedeCobrarSaldo)
                                @funcion('pagos')
                                    <a href="{{ route('pagos.index', ['cobrar' => 'membresia:'.$membresiaActiva->id, 'volver' => 'socio:'.$socio->id]) }}"
                                       class="inline-flex min-h-8 items-center rounded-pill bg-brand-primary px-3 py-1.5 text-caption font-body-bold text-on-brand-primary hover:opacity-90">
                                        Cobrar saldo
                                    </a>
                                @else
                                    <a href="{{ route('socios.show', $socio->id) }}"
                                       class="inline-flex min-h-8 items-center rounded-pill bg-brand-primary px-3 py-1.5 text-caption font-caption text-on-brand-primary hover:opacity-90">
                                        Ficha
                                    </a>
                                @endfuncion
                            @elseif ($puedeAsignarMembresia)
                                <button type="button"
                                        @click='abrirRenovar(@json($datosSocio))'
                                        class="inline-flex min-h-8 items-center rounded-pill bg-brand-primary px-3 py-1.5 text-caption font-body-bold text-on-brand-primary cursor-pointer hover:opacity-90">
                                    Asignar
                                </button>
                            @else
                                <a href="{{ route('socios.show', $socio->id) }}"
                                   class="inline-flex min-h-8 items-center rounded-pill bg-brand-primary px-3 py-1.5 text-caption font-caption text-on-brand-primary hover:opacity-90">
                                    Ficha
                                </a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>

            @if ($socios->hasPages())
                <div class="mt-3 rounded-card bg-surface-lowest px-4 py-2.5">
                    <x-ui.pagination :paginator="$socios" />
                </div>
            @endif

            {{-- Drawer lateral nativo (<dialog> en top-layer con scroll containment y animación @starting-style) --}}
            <dialog x-ref="drawerSocio"
                    closedby="any"
                    aria-labelledby="drawer-socio-titulo"
                    @cancel.prevent="cerrarDetalle()"
                    @close="socioActivo = null"
                    class="fc-drawer w-full max-w-md flex-col overflow-hidden border-l border-solid border-surface-high bg-surface-lowest p-0 text-default-font shadow-[-16px_0_48px_-24px_rgba(0,0,0,0.35)]">
                <div class="flex shrink-0 items-start justify-between gap-3 border-b border-solid border-surface-high px-6 py-4">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="grid size-11 shrink-0 place-items-center rounded-lg bg-brand-primary text-body-bold font-body-bold text-on-brand-primary"
                              x-text="socioActivo?.iniciales"></span>
                        <div class="min-w-0">
                            <h2 id="drawer-socio-titulo" class="truncate text-title-large font-title-large leading-tight text-default-font" x-text="socioActivo?.nombre"></h2>
                            <p class="mt-0.5 text-caption font-caption tabular-nums text-subtext-color">
                                Socio N° <span x-text="socioActivo?.numero"></span> · Alta <span x-text="socioActivo?.alta"></span>
                            </p>
                        </div>
                    </div>
                    <button type="button" @click="cerrarDetalle()" autofocus aria-label="Cerrar"
                            class="flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-lg text-subtext-color transition hover:bg-surface-low hover:text-default-font active:scale-[0.96]">
                        <x-ui.icon name="close" class="text-[20px]" />
                    </button>
                </div>

                <div class="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-6 py-5">

                    <template x-if="socioActivo && !socioActivo.activo">
                        <div class="rounded-xl bg-error-bg px-4 py-3 text-error-text">
                            <p class="text-body-bold font-body-bold">Socio inactivo</p>
                            <p class="text-caption font-caption">Puedes reactivarlo desde su ficha completa.</p>
                        </div>
                    </template>

                    <template x-if="socioActivo && socioActivo.activo && socioActivo.plan && socioActivo.impedimento_pago">
                        <div class="flex items-center justify-between gap-3 rounded-xl bg-alert-bg px-4 py-3 text-alert-text">
                            <div>
                                <p class="text-body-bold font-body-bold" x-text="socioActivo.plan"></p>
                                <p class="text-caption font-caption" x-text="socioActivo.impedimento_pago"></p>
                                <p class="text-caption font-caption" x-show="socioActivo.saldo_texto">
                                    Saldo pendiente · <span x-text="socioActivo.saldo_texto"></span>
                                </p>
                            </div>
                            <span class="shrink-0 rounded-pill bg-surface-lowest px-2.5 py-0.5 text-caption font-caption text-alert-text">Saldo pendiente</span>
                        </div>
                    </template>

                    <template x-if="socioActivo && socioActivo.activo && socioActivo.plan && !socioActivo.impedimento_pago">
                        <div class="flex items-center justify-between gap-3 rounded-xl bg-success-bg px-4 py-3 text-success-text">
                            <div>
                                <p class="text-body-bold font-body-bold" x-text="socioActivo.plan"></p>
                                <p class="text-caption font-caption">
                                    Vigente del <span x-text="socioActivo.vigencia_desde"></span> al <span x-text="socioActivo.vigencia_hasta"></span>
                                </p>
                                <p class="text-caption font-caption" x-show="socioActivo.saldo_centimos > 0 && socioActivo.saldo_texto">
                                    Saldo: <span x-text="socioActivo.saldo_texto"></span>
                                </p>
                            </div>
                            <span class="shrink-0 rounded-pill bg-surface-lowest px-2.5 py-0.5 text-caption font-caption text-success-text">Vigente</span>
                        </div>
                    </template>

                    <template x-if="socioActivo && socioActivo.activo && !socioActivo.plan">
                        <div class="flex items-center justify-between gap-3 rounded-xl bg-alert-bg px-4 py-3 text-alert-text">
                            <div>
                                <p class="text-body-bold font-body-bold">Sin membresía vigente</p>
                                <p class="text-caption font-caption">Asigna una tarifa para habilitar su acceso.</p>
                            </div>
                            @permiso('membresias.renovar')
                                <button type="button" @click="abrirRenovar(socioActivo)"
                                        class="shrink-0 cursor-pointer rounded-pill bg-brand-primary px-3.5 py-1.5 text-caption font-caption text-on-brand-primary hover:opacity-90">
                                    Asignar
                                </button>
                            @endpermiso
                        </div>
                    </template>

                    <section class="border-t border-solid border-surface-high pt-4">
                        <h3 class="text-label-medium font-label-medium text-subtext-color">Contacto</h3>
                        <dl class="mt-2.5 space-y-2.5">
                            <div>
                                <dt class="text-caption font-caption text-subtext-color">Teléfono</dt>
                                <dd class="text-body-bold font-body-bold text-default-font" x-text="socioActivo?.telefono"></dd>
                            </div>
                            <div>
                                <dt class="text-caption font-caption text-subtext-color">Correo electrónico</dt>
                                <dd class="break-all text-body-bold font-body-bold text-default-font" x-text="socioActivo?.correo"></dd>
                            </div>
                        </dl>
                    </section>

                    <section class="flex items-center justify-between gap-4 border-t border-solid border-surface-high pt-4">
                        <template x-if="socioActivo?.qr_url">
                            <img :src="socioActivo.qr_url" width="112" height="112" loading="eager" alt="Carnet QR" class="size-28 rounded-lg border border-solid border-surface-high bg-white p-1.5">
                        </template>
                        <div class="flex flex-col items-end gap-2">
                            <span class="text-label-medium font-label-medium text-subtext-color">Carnet QR</span>
                            <span class="text-caption font-caption tabular-nums text-default-font">N° <span x-text="socioActivo?.numero"></span></span>
                            <div class="flex flex-wrap justify-end gap-1.5">
                                <a :href="socioActivo?.qr_descarga_url"
                                   class="rounded-pill border border-solid border-surface-high bg-surface-lowest px-3.5 py-1.5 text-caption font-caption text-default-font transition hover:bg-surface-low">
                                    Descargar QR
                                </a>
                                <button type="button"
                                        @click="enviarWhatsApp(socioActivo)"
                                        class="cursor-pointer rounded-pill bg-success-bg px-3.5 py-1.5 text-caption font-body-bold text-success-text transition hover:opacity-90">
                                    Enviar por WhatsApp
                                </button>
                            </div>
                        </div>
                    </section>
                </div>

                <div class="flex shrink-0 items-center justify-end gap-2 border-t border-solid border-surface-high px-6 py-4">
                    <a :href="socioActivo?.ficha_url"
                       class="rounded-pill border border-solid border-surface-high bg-surface-lowest px-4 py-2 text-caption font-caption text-default-font transition hover:bg-surface-low">
                        Ver ficha completa
                    </a>
                    @permiso('membresias.renovar')
                        <x-ui.button type="button" @click="abrirRenovar(socioActivo)" class="px-4 py-2 text-caption font-caption">
                            Renovar membresía
                        </x-ui.button>
                    @endpermiso
                </div>
            </dialog>
        </div>
    @endif
@endsection

@permiso('membresias.renovar')
    @push('modales')
        @php
            $planesSocioJs = $planes->map(static fn ($p): array => [
                'id' => (int) $p->id,
                'precio_centimos' => (int) $p->precio_centimos,
            ])->values();
            $turnosSocioJs = $turnosAbiertos->map(static fn ($t): array => [
                'id' => (int) $t->id,
                'sede_id' => (int) $t->sede_id,
                'label' => ($t->puntoVenta?->nombre ?? 'Caja').' · Turno #'.$t->id,
            ])->values();
            $planSocioDefaultId = (string) ($planes->first()?->id ?? '');
        @endphp
        <x-ui.modal id="renovar-socio" titulo="Renovar / Asignar Membresía" maxWidth="max-w-[480px]">
            <div x-data="ventaMembresia({
                     planes: @js($planesSocioJs),
                     turnos: @js($turnosSocioJs),
                     sedeInicial: @js($sedeActivaId ?? $sedes->first()?->id),
                     planInicial: @js($planSocioDefaultId)
                 })"
                 x-on:seleccionar-socio-renovar.window="seleccionarSocio($event.detail)">
                <p class="mb-3 text-caption font-caption text-subtext-color" x-show="socio">
                    #<span x-text="socio?.numero"></span> · <span x-text="socio?.nombre"></span>
                </p>

                <form method="POST" action="{{ route('membresias.store') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="clave_solicitud" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="volver" value="socios">
                    <input type="hidden" name="socio_id" :value="socio?.id">
                    <input type="hidden" name="sede_id" value="{{ $sedeActivaId ?? $sedes->first()?->id }}">

                    <x-ui.select id="renovar-socio-plan" name="plan_id" label="Tarifa del gimnasio" x-model="planId" required>
                        @foreach ($planes as $plan)
                            <option value="{{ $plan->id }}">
                                {{ $plan->nombre }} · {{ \App\Support\Dinero::formato((int) $plan->precio_centimos) }} ({{ $plan->duracion }} {{ $plan->unidad }})
                            </option>
                        @endforeach
                    </x-ui.select>

                    <x-ui.input id="renovar-socio-periodos" name="periodos" label="Cantidad de periodos" type="number" min="1" max="36" value="1" x-model.number="periodos" required />

                    @if ($sedes->count() > 1)
                        <div>
                            <p class="mb-1.5 text-body-bold font-body-bold text-default-font">Sedes habilitadas</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($sedes as $s)
                                    <label class="flex cursor-pointer items-center gap-2 rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                                        <input type="checkbox" name="sede_ids[]" value="{{ $s->id }}" @checked((int) ($sedeActivaId ?? $sedes->first()?->id) === (int) $s->id) class="accent-brand-primary">
                                        <span>{{ $s->nombre }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @include('partials.cobro-membresia-modal', ['turnosAbiertos' => $turnosAbiertos])

                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'renovar-socio')">Cancelar</x-ui.button>
                        <x-ui.button type="submit" x-text="cobrarAhora ? 'Registrar y cobrar' : 'Registrar membresía'">Registrar membresía</x-ui.button>
                    </div>
                </form>
            </div>
        </x-ui.modal>
    @endpush
@endpermiso

@permiso('socios.registrar')
    @push('modales')
        <x-ui.modal id="nuevo-socio" titulo="Registrar Nuevo Socio" subtitulo="Completa los datos para dar de alta al socio" maxWidth="max-w-[460px]">
            <form method="POST" action="{{ route('socios.store') }}" class="space-y-4">
                @csrf
                <x-ui.input id="nuevo-socio-numero" name="numero_socio" label="Número / Documento de socio" placeholder="Ej. 003 o DNI" required />
                <x-ui.input id="nuevo-socio-nombre" name="nombre_completo" label="Nombre completo" placeholder="Ej. Valeria Torres" autocomplete="name" required />
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.input id="nuevo-socio-telefono" name="telefono" label="Teléfono (opcional)" type="tel" inputmode="tel" autocomplete="tel" placeholder="999 000 111" />
                    <x-ui.input id="nuevo-socio-correo" name="correo" label="Correo (opcional)" type="email" autocomplete="email" placeholder="valeria@correo.com" />
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-socio')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Guardar socio</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endpush
@endpermiso
