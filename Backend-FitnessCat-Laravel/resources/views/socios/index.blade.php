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
    <div class="w-full rounded-card bg-surface-lowest px-3.5 py-2.5">
        <form method="GET" action="{{ route('socios.index') }}" class="flex flex-wrap items-center gap-2">
            <input type="search" name="q" value="{{ $filtros['q'] }}" placeholder="Buscar por nombre, N° de socio o correo..."
                   aria-label="Buscar socio"
                   class="min-w-52 flex-1 rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">
            @if ($filtros['q'] !== '')
                <a href="{{ route('socios.index', ['vigencia' => $filtros['vigencia'], 'estado' => $filtros['estado']]) }}"
                   title="Limpiar búsqueda"
                   class="rounded-pill bg-surface-low px-3 py-1.5 text-caption font-caption text-subtext-color hover:bg-surface-container">
                    × Limpiar
                </a>
            @endif

            <select name="vigencia" onchange="this.form.submit()"
                    class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                <option value="todos" @selected($filtros['vigencia'] === 'todos')>Todas las vigencias</option>
                <option value="vigente" @selected($filtros['vigencia'] === 'vigente')>Con membresía vigente</option>
                <option value="sin_membresia" @selected($filtros['vigencia'] === 'sin_membresia')>Sin membresía vigente</option>
            </select>

            <select name="estado" onchange="this.form.submit()"
                    class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                <option value="activos" @selected($filtros['estado'] === 'activos')>Activos</option>
                <option value="inactivos" @selected($filtros['estado'] === 'inactivos')>Inactivos</option>
                <option value="todos" @selected($filtros['estado'] === 'todos')>Todos</option>
            </select>

            <button type="submit" class="rounded-pill bg-surface-container px-4 py-1.5 text-caption font-caption text-default-font cursor-pointer hover:bg-surface-high">
                Buscar
            </button>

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

            <ul class="w-full overflow-hidden rounded-card bg-surface-lowest divide-y divide-surface-high/60">
                @foreach ($socios as $socio)
                    @php
                        $membresiaActiva = $socio->membresias->first(fn ($m) => $m->cancelado_en === null && $m->fecha_inicio->toDateString() <= $hoy && $m->fin_exclusivo->toDateString() > $hoy && !$m->pausada($hoy));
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
                                    'ring-success-text/70' => $socio->desactivado_en === null && $membresiaActiva,
                                    'ring-alert-text/70' => $socio->desactivado_en === null && ! $membresiaActiva,
                                    'ring-error-text/50 opacity-60' => $socio->desactivado_en !== null,
                                ])>
                                    {{ $iniciales }}
                                </span>

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <p class="truncate text-body-bold font-body-bold text-default-font">{{ $socio->nombre_completo }}</p>
                                        <span class="hidden shrink-0 font-mono text-[11px] text-subtext-color sm:inline">N° {{ $socio->numero_socio }}</span>
                                    </div>
                                    <p class="truncate text-caption font-caption text-subtext-color">
                                        <span class="font-mono sm:hidden">N° {{ $socio->numero_socio }} · </span>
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
                        <div class="flex shrink-0 items-center gap-2">
                            @if ($socio->desactivado_en !== null)
                                <span class="rounded-pill bg-error-bg px-2.5 py-0.5 text-[11px] font-caption text-error-text">Inactivo</span>
                            @elseif ($membresiaActiva)
                                <span class="rounded-pill bg-success-bg px-2.5 py-0.5 text-[11px] font-caption text-success-text">Vigente</span>
                            @else
                                <span class="rounded-pill bg-alert-bg px-2.5 py-0.5 text-[11px] font-caption text-alert-text">Sin plan</span>
                            @endif

                            @permiso('membresias.renovar')
                                <button type="button"
                                        @click='abrirRenovar(@json($datosSocio))'
                                        class="hidden rounded-pill bg-surface-container px-3 py-1 text-caption font-caption text-default-font cursor-pointer hover:bg-surface-high sm:inline-flex">
                                    {{ $membresiaActiva ? 'Renovar' : 'Asignar' }}
                                </button>
                            @endpermiso

                            <button type="button"
                                    @click='abrirDetalle(@json($datosSocio))'
                                    title="Ver carnet QR y detalle"
                                    class="rounded-pill bg-surface-low px-3 py-1 text-caption font-caption text-default-font cursor-pointer hover:bg-surface-container">
                                QR
                            </button>

                            <a href="{{ route('socios.show', $socio->id) }}"
                               class="rounded-pill bg-brand-primary px-3 py-1 text-caption font-caption text-on-brand-primary hover:opacity-90">
                                Ficha
                            </a>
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
                    class="fc-drawer w-full max-w-md flex-col justify-between overflow-y-auto bg-surface-lowest p-6 text-default-font shadow-2xl">
                <div class="flex flex-col gap-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <span class="grid size-12 shrink-0 place-items-center rounded-pill bg-brand-primary text-body-bold font-body-bold text-on-brand-primary"
                                  x-text="socioActivo?.iniciales"></span>
                            <div>
                                <h1 id="drawer-socio-titulo" class="text-title-large font-title-large text-default-font" x-text="socioActivo?.nombre"></h1>
                                <p class="font-mono text-caption text-subtext-color">
                                    Socio N° <span x-text="socioActivo?.numero"></span> · Alta <span x-text="socioActivo?.alta"></span>
                                </p>
                            </div>
                        </div>
                        <button type="button" @click="cerrarDetalle()" autofocus aria-label="Cerrar"
                                class="flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-pill bg-surface-low text-body-bold text-default-font hover:bg-surface-container">
                            ✕
                        </button>
                    </div>

                    <template x-if="socioActivo && !socioActivo.activo">
                        <div class="rounded-2xl bg-error-bg px-4 py-3 text-error-text">
                            <p class="text-body-bold font-body-bold">Socio inactivo</p>
                            <p class="text-caption font-caption">Puedes reactivarlo desde su ficha completa.</p>
                        </div>
                    </template>

                    <template x-if="socioActivo && socioActivo.activo && socioActivo.plan">
                        <div class="flex items-center justify-between rounded-2xl bg-success-bg px-4 py-3 text-success-text">
                            <div>
                                <p class="text-body-bold font-body-bold" x-text="socioActivo.plan"></p>
                                <p class="text-caption font-caption">
                                    Vigente del <span x-text="socioActivo.vigencia_desde"></span> al <span x-text="socioActivo.vigencia_hasta"></span>
                                </p>
                            </div>
                            <span class="rounded-pill bg-surface-lowest px-2.5 py-0.5 text-[11px] font-caption text-success-text">Vigente</span>
                        </div>
                    </template>

                    <template x-if="socioActivo && socioActivo.activo && !socioActivo.plan">
                        <div class="flex items-center justify-between gap-3 rounded-2xl bg-alert-bg px-4 py-3 text-alert-text">
                            <div>
                                <p class="text-body-bold font-body-bold">Sin membresía vigente</p>
                                <p class="text-caption font-caption">Asigna una tarifa para habilitar su acceso.</p>
                            </div>
                            @permiso('membresias.renovar')
                                <button type="button" @click="abrirRenovar(socioActivo)"
                                        class="shrink-0 rounded-pill bg-brand-primary px-3.5 py-1.5 text-caption font-caption text-on-brand-primary cursor-pointer hover:opacity-90">
                                    Asignar
                                </button>
                            @endpermiso
                        </div>
                    </template>

                    <div class="rounded-2xl bg-surface-low p-4">
                        <p class="mb-2 text-label-medium font-label-medium uppercase text-subtext-color">Contacto</p>
                        <dl class="space-y-2">
                            <div>
                                <dt class="text-[11px] text-subtext-color">Teléfono</dt>
                                <dd class="text-body-bold font-body-bold text-default-font" x-text="socioActivo?.telefono"></dd>
                            </div>
                            <div>
                                <dt class="text-[11px] text-subtext-color">Correo electrónico</dt>
                                <dd class="break-all text-body-bold font-body-bold text-default-font" x-text="socioActivo?.correo"></dd>
                            </div>
                        </dl>
                    </div>

                    <div class="flex items-center justify-between gap-4 rounded-2xl bg-surface-low p-4">
                        <img :src="socioActivo?.qr_url" alt="Carnet QR" class="size-28 rounded-xl bg-white p-1.5">
                        <div class="flex flex-col items-end gap-2">
                            <span class="text-label-medium font-label-medium uppercase text-subtext-color">Carnet QR</span>
                            <span class="font-mono text-caption text-default-font">N° <span x-text="socioActivo?.numero"></span></span>
                            <div class="flex flex-wrap justify-end gap-1.5">
                                <a :href="socioActivo?.qr_descarga_url"
                                   class="rounded-pill bg-surface-lowest px-3.5 py-1.5 text-caption font-caption text-default-font hover:bg-surface-container">
                                    Descargar QR
                                </a>
                                <button type="button"
                                        @click="enviarWhatsApp(socioActivo)"
                                        class="rounded-pill bg-success-bg px-3.5 py-1.5 text-caption font-body-bold text-success-text cursor-pointer hover:opacity-90">
                                    Enviar por WhatsApp
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <footer class="mt-6 flex items-center justify-end gap-2 border-t border-solid border-surface-high pt-4">
                    <a :href="socioActivo?.ficha_url"
                       class="rounded-pill bg-surface-low px-4 py-2 text-caption font-caption text-default-font hover:bg-surface-container">
                        Ver ficha completa
                    </a>
                    @permiso('membresias.renovar')
                        <button type="button" @click="abrirRenovar(socioActivo)"
                                class="rounded-pill bg-brand-primary px-4 py-2 text-caption font-caption text-on-brand-primary cursor-pointer hover:opacity-90">
                            Renovar membresía
                        </button>
                    @endpermiso
                </footer>
            </dialog>
        </div>
    @endif
@endsection

@permiso('membresias.renovar')
    @push('modales')
        <x-ui.modal id="renovar-socio" titulo="Renovar / Asignar Membresía" maxWidth="max-w-[480px]">
            <div x-data="{ socio: null }" x-on:seleccionar-socio-renovar.window="socio = $event.detail">
                <p class="mb-3 text-caption font-caption text-subtext-color" x-show="socio">
                    #<span x-text="socio?.numero"></span> · <span x-text="socio?.nombre"></span>
                </p>

                <form method="POST" action="{{ route('membresias.store') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="clave_solicitud" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="socio_id" :value="socio?.id">
                    <input type="hidden" name="sede_id" value="{{ $sedeActivaId ?? $sedes->first()?->id }}">

                    <x-ui.select name="plan_id" label="Tarifa del gimnasio" required>
                        @foreach ($planes as $plan)
                            <option value="{{ $plan->id }}">
                                {{ $plan->nombre }} · {{ \App\Support\Dinero::formato((int) $plan->precio_centimos) }} ({{ $plan->duracion }} {{ $plan->unidad }})
                            </option>
                        @endforeach
                    </x-ui.select>

                    <x-ui.input name="periodos" label="Cantidad de periodos" type="number" min="1" max="36" value="1" required />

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

                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'renovar-socio')">Cancelar</x-ui.button>
                        <x-ui.button type="submit">Registrar membresía</x-ui.button>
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
                <x-ui.input name="numero_socio" label="Número / Documento de socio" placeholder="Ej. 003 o DNI" required />
                <x-ui.input name="nombre_completo" label="Nombre completo" placeholder="Ej. Valeria Torres" autocomplete="name" required />
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.input name="telefono" label="Teléfono (opcional)" type="tel" inputmode="tel" autocomplete="tel" placeholder="999 000 111" />
                    <x-ui.input name="correo" label="Correo (opcional)" type="email" autocomplete="email" placeholder="valeria@correo.com" />
                </div>
                <div class="flex justify-end gap-3 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-socio')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Guardar socio</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endpush
@endpermiso
