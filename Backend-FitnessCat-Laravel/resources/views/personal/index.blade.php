@extends('layouts.app')
@section('titulo', 'Personal')

@section('encabezado')
    <header class="flex w-full flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Equipo</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Personal y equipo</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button variant="outlined" @click="$dispatch('abrir-modal', 'nuevo-personal')">Nuevo colaborador</x-ui.button>
            <x-ui.button @click="$dispatch('abrir-modal', 'invitar-personal')">Invitar por correo</x-ui.button>
        </div>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-equipo')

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

        $hayFiltrosActivos = $filtros['q'] !== ''
            || $filtros['sede_id'] !== ''
            || $filtros['rol_id'] !== ''
            || ($filtros['area_id'] ?? '') !== '';

        $baseFiltros = array_filter([
            'q' => $filtros['q'],
            'sede_id' => $filtros['sede_id'],
            'rol_id' => $filtros['rol_id'],
            'area_id' => $filtros['area_id'] ?? '',
        ], static fn ($valor): bool => $valor !== '' && $valor !== null);

        $rolesPorId = $roles->keyBy('id');
        $sedesPorId = $sedes->keyBy('id');
        $areasPorId = $areas->keyBy('id');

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

        {{-- Pestañas accesibles (Equipo / Invitaciones) --}}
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

        {{-- Panel: Equipo --}}
        <div role="tabpanel"
             aria-labelledby="tab-equipo"
             @if ($tabInicial !== 'equipo') hidden="until-found" @endif
             x-effect="if (tab === 'equipo') { $el.removeAttribute('hidden'); } else { $el.setAttribute('hidden', 'until-found'); }"
             @beforematch="seleccionarTab('equipo')">
            <div class="space-y-4">
                {{-- Barra de búsqueda y filtros --}}
                <search class="block w-full">
                    <div class="w-full space-y-3 rounded-card bg-surface-lowest px-4 py-3.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <nav aria-label="Filtrar por estado" class="flex flex-wrap items-center gap-1.5">
                                @foreach ([
                                    ['id' => 'activos', 'etiqueta' => 'Activos', 'conteo' => $conteosEstado['activos']],
                                    ['id' => 'inactivos', 'etiqueta' => 'Inactivos', 'conteo' => $conteosEstado['inactivos']],
                                    ['id' => 'todos', 'etiqueta' => 'Todos', 'conteo' => $conteosEstado['todos']],
                                ] as $opcionEstado)
                                    @php
                                        $esEstadoActivo = $filtros['estado'] === $opcionEstado['id'];
                                        $urlEstado = route('personal.index', array_merge($baseFiltros, ['estado' => $opcionEstado['id']]));
                                    @endphp
                                    <a href="{{ $urlEstado }}"
                                       @class([
                                           'inline-flex items-center gap-1.5 rounded-pill px-3 py-1 text-caption font-caption transition active:scale-[0.98]',
                                           'bg-brand-primary text-on-brand-primary' => $esEstadoActivo,
                                           'bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font' => ! $esEstadoActivo,
                                       ])
                                       @if ($esEstadoActivo) aria-current="page" @endif>
                                        <span>{{ $opcionEstado['etiqueta'] }}</span>
                                        <span class="tabular-nums opacity-80">{{ $opcionEstado['conteo'] }}</span>
                                    </a>
                                @endforeach
                            </nav>

                            <span class="text-caption font-caption text-subtext-color tabular-nums">
                                {{ $miembros->total() }} {{ $miembros->total() === 1 ? 'persona' : 'personas' }}
                            </span>
                        </div>

                        <form method="GET" action="{{ route('personal.index') }}" class="flex flex-wrap items-center gap-2">
                            <input type="hidden" name="estado" value="{{ $filtros['estado'] }}">
                            <div class="relative min-w-52 flex-1">
                                <input type="search"
                                       name="q"
                                       value="{{ $filtros['q'] }}"
                                       aria-label="Buscar colaborador por nombre o correo"
                                       placeholder="Buscar por nombre o correo..."
                                       class="w-full rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-2 text-caption font-caption text-default-font transition focus:border-brand-primary">
                            </div>

                            @if ($sedes->count() > 1)
                                <select name="sede_id"
                                        aria-label="Filtrar por sede"
                                        class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-2 text-caption font-caption text-default-font">
                                    <option value="">Todas las sedes</option>
                                    @foreach ($sedes as $s)
                                        <option value="{{ $s->id }}" @selected((int) $filtros['sede_id'] === (int) $s->id)>{{ $s->nombre }}</option>
                                    @endforeach
                                </select>
                            @endif

                            <select name="rol_id"
                                    aria-label="Filtrar por rol"
                                    class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-2 text-caption font-caption text-default-font">
                                <option value="">Todos los roles</option>
                                @foreach ($roles as $r)
                                    <option value="{{ $r->id }}" @selected((int) $filtros['rol_id'] === (int) $r->id)>{{ $r->nombre }}</option>
                                @endforeach
                            </select>

                            @if ($incluyeAreas && $areas->isNotEmpty())
                                <select name="area_id"
                                        aria-label="Filtrar por área"
                                        class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-2 text-caption font-caption text-default-font">
                                    <option value="">Todas las áreas</option>
                                    @foreach ($areas as $a)
                                        <option value="{{ $a->id }}" @selected((int) ($filtros['area_id'] ?? 0) === (int) $a->id)>{{ $a->nombre }}</option>
                                    @endforeach
                                </select>
                            @endif

                            <x-ui.button type="submit"
                                         variant="secondary"
                                         class="px-4 py-2 text-caption font-caption"
                                         data-loading-text="Filtrando...">
                                Filtrar
                            </x-ui.button>

                            @if ($hayFiltrosActivos)
                                <a href="{{ route('personal.index', ['estado' => $filtros['estado']]) }}"
                                   class="rounded-pill px-3 py-2 text-caption font-caption text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                                    Limpiar filtros
                                </a>
                            @endif
                        </form>
                    </div>
                </search>

                {{-- Directorio en tabla responsiva --}}
                @if ($miembros->isEmpty())
                    <div class="w-full rounded-card bg-surface-lowest p-6">
                        <x-ui.empty-state icono="users" titulo="Sin colaboradores encontrados" descripcion="Ajusta los filtros o agrega un nuevo colaborador a tu equipo." />
                    </div>
                @else
                    <div class="w-full overflow-hidden rounded-card bg-surface-lowest">
                        <div tabindex="0" role="region" aria-labelledby="tabla-equipo-titulo" class="fc-table-responsive">
                            <table class="w-full text-left text-caption">
                                <caption id="tabla-equipo-titulo" class="sr-only">Directorio de personal</caption>
                                <thead class="border-b border-solid border-surface-high bg-surface-lowest text-label-medium font-label-medium uppercase text-subtext-color">
                                    <tr>
                                        <th scope="col" class="px-4 py-3">Colaborador</th>
                                        <th scope="col" class="px-4 py-3">Roles y alcance</th>
                                        <th scope="col" class="px-4 py-3">Sedes</th>
                                        <th scope="col" class="px-4 py-3">Estado</th>
                                        <th scope="col" class="px-4 py-3 text-right">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-surface-high/60">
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
                                                $sedesExtra = 0;
                                                $sedesTitulo = $sedesTexto;
                                            } else {
                                                $nombresSedes = $m->sedes->pluck('nombre')->values();
                                                $sedesTexto = $nombresSedes->take(2)->join(', ') ?: 'Sin sede';
                                                $sedesExtra = max(0, $nombresSedes->count() - 2);
                                                $sedesTitulo = $nombresSedes->join(', ') ?: 'Sin sede';
                                            }
                                        @endphp
                                        <tr class="transition hover:bg-surface-low/60">
                                            <th scope="row" data-primary class="px-4 py-3 font-normal text-left">
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-2">
                                                        <span class="truncate text-body-bold font-body-bold text-default-font">{{ $nombre }}</span>
                                                        @if ($esYo)
                                                            <x-ui.badge tono="gris">Tú</x-ui.badge>
                                                        @endif
                                                    </div>
                                                    <p class="truncate text-caption text-subtext-color">{{ $correo }}</p>
                                                </div>
                                            </th>
                                            <td data-label="Roles y alcance" class="px-4 py-3">
                                                @if ($asignaciones->isEmpty())
                                                    <span class="text-subtext-color">Sin roles</span>
                                                @else
                                                    <div class="flex flex-wrap items-center justify-end gap-1.5 sm:justify-start" title="{{ $tituloRoles }}">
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
                                            </td>
                                            <td data-label="Sedes" class="px-4 py-3 text-default-font">
                                                <span title="{{ $sedesTitulo }}">{{ $sedesTexto }}</span>
                                                @if ($sedesExtra > 0)
                                                    <span class="ml-1 text-subtext-color">+{{ $sedesExtra }}</span>
                                                @endif
                                            </td>
                                            <td data-label="Estado" class="px-4 py-3">
                                                @if ($activo)
                                                    <x-ui.badge tono="verde">Activo</x-ui.badge>
                                                @else
                                                    <x-ui.badge tono="rojo">Inactivo</x-ui.badge>
                                                @endif
                                            </td>
                                            <td data-label="Acciones" class="px-4 py-3">
                                                <div class="flex flex-wrap items-center justify-end gap-2">
                                                    <button type="button"
                                                            @click="$dispatch('abrir-modal', 'editar-personal-{{ $m->id }}')"
                                                            class="cursor-pointer rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98]">
                                                        Editar
                                                    </button>
                                                    @if ($esYo)
                                                        <button type="button"
                                                                disabled
                                                                title="No puedes desactivarte a ti mismo"
                                                                class="cursor-not-allowed rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-subtext-color opacity-50">
                                                            Desactivar
                                                        </button>
                                                    @else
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
                                            </td>
                                        </tr>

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
                                </tbody>
                            </table>
                        </div>
                    </div>

                    @if ($miembros->hasPages())
                        <div class="w-full rounded-card bg-surface-lowest px-5 py-3.5">
                            <x-ui.pagination :paginator="$miembros" />
                        </div>
                    @endif
                @endif
            </div>
        </div>

        {{-- Panel: Invitaciones --}}
        <div role="tabpanel"
             aria-labelledby="tab-invitaciones"
             @if ($tabInicial !== 'invitaciones') hidden="until-found" @endif
             x-effect="if (tab === 'invitaciones') { $el.removeAttribute('hidden'); } else { $el.setAttribute('hidden', 'until-found'); }"
             @beforematch="seleccionarTab('invitaciones')">
            <div class="space-y-4">
                @if ($invitaciones->isEmpty())
                    <div class="w-full rounded-card bg-surface-lowest p-6">
                        <x-ui.empty-state icono="mail"
                                          titulo="Sin invitaciones abiertas"
                                          descripcion="Las invitaciones pendientes de respuesta aparecerán aquí con su estado de envío y vigencia.">
                            <x-slot:accion>
                                <x-ui.button @click="$dispatch('abrir-modal', 'invitar-personal')">Invitar por correo</x-ui.button>
                            </x-slot:accion>
                        </x-ui.empty-state>
                    </div>
                @else
                    <div class="w-full overflow-hidden rounded-card bg-surface-lowest"
                         x-data="{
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
                            <div class="flex flex-wrap items-center gap-2 border-b border-solid border-surface-high px-4 py-3">
                                <input type="search"
                                       x-model="busquedaInv"
                                       aria-label="Buscar invitación por correo"
                                       placeholder="Buscar por correo..."
                                       class="min-w-48 flex-1 rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-1.5 text-caption text-default-font transition focus:border-brand-primary">
                                <select x-model="filtroEstadoInv"
                                        aria-label="Filtrar invitaciones por estado"
                                        class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption text-default-font">
                                    <option value="todas">Todas</option>
                                    <option value="pendiente">Enviadas</option>
                                    <option value="vencida">Vencidas</option>
                                    <option value="sin enviar">Sin enviar</option>
                                </select>
                            </div>
                        @endif

                        <div tabindex="0" role="region" aria-labelledby="tabla-invitaciones-titulo" class="fc-table-responsive">
                            <table class="w-full text-left text-caption">
                                <caption id="tabla-invitaciones-titulo" class="sr-only">Invitaciones abiertas</caption>
                                <thead class="border-b border-solid border-surface-high bg-surface-lowest text-label-medium font-label-medium uppercase text-subtext-color">
                                    <tr>
                                        <th scope="col" class="px-4 py-3">Destinatario</th>
                                        <th scope="col" class="px-4 py-3">Roles asignados</th>
                                        <th scope="col" class="px-4 py-3">Estado del envío</th>
                                        <th scope="col" class="px-4 py-3">Vigencia</th>
                                        <th scope="col" class="px-4 py-3 text-right">Acciones</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-surface-high/60">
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
                                        <tr x-show="coincide(@js(strtolower($inv->correo)), @js($item['estado']))"
                                            @class([
                                                'transition hover:bg-surface-low/60',
                                                'bg-success-bg/35' => $recienActualizada,
                                            ])>
                                            <th scope="row" data-primary class="px-4 py-3 font-normal text-left">
                                                <div class="min-w-0">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <span class="break-all text-body-bold font-body-bold text-default-font">{{ $inv->correo }}</span>
                                                        @if ($recienActualizada)
                                                            <x-ui.badge tono="verde">{{ $item['reenvios'] > 0 ? 'Enlace renovado' : 'Recién enviada' }}</x-ui.badge>
                                                        @endif
                                                    </div>
                                                    <p class="text-caption text-subtext-color">Por {{ $item['invitador_nombre'] }}</p>
                                                </div>
                                            </th>
                                            <td data-label="Roles asignados" class="px-4 py-3 text-default-font">
                                                <div class="space-y-0.5 text-right sm:text-left">
                                                    @foreach ($inv->asignaciones as $fila)
                                                        <p>{{ $formatearAsignacion($fila) }}</p>
                                                    @endforeach
                                                </div>
                                            </td>
                                            <td data-label="Estado del envío" class="px-4 py-3">
                                                <div class="flex flex-col items-end gap-1 sm:items-start">
                                                    <x-ui.badge :tono="$item['tono_estado']">{{ $item['etiqueta_estado'] }}</x-ui.badge>
                                                    <span class="text-caption text-default-font tabular-nums">
                                                        {{ $etiquetaFechaEnvio }} {{ $item['enviada_en']->timezone('America/Lima')->format('d/m H:i:s') }}
                                                    </span>
                                                    <span class="text-caption text-subtext-color">{{ $item['detalle_estado'] }}</span>
                                                </div>
                                            </td>
                                            <td data-label="Vigencia" class="px-4 py-3">
                                                <div class="flex flex-col items-end gap-0.5 sm:items-start">
                                                    <span class="text-default-font tabular-nums">{{ $inv->vence_en->timezone('America/Lima')->format('d/m/Y H:i') }} (Lima)</span>
                                                    <span class="text-caption text-subtext-color">{{ $formatearVigencia($item['estado'], $inv->vence_en) }}</span>
                                                </div>
                                            </td>
                                            <td data-label="Acciones" class="px-4 py-3">
                                                <div class="flex flex-wrap items-center justify-end gap-2">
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
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                @if ($invitacionesHistorial->isNotEmpty())
                    <details class="fc-disclosure rounded-card bg-surface-lowest px-5 py-4" @if ($abrirHistorial) open @endif>
                        <summary class="text-body-bold font-body-bold text-default-font">
                            <span>Historial reciente ({{ $invitacionesHistorial->count() }})</span>
                        </summary>
                        <div class="mt-3 overflow-hidden border-t border-solid border-surface-high pt-3">
                            <div tabindex="0" role="region" aria-labelledby="tabla-historial-invitaciones" class="fc-table-responsive">
                                <table class="w-full text-left text-caption">
                                    <caption id="tabla-historial-invitaciones" class="sr-only">Historial reciente de invitaciones</caption>
                                    <thead class="border-b border-solid border-surface-high bg-surface-lowest text-label-medium font-label-medium uppercase text-subtext-color">
                                        <tr>
                                            <th scope="col" class="px-3 py-2.5">Destinatario</th>
                                            <th scope="col" class="px-3 py-2.5">Roles asignados</th>
                                            <th scope="col" class="px-3 py-2.5">Resultado</th>
                                            <th scope="col" class="px-3 py-2.5 text-right">Acción</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-surface-high/60">
                                        @foreach ($invitacionesHistorial as $item)
                                            @php
                                                $inv = $item['invitacion'];
                                                $destacada = $invitacionActualizadaId === (int) $inv->id;
                                            @endphp
                                            <tr @class([
                                                'transition hover:bg-surface-low/60',
                                                'bg-surface-low/80' => $destacada,
                                            ])>
                                                <th scope="row" data-primary class="px-3 py-2.5 font-normal text-left">
                                                    <span class="break-all text-body-bold font-body-bold text-default-font">{{ $inv->correo }}</span>
                                                    <p class="text-caption text-subtext-color">Por {{ $item['invitador_nombre'] }}</p>
                                                </th>
                                                <td data-label="Roles asignados" class="px-3 py-2.5 text-default-font">
                                                    <div class="space-y-0.5 text-right sm:text-left">
                                                        @foreach ($inv->asignaciones as $fila)
                                                            <p>{{ $formatearAsignacion($fila) }}</p>
                                                        @endforeach
                                                    </div>
                                                </td>
                                                <td data-label="Resultado" class="px-3 py-2.5">
                                                    <div class="flex flex-col items-end gap-0.5 sm:items-start">
                                                        <x-ui.badge :tono="$item['tono_estado']">{{ $item['etiqueta_estado'] }}</x-ui.badge>
                                                        @if ($item['cerrada_en'])
                                                            <span class="text-caption text-default-font tabular-nums">{{ $item['cerrada_en']->timezone('America/Lima')->format('d/m/Y H:i') }} (Lima)</span>
                                                        @endif
                                                        <span class="text-caption text-subtext-color">{{ $item['detalle_estado'] }}</span>
                                                    </div>
                                                </td>
                                                <td data-label="Acción" class="px-3 py-2.5 text-right">
                                                    @if ($item['puede_reinvitar'])
                                                        <button type="button"
                                                                @click="$dispatch('prefill-invitacion', { correo: @js($inv->correo) }); $dispatch('abrir-modal', 'invitar-personal')"
                                                                class="cursor-pointer rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98]">
                                                            Invitar de nuevo
                                                        </button>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </details>
                @endif
            </div>
        </div>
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
