@extends('layouts.app')
@section('titulo', 'Personal')

@php
    $esErrorGuardadoParaReenviar = $errors->has('correo') && str_contains((string) $errors->first('correo'), 'guardada para reenviar');
    $tabInicial = (
        ($filtros['vista'] ?? '') === 'invitaciones'
        || session('vista_personal') === 'invitaciones'
        || $esErrorGuardadoParaReenviar
    ) ? 'invitaciones' : 'equipo';

    $origenModal = old('_origen_modal');
    $modalReabrir = (
        $errors->any()
        && $origenModal
        && ! ($origenModal === 'invitar-personal' && $esErrorGuardadoParaReenviar)
    ) ? $origenModal : null;

    $invitacionActualizadaId = (int) session('invitacion_actualizada_id');
    $abiertasCount = $invitaciones->count();
    $haySinEnviar = $invitaciones->contains(static fn (array $item): bool => $item['estado'] === 'sin enviar');
    $hayVencidas = $invitaciones->contains(static fn (array $item): bool => $item['estado'] === 'vencida');
    $abrirHistorial = $invitacionActualizadaId > 0 && $invitacionesHistorial->contains(
        static fn (array $item): bool => $item['invitacion']->id === $invitacionActualizadaId
    );

    $numFiltros = ($filtros['estado'] !== 'activos' ? 1 : 0)
        + ($filtros['rol_id'] !== '' ? 1 : 0)
        + ($filtros['sede_id'] !== '' ? 1 : 0)
        + (($filtros['area_id'] ?? '') !== '' ? 1 : 0);
    $hayFiltrosActivos = $numFiltros > 0 || $filtros['q'] !== '';

    $rolesPorId = $roles->keyBy('id');
    $sedesPorId = $sedes->keyBy('id');
    $areasPorId = $areas->keyBy('id');

    $inicialesNombre = static function (string $nombre): string {
        $partes = preg_split('/\s+/u', trim($nombre), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($partes === []) {
            return '?';
        }
        if (count($partes) === 1) {
            return mb_strtoupper(mb_substr($partes[0], 0, 2));
        }

        return mb_strtoupper(mb_substr($partes[0], 0, 1).mb_substr($partes[count($partes) - 1], 0, 1));
    };

    $formatearAsignacion = static function (array $fila) use ($rolesPorId, $sedesPorId, $areasPorId): string {
        $rol = $rolesPorId->get($fila['rol_id'])?->nombre ?? 'Rol no disponible';
        $sede = $fila['sede_id'] ? ($sedesPorId->get($fila['sede_id'])?->nombre ?? 'Sede no disponible') : 'Todas las sedes';
        $area = ! empty($fila['area_id']) ? ($areasPorId->get($fila['area_id'])?->nombre ?? 'Área no disponible') : null;

        return implode(' · ', array_filter([$rol, $sede, $area]));
    };

    $formatearVigencia = static function (string $estado, \Carbon\CarbonInterface $venceEn): string {
        if ($estado === 'sin enviar') {
            return 'Sin enlace activo';
        }

        $ahora = now();
        $minutos = (int) floor($ahora->diffInMinutes($venceEn, false));
        if ($minutos <= 0) {
            $atras = abs($minutos);
            if ($atras < 60) {
                return $atras <= 1 ? 'Caducó hace un momento' : "Caducó hace {$atras} min";
            }
            $horas = (int) floor($atras / 60);
            if ($horas < 48) {
                return "Caducó hace {$horas} h";
            }
            $dias = (int) floor($horas / 24);

            return "Caducó hace {$dias} d";
        }

        if ($minutos < 60) {
            return $minutos === 1 ? 'Queda 1 min' : "Quedan {$minutos} min";
        }
        $horas = (int) ceil($minutos / 60);
        if ($horas < 72) {
            return "Quedan {$horas} h";
        }
        $dias = (int) floor($horas / 24);

        return "Quedan {$dias} d";
    };
@endphp

@section('encabezado')
    <header class="flex w-full flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-headline-small font-headline-small text-default-font">Personal y equipo</h1>
            <p class="text-caption font-caption text-subtext-color tabular-nums">
                {{ $conteosEstado['activos'] }} {{ $conteosEstado['activos'] === 1 ? 'activo' : 'activos' }}
                @if ($abiertasCount > 0)
                    · {{ $abiertasCount }} {{ $abiertasCount === 1 ? 'invitación abierta' : 'invitaciones abiertas' }}
                @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button variant="outlined" @click="$dispatch('abrir-modal', 'nuevo-personal')" class="whitespace-nowrap">
                <x-ui.icon name="plus" class="text-[18px]" />
                <span>Nuevo colaborador</span>
            </x-ui.button>
            <x-ui.button @click="$dispatch('abrir-modal', 'invitar-personal')" class="whitespace-nowrap">
                <x-ui.icon name="mail" class="text-[18px]" />
                <span>Invitar por correo</span>
            </x-ui.button>
        </div>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-equipo')

    <div class="w-full space-y-4"
         x-data="{
             tab: @js($tabInicial),
             seleccionarTab(nombre, enfocar = false) {
                 this.tab = nombre;
                 if (enfocar) {
                     this.$nextTick(() => this.$refs['tab_' + nombre]?.focus());
                 }
             },
             manejarTeclaTab(evento) {
                 const orden = ['equipo', 'invitaciones'];
                 const actual = orden.indexOf(this.tab);
                 if (evento.key === 'ArrowRight') {
                     evento.preventDefault();
                     this.seleccionarTab(orden[(actual + 1) % orden.length], true);
                 } else if (evento.key === 'ArrowLeft') {
                     evento.preventDefault();
                     this.seleccionarTab(orden[(actual - 1 + orden.length) % orden.length], true);
                 } else if (evento.key === 'Home') {
                     evento.preventDefault();
                     this.seleccionarTab(orden[0], true);
                 } else if (evento.key === 'End') {
                     evento.preventDefault();
                     this.seleccionarTab(orden[orden.length - 1], true);
                 }
             },
         }"
         @if ($modalReabrir)
             x-init="$nextTick(() => $dispatch('abrir-modal', @js($modalReabrir)))"
         @endif>

        {{-- Directorio unificado estilo M3 (/pagos & /socios) --}}
        <section class="w-full overflow-hidden rounded-card bg-surface-lowest">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-3">
                <div class="fc-tablist" role="tablist" aria-label="Secciones de personal" @keydown="manejarTeclaTab($event)">
                    <button type="button"
                            role="tab"
                            id="tab-equipo"
                            x-ref="tab_equipo"
                            aria-selected="{{ $tabInicial === 'equipo' ? 'true' : 'false' }}"
                            :aria-selected="tab === 'equipo' ? 'true' : 'false'"
                            :tabindex="tab === 'equipo' ? 0 : -1"
                            @click="seleccionarTab('equipo')"
                            class="fc-tab text-body-bold font-body-bold">
                        <span>Equipo</span>
                        <span class="rounded-pill bg-surface-container px-2 py-0.5 text-caption font-caption text-subtext-color tabular-nums">{{ $conteosEstado['activos'] }}</span>
                    </button>
                    <button type="button"
                            role="tab"
                            id="tab-invitaciones"
                            x-ref="tab_invitaciones"
                            aria-selected="{{ $tabInicial === 'invitaciones' ? 'true' : 'false' }}"
                            :aria-selected="tab === 'invitaciones' ? 'true' : 'false'"
                            :tabindex="tab === 'invitaciones' ? 0 : -1"
                            @click="seleccionarTab('invitaciones')"
                            class="fc-tab text-body-bold font-body-bold">
                        <span>Invitaciones</span>
                        <span class="rounded-pill bg-surface-container px-2 py-0.5 text-caption font-caption text-subtext-color tabular-nums">{{ $abiertasCount }}</span>
                        @if ($haySinEnviar)
                            <span class="size-2 rounded-pill bg-error-text" title="Hay invitaciones sin enviar"></span>
                        @elseif ($hayVencidas)
                            <span class="size-2 rounded-pill bg-alert-text" title="Hay invitaciones vencidas"></span>
                        @endif
                    </button>
                </div>

                <span x-show="tab === 'equipo'" class="text-caption font-caption text-subtext-color tabular-nums">
                    {{ $miembros->total() }} {{ $miembros->total() === 1 ? 'persona' : 'personas' }}
                </span>
            </div>

            {{-- Panel: Equipo --}}
            <div role="tabpanel"
                 aria-labelledby="tab-equipo"
                 @if ($tabInicial !== 'equipo') hidden="until-found" @endif
                 x-effect="if (tab === 'equipo') { $el.removeAttribute('hidden'); } else { $el.setAttribute('hidden', 'until-found'); }"
                 @beforematch="seleccionarTab('equipo')">
                {{-- Búsqueda instantánea + Popover de Filtros (patrón /pagos) --}}
                <form method="GET" action="{{ route('personal.index') }}" role="search" aria-label="Buscar colaboradores"
                      class="flex items-center gap-2 px-5 py-3">
                    <div class="relative min-w-0 flex-1">
                        <x-ui.icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-subtext-color" />
                        <x-ui.input name="q" type="search" aria-label="Buscar colaborador por nombre o correo" :value="$filtros['q']"
                                    class="py-2! pl-10! rounded-pill!" placeholder="Buscar por nombre o correo…"
                                    enterkeyhint="search" autocomplete="off"
                                    @keydown.enter.prevent="$el.form.requestSubmit()"
                                    @input="if (!$el.value && $el.defaultValue) $el.form.requestSubmit()" />
                    </div>

                    <x-ui.button type="button" variant="ghost" popovertarget="filtros-personal" class="min-h-9.5 shrink-0 px-4! py-2!">
                        Filtros
                        @if ($numFiltros > 0)
                            <span class="rounded-pill bg-surface-highest px-1.5 text-caption tabular-nums whitespace-nowrap">{{ $numFiltros }}</span>
                        @endif
                    </x-ui.button>

                    <div id="filtros-personal" popover="auto" role="group" aria-label="Filtros de personal"
                         @change="$el.closest('form').requestSubmit()"
                         class="fc-filter-panel space-y-3 rounded-card border-0 bg-surface-lowest p-4 text-default-font">
                        <x-ui.select id="personal-estado" name="estado" label="Estado" aria-label="Estado"
                                     :options="['activos' => 'Activos (' . $conteosEstado['activos'] . ')', 'inactivos' => 'Inactivos (' . $conteosEstado['inactivos'] . ')', 'todos' => 'Todos (' . $conteosEstado['todos'] . ')']"
                                     :value="$filtros['estado']" />

                        <x-ui.select id="personal-rol" name="rol_id" label="Rol" aria-label="Filtrar por rol" placeholder="Todos los roles"
                                     :options="$roles->pluck('nombre', 'id')->all()" :value="$filtros['rol_id']" />

                        @if ($sedes->count() > 1)
                            <x-ui.select id="personal-sede" name="sede_id" label="Sede" aria-label="Filtrar por sede" placeholder="Todas las sedes"
                                         :options="$sedes->pluck('nombre', 'id')->all()" :value="$filtros['sede_id']" />
                        @endif

                        @if ($incluyeAreas && $areas->isNotEmpty())
                            <x-ui.select id="personal-area" name="area_id" label="Área" aria-label="Filtrar por área" placeholder="Todas las áreas"
                                         :options="$areas->pluck('nombre', 'id')->all()" :value="$filtros['area_id'] ?? ''" />
                        @endif

                        @if ($hayFiltrosActivos)
                            <a class="inline-block text-body font-medium underline underline-offset-4" href="{{ route('personal.index') }}">Limpiar filtros</a>
                        @endif
                    </div>
                </form>

                @if ($miembros->isEmpty())
                    <div class="flex flex-col items-center justify-center gap-2 px-6 py-12 text-center">
                        <span class="grid size-12 place-items-center rounded-pill bg-surface-container text-subtext-color">
                            <x-ui.icon name="users" class="text-[22px]" />
                        </span>
                        <h2 class="text-title-medium font-title-medium text-default-font">Sin colaboradores encontrados</h2>
                        <p class="text-body text-subtext-color">Ajusta los filtros o agrega un nuevo colaborador a tu equipo.</p>
                    </div>
                @else
                    <ul aria-label="Directorio de personal" class="pb-2">
                        @foreach ($miembros as $m)
                            @php
                                $nombre = $m->usuario?->nombre ?? 'Colaborador';
                                $correo = $m->usuario?->correo ?? '';
                                $activo = $m->desactivado_en === null;
                                $esYo = (int) $m->id === (int) $personalActualId;
                                $asignaciones = $m->asignacionesRoles;
                                $visibles = $asignaciones->take(3);
                                $ocultasCount = max(0, $asignaciones->count() - 3);
                                $tituloRoles = $asignaciones->map(static function ($asig) use ($sedes): string {
                                    $partes = [$asig->rol?->nombre ?? 'Rol'];
                                    if (! $asig->sede_id) {
                                        $partes[] = 'Global';
                                    } elseif ($asig->sede && $sedes->count() > 1) {
                                        $partes[] = $asig->sede->nombre;
                                    }
                                    if ($asig->area) {
                                        $partes[] = $asig->area->nombre;
                                    }

                                    return implode(' · ', $partes);
                                })->join(', ');

                                if ($m->tieneAccesoATodasLasSedes()) {
                                    $sedesTexto = $sedes->count() <= 1 ? ($sedes->first()?->nombre ?? 'Sede principal') : 'Todas las sedes';
                                } else {
                                    $nombresSedes = $m->sedes->pluck('nombre')->values();
                                    $sedesTexto = $nombresSedes->take(2)->join(', ') ?: 'Sin sede';
                                    if ($nombresSedes->count() > 2) {
                                        $sedesTexto .= ' +'.($nombresSedes->count() - 2);
                                    }
                                }
                            @endphp
                            <li class="flex flex-wrap items-center justify-between gap-4 px-5 py-3.5 transition hover:bg-surface-container/35">
                                <div class="flex min-w-0 flex-1 items-center gap-3.5">
                                    <span @class([
                                        'grid size-10 shrink-0 place-items-center rounded-pill bg-surface-container text-caption font-body-bold text-default-font ring-2',
                                        'ring-success-text/60' => $activo,
                                        'ring-error-text/50 opacity-60' => ! $activo,
                                    ])>
                                        {{ $inicialesNombre($nombre) }}
                                    </span>

                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="truncate text-body-bold font-body-bold text-default-font">{{ $nombre }}</span>
                                            @if ($esYo)
                                                <x-ui.badge tono="gris">Tú</x-ui.badge>
                                            @endif
                                            @if (! $activo)
                                                <x-ui.badge tono="rojo">Inactivo</x-ui.badge>
                                            @endif
                                        </div>
                                        <p class="truncate text-caption text-subtext-color">
                                            {{ $correo }} · {{ $sedesTexto }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center gap-3">
                                    @if ($asignaciones->isEmpty())
                                        <span class="text-caption text-subtext-color">Sin roles</span>
                                    @else
                                        <div class="flex flex-wrap items-center gap-1.5" title="{{ $tituloRoles }}">
                                            @foreach ($visibles as $asig)
                                                <x-ui.badge tono="azul">
                                                    {{ $asig->rol?->nombre }}@if (!$asig->sede_id) · Global @endif @if ($asig->sede && $sedes->count() > 1) · {{ $asig->sede->codigo ?: $asig->sede->nombre }} @endif @if ($asig->area) · {{ $asig->area->nombre }} @endif
                                                </x-ui.badge>
                                            @endforeach
                                            @if ($ocultasCount > 0)
                                                <x-ui.badge tono="gris">+{{ $ocultasCount }} más</x-ui.badge>
                                            @endif
                                        </div>
                                    @endif

                                    <div class="flex items-center gap-1.5">
                                        <button type="button"
                                                @click="$dispatch('abrir-modal', 'editar-personal-{{ $m->id }}')"
                                                class="cursor-pointer rounded-pill bg-surface-container px-3.5 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-high active:scale-[0.98]">
                                            Editar
                                        </button>
                                        @if (! $esYo)
                                            <form method="POST"
                                                  action="{{ route('personal.estado', $m->id) }}"
                                                  @if ($activo)
                                                      data-confirmar="El colaborador perderá acceso inmediatamente hasta que lo reactives."
                                                      data-confirmar-titulo="¿Desactivar a {{ $nombre }}?"
                                                      data-confirmar-boton="Sí, desactivar"
                                                  @endif>
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="activo" value="{{ $activo ? 0 : 1 }}">
                                                <x-ui.button type="submit"
                                                             :variant="$activo ? 'ghost' : 'tonal'"
                                                             class="px-3.5 py-1.5 text-caption font-caption"
                                                             data-loading-text="{{ $activo ? 'Desactivando...' : 'Reactivando...' }}">
                                                    {{ $activo ? 'Desactivar' : 'Reactivar' }}
                                                </x-ui.button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            </li>

                            @push('modales')
                                <x-ui.modal id="editar-personal-{{ $m->id }}" titulo="Editar colaborador" subtitulo="{{ $m->usuario?->nombre }}">
                                    <form method="POST" action="{{ route('personal.update', $m->id) }}" class="space-y-4">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="_origen_modal" value="editar-personal-{{ $m->id }}">
                                        @include('personal.asignaciones', ['miembro' => $m, 'origen' => 'editar-personal-'.$m->id])
                                        <div class="flex justify-end gap-2 pt-2">
                                            <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-personal-{{ $m->id }}')">Cancelar</x-ui.button>
                                            <x-ui.button type="submit" data-loading-text="Guardando...">Guardar</x-ui.button>
                                        </div>
                                    </form>
                                </x-ui.modal>
                            @endpush
                        @endforeach
                    </ul>

                    @if ($miembros->hasPages())
                        <div class="px-5 py-4">
                            <x-ui.pagination :paginator="$miembros" />
                        </div>
                    @endif
                @endif
            </div>

            {{-- Panel: Invitaciones --}}
            <div role="tabpanel"
                 aria-labelledby="tab-invitaciones"
                 @if ($tabInicial !== 'invitaciones') hidden="until-found" @endif
                 x-effect="if (tab === 'invitaciones') { $el.removeAttribute('hidden'); } else { $el.setAttribute('hidden', 'until-found'); }"
                 @beforematch="seleccionarTab('invitaciones')">
                @if ($invitaciones->isEmpty())
                    <div class="flex flex-col items-center justify-center gap-3 px-6 py-12 text-center">
                        <span class="grid size-12 place-items-center rounded-pill bg-surface-container text-subtext-color">
                            <x-ui.icon name="mail" class="text-[22px]" />
                        </span>
                        <div class="max-w-md space-y-1">
                            <h2 class="text-title-medium font-title-medium text-default-font">Sin invitaciones abiertas</h2>
                            <p class="text-body text-subtext-color">Las invitaciones pendientes de respuesta aparecerán aquí con su estado de envío y vigencia.</p>
                        </div>
                        <x-ui.button variant="tonal" @click="$dispatch('abrir-modal', 'invitar-personal')" class="mt-1 whitespace-nowrap">
                            Invitar por correo
                        </x-ui.button>
                    </div>
                @else
                    <div x-data="{
                             busquedaInv: '',
                             filtroEstadoInv: 'todas',
                             coincide(correo, estado) {
                                 const q = this.busquedaInv.trim().toLowerCase();
                                 const okTexto = !q || correo.includes(q);
                                 const okEstado = this.filtroEstadoInv === 'todas' || this.filtroEstadoInv === estado;
                                 return okTexto && okEstado;
                             }
                         }">
                        @if ($invitaciones->count() > 5)
                            <div class="flex flex-wrap items-center gap-2 px-5 py-3">
                                <div class="relative min-w-48 flex-1">
                                    <x-ui.icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-[16px] text-subtext-color" />
                                    <input type="search"
                                           x-model="busquedaInv"
                                           aria-label="Buscar invitación por correo"
                                           placeholder="Buscar por correo..."
                                           class="w-full rounded-pill bg-surface-low py-1.5 pl-9 pr-4 text-caption text-default-font transition">
                                </div>
                                <select x-model="filtroEstadoInv"
                                        aria-label="Filtrar invitaciones por estado"
                                        class="rounded-pill bg-surface-low px-3.5 py-1.5 text-caption text-default-font">
                                    <option value="todas">Todas</option>
                                    <option value="pendiente">Enviadas</option>
                                    <option value="vencida">Vencidas</option>
                                    <option value="sin enviar">Sin enviar</option>
                                </select>
                            </div>
                        @endif

                        <ul aria-label="Invitaciones abiertas" class="pb-2">
                            @foreach ($invitaciones as $item)
                                @php
                                    $inv = $item['invitacion'];
                                    $recienActualizada = $invitacionActualizadaId === (int) $inv->id;
                                    $etiquetaFechaEnvio = $item['estado'] === 'sin enviar'
                                        ? 'Último intento'
                                        : ($item['reenvios'] > 0 ? 'Último envío' : 'Enviada el');
                                    $labelReenviar = match ($item['estado']) {
                                        'sin enviar' => 'Reintentar envío',
                                        'vencida' => 'Renovar y reenviar',
                                        default => 'Reenviar',
                                    };
                                    $loadingReenviar = match ($item['estado']) {
                                        'sin enviar' => 'Reintentando...',
                                        'vencida' => 'Renovando...',
                                        default => 'Reenviando...',
                                    };
                                @endphp
                                <li x-show="coincide(@js(strtolower($inv->correo)), @js($item['estado']))"
                                    @class([
                                        'flex flex-wrap items-center justify-between gap-4 px-5 py-3.5 transition hover:bg-surface-container/35',
                                        'bg-success-bg/35' => $recienActualizada,
                                    ])>
                                    <div class="min-w-0 flex-1 space-y-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="break-all text-body-bold font-body-bold text-default-font">{{ $inv->correo }}</span>
                                            @if ($recienActualizada)
                                                <x-ui.badge tono="verde">{{ $item['reenvios'] > 0 ? 'Enlace renovado' : 'Recién enviada' }}</x-ui.badge>
                                            @endif
                                        </div>
                                        <p class="text-caption text-subtext-color">
                                            Por {{ $item['invitador_nombre'] }}
                                            @foreach ($inv->asignaciones as $fila)
                                                · {{ $formatearAsignacion($fila) }}
                                            @endforeach
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-4">
                                        <div class="space-y-0.5 text-left sm:text-right">
                                            <div class="flex items-center gap-2 sm:justify-end">
                                                <x-ui.badge :tono="$item['tono_estado']">{{ $item['etiqueta_estado'] }}</x-ui.badge>
                                                <span class="text-caption text-default-font tabular-nums">
                                                    {{ $etiquetaFechaEnvio }} {{ $item['enviada_en']->timezone('America/Lima')->format('d/m H:i:s') }}
                                                </span>
                                            </div>
                                            <p class="text-caption text-subtext-color tabular-nums">
                                                {{ $item['detalle_estado'] }} · {{ $inv->vence_en->timezone('America/Lima')->format('d/m/Y H:i') }} (Lima) · {{ $formatearVigencia($item['estado'], $inv->vence_en) }}
                                            </p>
                                        </div>

                                        <div class="flex flex-wrap items-center gap-2">
                                            <form method="POST" action="{{ route('invitaciones.reenviar', $inv->id) }}">
                                                @csrf
                                                <x-ui.button type="submit"
                                                             variant="secondary"
                                                             class="px-3.5 py-1.5 text-caption font-caption"
                                                             title="Genera un nuevo enlace e invalida el anterior"
                                                             data-loading-text="{{ $loadingReenviar }}">
                                                    {{ $labelReenviar }}
                                                </x-ui.button>
                                            </form>
                                            <form method="POST"
                                                  action="{{ route('invitaciones.cancelar', $inv->id) }}"
                                                  data-confirmar="El enlace enviado a {{ $inv->correo }} dejará de funcionar de inmediato."
                                                  data-confirmar-titulo="¿Cancelar invitación?"
                                                  data-confirmar-boton="Sí, cancelar">
                                                @csrf
                                                @method('DELETE')
                                                <x-ui.button type="submit"
                                                             variant="danger"
                                                             class="px-3.5 py-1.5 text-caption font-caption"
                                                             data-loading-text="Cancelando...">
                                                    Cancelar
                                                </x-ui.button>
                                            </form>
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </section>

        {{-- Historial reciente fuera de la tarjeta principal cuando está en la pestaña de invitaciones --}}
        @if ($invitacionesHistorial->isNotEmpty())
            <div x-show="tab === 'invitaciones'">
                <details class="fc-disclosure rounded-card bg-surface-lowest px-5 py-4" @if ($abrirHistorial) open @endif>
                    <summary class="text-body-bold font-body-bold text-default-font">
                        <span>Historial reciente ({{ $invitacionesHistorial->count() }})</span>
                    </summary>
                    <ul aria-label="Historial reciente de invitaciones" class="mt-3 space-y-1">
                        @foreach ($invitacionesHistorial as $item)
                            @php
                                $inv = $item['invitacion'];
                                $destacada = $invitacionActualizadaId === (int) $inv->id;
                            @endphp
                            <li @class([
                                'flex flex-wrap items-center justify-between gap-4 rounded-2xl px-3 py-3 transition hover:bg-surface-container/35',
                                'bg-surface-container/55' => $destacada,
                            ])>
                                <div class="min-w-0 flex-1 space-y-0.5">
                                    <span class="break-all text-body-bold font-body-bold text-default-font">{{ $inv->correo }}</span>
                                    <p class="text-caption text-subtext-color">
                                        Por {{ $item['invitador_nombre'] }}
                                        @foreach ($inv->asignaciones as $fila)
                                            · {{ $formatearAsignacion($fila) }}
                                        @endforeach
                                    </p>
                                </div>
                                <div class="flex flex-wrap items-center gap-3">
                                    <div class="space-y-0.5 text-left sm:text-right">
                                        <div class="flex items-center gap-2 sm:justify-end">
                                            <x-ui.badge :tono="$item['tono_estado']">{{ $item['etiqueta_estado'] }}</x-ui.badge>
                                            @if ($item['cerrada_en'])
                                                <span class="text-caption text-default-font tabular-nums">{{ $item['cerrada_en']->timezone('America/Lima')->format('d/m/Y H:i') }} (Lima)</span>
                                            @endif
                                        </div>
                                        <p class="text-caption text-subtext-color">{{ $item['detalle_estado'] }}</p>
                                    </div>
                                    @if ($item['puede_reinvitar'])
                                        <button type="button"
                                                @click="$dispatch('prefill-invitacion', { correo: @js($inv->correo) }); $dispatch('abrir-modal', 'invitar-personal')"
                                                class="cursor-pointer rounded-pill bg-surface-container px-3.5 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-high active:scale-[0.98]">
                                            Invitar de nuevo
                                        </button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </details>
            </div>
        @endif
    </div>
@endsection

@push('modales')
    <x-ui.modal id="invitar-personal" titulo="Invitar por correo" subtitulo="El enlace dura {{ config('fitnesscat.invitacion_horas') }} horas. La invitación no concede acceso.">
        <form method="POST"
              action="{{ route('invitaciones.store') }}"
              class="flex flex-col gap-4"
              x-data="{ correoInv: @js(old('_origen_modal') === 'invitar-personal' ? (string) old('correo', '') : '') }"
              x-on:prefill-invitacion.window="correoInv = $event.detail.correo || ''">
            @csrf
            <input type="hidden" name="_origen_modal" value="invitar-personal">

            @if (! $correoConfigurado)
                <p class="rounded-2xl bg-alert-bg px-3.5 py-2.5 text-caption text-alert-text" role="status">
                    El envío de correo no está configurado en este entorno. La invitación quedará guardada en estado Sin enviar.
                </p>
            @endif

            <x-ui.input id="correo-invitacion" name="correo" label="Correo del destinatario" type="email" x-model="correoInv" required />
            @include('personal.asignaciones', ['miembro' => null, 'origen' => 'invitar-personal'])
            <div class="flex justify-end gap-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'invitar-personal')">Cancelar</x-ui.button>
                <x-ui.button type="submit" data-loading-text="Enviando...">Enviar invitación</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal id="nuevo-personal" titulo="Agregar colaborador" subtitulo="Asigna roles por sede o área" maxWidth="max-w-[460px]">
        <form method="POST" action="{{ route('personal.store') }}" class="flex w-full flex-col gap-4">
            @csrf
            <input type="hidden" name="_origen_modal" value="nuevo-personal">
            <x-ui.input name="nombre" label="Nombre completo" placeholder="Ej. Ana Ruiz" required />
            <x-ui.input name="correo" label="Correo electrónico" type="email" placeholder="ana@tugimnasio.com" required />
            <x-ui.input name="contrasena" label="Contraseña inicial" type="password"
                        hint="Solo para cuentas nuevas. Para vincular una cuenta existente, usa Invitar por correo." />

            @include('personal.asignaciones', ['miembro' => null, 'origen' => 'nuevo-personal'])
            <div class="flex w-full items-center justify-end gap-3 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-personal')">Cancelar</x-ui.button>
                <x-ui.button type="submit" data-loading-text="Guardando...">Guardar colaborador</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
@endpush
