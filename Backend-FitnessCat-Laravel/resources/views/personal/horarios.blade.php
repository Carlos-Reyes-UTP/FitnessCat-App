@extends('layouts.app')
@section('titulo', 'Horarios del equipo')

@php
    $sedeActual = $resumenSedes->firstWhere('id', (int) $sede) ?? $sedes->firstWhere('id', (int) $sede);
    $tieneVariasSedes = $sedes->count() > 1;
    $hoy = now('America/Lima')->toDateString();
    $diasEtiquetas = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];
    $diasCortas = [1 => 'L', 2 => 'M', 3 => 'X', 4 => 'J', 5 => 'V', 6 => 'S', 7 => 'D'];

    $resumirDias = static function (array $dias) use ($diasEtiquetas): string {
        $ordenados = array_values(array_unique(array_filter(array_map('intval', $dias), static fn (int $d): bool => $d >= 1 && $d <= 7)));
        sort($ordenados);
        if ($ordenados === []) {
            return 'Sin días';
        }
        $clave = implode(',', $ordenados);

        return match ($clave) {
            '1,2,3,4,5' => 'Lun a Vie',
            '1,2,3,4,5,6' => 'Lun a Sáb',
            '1,2,3,4,5,6,7' => 'Todos los días',
            '6,7' => 'Sáb y Dom',
            default => implode(', ', array_map(static fn (int $d): string => $diasEtiquetas[$d] ?? (string) $d, $ordenados)),
        };
    };

    $origenModal = old('_origen_modal');
    if (! $origenModal && $errors->has('nombre')) {
        $origenModal = 'nuevo-horario';
    }

    $seleccionInicial = collect(old('personal_ids', old('personal_id') ? [old('personal_id')] : []))
        ->map(static fn ($id): int => (int) $id)
        ->filter(static fn (int $id): bool => $id > 0)
        ->values()
        ->all();

    $reintentoReparto = ! $origenModal && ((int) old('seleccion_dias') === 1 || old('personal_ids') !== null || old('personal_id') !== null);
    $sinPlantillas = $plantillas->isEmpty();
    $modoPuntualInicial = ($reintentoReparto && old('plantilla_horario_id') === null)
        || (bool) old('guardar_plantilla')
        || ($sinPlantillas && ! $reintentoReparto);
    $plantillaInicial = (int) old('plantilla_horario_id', session('plantilla_seleccionada_id', $plantillas->first()?->id ?? 0));

    $desdeSemana = $semanaFin < $hoy ? $hoy : max($semanaInicio, $hoy);
    $hastaSemana = $semanaFin < $hoy ? $hoy : $semanaFin;

    $inicioInicial = $modoPuntualInicial ? (old('inicio') ?: '06:00') : '';
    $finInicial = $modoPuntualInicial ? (old('fin') ?: '14:00') : '';

    $diasInicial = $reintentoReparto
        ? array_map('intval', (array) old('dias', []))
        : ($sinPlantillas ? [1, 2, 3, 4, 5] : null);

    $periodosCortos = [
        ['id' => 'hoy', 'etiqueta' => 'Hoy'],
        ['id' => 'manana', 'etiqueta' => 'Mañana'],
        ['id' => 'semana', 'etiqueta' => 'Esta semana'],
        ['id' => 'proxima_semana', 'etiqueta' => 'Próx. semana'],
        ['id' => 'resto_mes', 'etiqueta' => 'Resto del mes'],
    ];

    $configCalendario = [
        'equipo' => $equipo->values()->all(),
        'plantillas' => $plantillas->values()->all(),
        'hoy' => $hoy,
        'semanaInicio' => $semanaInicio,
        'semanaFin' => $semanaFin,
        'semanaDias' => $semanaDias,
        'viernesSemana' => $viernesSemana,
    ];

    $configHorario = [
        'equipo' => $equipo->values()->all(),
        'plantillas' => $plantillas->values()->all(),
        'hoy' => $hoy,
        'seleccionados' => $seleccionInicial,
        'plantillaInicial' => $plantillaInicial ?: null,
        'modoPuntual' => $modoPuntualInicial,
        'desde' => old('desde', $desdeSemana),
        'hasta' => old('hasta', $hastaSemana),
        'inicio' => $inicioInicial,
        'fin' => $finInicial,
        'dias' => $diasInicial,
        'omitirConflictos' => (bool) old('omitir_conflictos', true),
        'guardarPlantilla' => (bool) old('guardar_plantilla', false),
        'nombrePlantilla' => (string) old('nombre_plantilla', ''),
        'personalizadoAbierto' => ($reintentoReparto && old('plantilla_horario_id') === null && ! in_array((old('inicio').'-'.old('fin')), ['06:00-14:00', '14:00-22:00', '08:00-17:00'], true)),
        'rangoPersonalizadoAbierto' => $reintentoReparto && (old('desde') !== $desdeSemana || old('hasta') !== $hastaSemana),
    ];
@endphp

@section('encabezado')
    <header class="flex w-full flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <h1 class="text-headline-small font-headline-small text-default-font">Horarios</h1>

            @if ($tieneVariasSedes)
                @if ($sedes->count() <= 6)
                    <nav aria-label="Sedes" class="flex flex-wrap items-center gap-1.5">
                        @foreach ($resumenSedes as $item)
                            @php $esActiva = (int) $item->id === (int) $sede; @endphp
                            <a href="{{ route('horarios.index', ['sede_id' => $item->id, 'semana' => $semanaInicio]) }}"
                               @if ($esActiva) aria-current="page" @endif
                               @class([
                                   'inline-flex items-center gap-1.5 rounded-pill px-3 py-1 text-caption transition',
                                   'bg-surface-highest font-body-bold text-default-font' => $esActiva,
                                   'bg-surface-lowest text-subtext-color hover:bg-surface-container hover:text-default-font' => ! $esActiva,
                               ])>
                                <span>{{ $item->nombre }}</span>
                                <span class="tabular-nums opacity-75">{{ $item->equipo_count }}</span>
                            </a>
                        @endforeach
                    </nav>
                @else
                    <select aria-label="Sede"
                            onchange="if (this.value) window.location = this.value"
                            class="fc-select fc-select-sm rounded-pill px-3.5 py-1.5 text-caption font-caption text-default-font outline-none">
                        @foreach ($resumenSedes as $item)
                            <option value="{{ route('horarios.index', ['sede_id' => $item->id, 'semana' => $semanaInicio]) }}" @selected((int) $item->id === (int) $sede)>
                                {{ $item->nombre }} ({{ $item->equipo_count }})
                            </option>
                        @endforeach
                    </select>
                @endif
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button variant="ghost" @click="$dispatch('abrir-drawer-plantillas')" class="whitespace-nowrap">
                Plantillas ({{ $plantillas->count() }})
            </x-ui.button>
            <x-ui.button variant="primary" @click="$dispatch('abrir-drawer-masivo', { repetir: true, autoSingle: true })" class="whitespace-nowrap">
                <x-ui.icon name="plus" class="text-[18px]" />
                <span>Asignar horario</span>
            </x-ui.button>
        </div>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-equipo')

    @if ($errors->any())
        <div role="alert" class="w-full rounded-2xl bg-error-bg px-4 py-3 text-caption font-body-bold text-error-text">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- Calendario semanal: resumen rápido + cuadrícula (escritorio) + agenda por día (móvil) --}}
    <div class="flex w-full min-w-0 flex-col gap-4" x-data="calendarioHorarios(@js($configCalendario))">
        {{-- Resumen de la semana: 4 indicadores accionables --}}
        <section aria-label="Resumen de la semana" class="grid w-full grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="card-enter flex flex-col gap-1 rounded-card bg-surface-lowest px-5 py-4">
                <span class="flex items-center gap-1.5 text-caption text-subtext-color">
                    <x-ui.icon name="schedule" class="text-[16px]" />
                    Horas programadas
                </span>
                <span class="text-title-large font-title-large tabular-nums text-default-font" x-text="formatearHoras(minutosSemana)">0 h</span>
                <span class="text-[11px] text-subtext-color">{{ $semanaEtiqueta }}</span>
            </div>
            <div class="card-enter flex flex-col gap-1 rounded-card bg-surface-lowest px-5 py-4">
                <span class="flex items-center gap-1.5 text-caption text-subtext-color">
                    <x-ui.icon name="calendar" class="text-[16px]" />
                    Turnos
                </span>
                <span class="text-title-large font-title-large tabular-nums text-default-font" x-text="turnosSemana">0</span>
                <span class="text-[11px] text-subtext-color" x-text="conFijoCount + (conFijoCount === 1 ? ' persona con horario fijo' : ' personas con horario fijo')"></span>
            </div>
            <div class="card-enter flex flex-col gap-1 rounded-card bg-surface-lowest px-5 py-4">
                <span class="flex items-center gap-1.5 text-caption text-subtext-color">
                    <x-ui.icon name="users" class="text-[16px]" />
                    En turno hoy
                </span>
                <span class="text-title-large font-title-large tabular-nums text-default-font" x-text="semanaContieneHoy ? turnosHoy : '—'">—</span>
                <span class="text-[11px] text-subtext-color" x-text="semanaContieneHoy ? ('de ' + equipo.length + ' en la sede') : 'Fuera de esta semana'"></span>
            </div>
            <button type="button"
                    @click="filtro = filtro === 'sin_horario' ? 'todos' : 'sin_horario'"
                    :aria-pressed="filtro === 'sin_horario'"
                    :class="sinHorarioCount > 0 ? 'bg-alert-bg text-alert-text' : 'bg-surface-lowest text-default-font'"
                    class="card-enter flex cursor-pointer flex-col items-start gap-1 rounded-card px-5 py-4 text-left transition hover:brightness-[0.98] active:scale-[0.99] dark:hover:brightness-110">
                <span class="flex items-center gap-1.5 text-caption opacity-90">
                    <x-ui.icon name="warning" class="text-[16px]" />
                    Sin horario este mes
                </span>
                <span class="text-title-large font-title-large tabular-nums" x-text="sinHorarioCount">0</span>
                <span class="text-[11px] font-medium opacity-90"
                      x-text="sinHorarioCount === 0 ? 'Todo el equipo tiene turnos' : (filtro === 'sin_horario' ? 'Mostrando solo ellos · ver todos' : 'Ver quiénes faltan')"></span>
            </button>
        </section>

        <section class="fc-calendar-card w-full min-w-0 rounded-card bg-surface-lowest p-3 sm:p-4"
                 aria-label="Calendario semanal del equipo">
            {{-- Barra de herramientas: navegación de semana a la izquierda, filtros a la derecha --}}
            <div class="flex flex-wrap items-center justify-between gap-3 px-1 py-1 sm:px-2">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex items-center rounded-pill bg-surface-lowest p-1 dark:bg-surface-container">
                        <a href="{{ route('horarios.index', ['sede_id' => $sede, 'semana' => $semanaAnterior]) }}"
                           aria-label="Semana anterior"
                           class="inline-flex size-8 items-center justify-center rounded-pill text-subtext-color transition hover:bg-surface-low hover:text-default-font active:scale-[0.96] motion-reduce:transition-none dark:hover:bg-surface-high">
                            <x-ui.icon name="arrow_left" class="text-[18px]" />
                        </a>
                        <span class="min-w-[9.5rem] whitespace-nowrap px-2.5 text-center text-body-bold font-body-bold tabular-nums text-default-font">
                            {{ $semanaEtiqueta }}
                        </span>
                        <a href="{{ route('horarios.index', ['sede_id' => $sede, 'semana' => $semanaSiguiente]) }}"
                           aria-label="Semana siguiente"
                           class="inline-flex size-8 items-center justify-center rounded-pill text-subtext-color transition hover:bg-surface-low hover:text-default-font active:scale-[0.96] motion-reduce:transition-none dark:hover:bg-surface-high">
                            <x-ui.icon name="arrow_right" class="text-[18px]" />
                        </a>
                    </div>

                    @if ($semanaInicio !== $semanaActualInicio)
                        <a href="{{ route('horarios.index', ['sede_id' => $sede, 'semana' => $semanaActualInicio]) }}"
                           class="inline-flex items-center rounded-pill bg-surface-lowest px-3.5 py-2 text-caption font-body-bold text-default-font transition hover:bg-surface-container dark:bg-surface-container dark:hover:bg-surface-high">
                            Esta semana
                        </a>
                    @endif

                    @if ($turnosCopiablesAnterior > 0)
                        <form method="post" action="{{ route('horarios.copiar-semana') }}" class="inline-flex">
                            @csrf
                            <input type="hidden" name="sede_id" value="{{ $sede }}">
                            <input type="hidden" name="semana_destino" value="{{ $semanaInicio }}">
                            <button type="submit"
                                    data-submit-lock
                                    class="inline-flex cursor-pointer items-center gap-1.5 whitespace-nowrap rounded-pill bg-surface-lowest px-3.5 py-2 text-caption font-medium text-default-font transition hover:bg-surface-container active:scale-[0.98] dark:bg-surface-container dark:hover:bg-surface-high">
                                <x-ui.icon name="refresh" class="text-[15px]" />
                                <span>Copiar semana anterior ({{ $turnosCopiablesAnterior }})</span>
                            </button>
                        </form>
                    @endif
                </div>

                <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                    <div class="relative min-w-0 flex-1 sm:w-52 sm:flex-none">
                        <x-ui.icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-[16px] text-subtext-color" />
                        <input type="search"
                               x-model="q"
                               placeholder="Buscar colaborador"
                               aria-label="Buscar colaborador"
                               class="w-full rounded-pill bg-surface-lowest py-2 pl-9 pr-3.5 text-caption font-caption text-default-font outline-none dark:bg-surface-container">
                    </div>

                    @if ($rolesEquipo->count() > 1)
                        <select x-model="filtroRol" aria-label="Filtrar por rol"
                                class="fc-select fc-select-sm shrink-0 rounded-pill bg-surface-lowest px-3.5 py-2 text-caption font-caption text-default-font outline-none dark:bg-surface-container">
                            <option value="">Todos los roles</option>
                            @foreach ($rolesEquipo as $rolNombre)
                                <option value="{{ $rolNombre }}">{{ $rolNombre }}</option>
                            @endforeach
                        </select>
                    @endif

                    <div class="flex shrink-0 items-center gap-1 rounded-pill bg-surface-container/70 p-1 dark:bg-surface-low" role="group" aria-label="Filtrar equipo">
                        <button type="button"
                                @click="filtro = 'todos'"
                                :aria-pressed="filtro === 'todos'"
                                :class="filtro === 'todos' ? 'bg-surface-lowest font-body-bold text-default-font shadow-[0_1px_2px_rgb(0_0_0/0.06)] dark:bg-surface-highest' : 'text-subtext-color hover:text-default-font'"
                                class="cursor-pointer whitespace-nowrap rounded-pill px-3 py-1.5 text-caption transition active:scale-[0.98] motion-reduce:transition-none">
                            Todos <span class="tabular-nums opacity-70">{{ $equipo->count() }}</span>
                        </button>
                        <button type="button"
                                @click="filtro = 'sin_horario'"
                                :aria-pressed="filtro === 'sin_horario'"
                                :class="filtro === 'sin_horario' ? 'bg-surface-lowest font-body-bold text-default-font shadow-[0_1px_2px_rgb(0_0_0/0.06)] dark:bg-surface-highest' : 'text-subtext-color hover:text-default-font'"
                                class="cursor-pointer whitespace-nowrap rounded-pill px-3 py-1.5 text-caption transition active:scale-[0.98] motion-reduce:transition-none">
                            Sin horario <span class="tabular-nums opacity-70" x-text="sinHorarioCount"></span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="mt-3 overflow-hidden rounded-2xl bg-surface-low">
                @if ($equipo->isEmpty())
                    <div class="flex flex-col items-center justify-center gap-2 px-6 py-14 text-center">
                        <span class="grid size-12 place-items-center rounded-pill bg-surface-container text-subtext-color">
                            <x-ui.icon name="users" class="text-[22px]" />
                        </span>
                        <p class="text-body-bold font-body-bold text-default-font">Sin colaboradores en esta sede</p>
                        <p class="text-caption text-subtext-color">Asigna personal a esta sede para programar sus horarios.</p>
                        <x-ui.button variant="ghost" :href="route('personal.index')" class="mt-2">Ir a Personal</x-ui.button>
                    </div>
                @else
                    {{-- Estado vacío de filtros --}}
                    <div x-show="visibles.length === 0" x-cloak class="flex flex-col items-center gap-2 px-6 py-12 text-center">
                        <p class="text-body-bold font-body-bold text-default-font">Nadie coincide con el filtro</p>
                        <button type="button" @click="q = ''; filtro = 'todos'; filtroRol = ''"
                                class="cursor-pointer rounded-pill bg-surface-container px-3.5 py-2 text-caption font-body-bold text-default-font hover:bg-surface-high">
                            Limpiar filtros
                        </button>
                    </div>

                    {{-- ESCRITORIO / TABLET: cuadrícula semanal suave sin líneas --}}
                    <div x-show="visibles.length > 0" class="hidden w-full overflow-x-auto px-2 py-2.5 sm:px-3 md:block">
                        <table class="w-full min-w-[740px] table-fixed border-separate border-spacing-y-1">
                            <caption class="sr-only">Equipo de {{ $sedeActual?->nombre }} · semana {{ $semanaEtiqueta }}</caption>
                            <colgroup>
                                <col class="w-44 xl:w-52">
                                @foreach ($semanaDias as $dia)
                                    <col>
                                @endforeach
                            </colgroup>

                            <thead>
                                <tr>
                                    <th scope="col" class="sticky left-0 z-10 bg-surface-lowest px-3 py-2 text-left align-middle text-caption font-medium text-subtext-color dark:bg-surface-low">
                                        Equipo · <span class="tabular-nums" x-text="visibles.length"></span>
                                    </th>
                                    @foreach ($semanaDias as $dia)
                                        <th scope="col" class="px-1 py-2 text-center align-middle font-normal">
                                            @if ($dia['es_hoy'])
                                                <span class="mx-auto inline-flex items-center gap-1.5 rounded-pill bg-brand-primary px-3 py-1 text-caption font-body-bold text-on-brand-primary">
                                                    <span>{{ $dia['etiqueta'] }}</span>
                                                    <span class="tabular-nums">{{ (int) $dia['dia'] }}</span>
                                                </span>
                                                <span class="sr-only">(hoy)</span>
                                            @else
                                                <span @class([
                                                    'inline-flex items-center gap-1 rounded-pill px-2.5 py-1 text-caption',
                                                    'opacity-55' => $dia['es_pasado'],
                                                ])>
                                                    <span class="text-subtext-color">{{ $dia['etiqueta'] }}</span>
                                                    <span class="font-body-bold tabular-nums text-default-font">{{ (int) $dia['dia'] }}</span>
                                                </span>
                                            @endif
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>

                            <tbody>
                                <template x-for="persona in visibles" :key="persona.id">
                                    <tr>
                                        <th scope="row" class="sticky left-0 z-10 bg-surface-lowest px-2 py-1 text-left align-middle font-normal dark:bg-surface-low">
                                            <button type="button"
                                                    @click="abrirFijoPersona(persona)"
                                                    :title="persona.horario_fijo ? 'Editar horario fijo de ' + persona.nombre : 'Configurar horario fijo de ' + persona.nombre"
                                                    class="group/p flex w-full min-w-0 cursor-pointer items-center gap-2.5 rounded-2xl p-2 text-left transition hover:bg-surface-container/45">
                                                <span class="grid size-9 shrink-0 place-items-center rounded-pill bg-surface-container/75 text-caption font-body-bold text-default-font"
                                                      x-text="iniciales(persona.nombre)"></span>
                                                <span class="min-w-0 flex-1">
                                                    <span class="block truncate text-body-bold font-body-bold text-default-font" x-text="persona.nombre"></span>
                                                    <span class="mt-0.5 flex min-w-0 items-center gap-1.5 text-[11px] text-subtext-color">
                                                        <span class="truncate" x-text="persona.rol"></span>
                                                        <span aria-hidden="true">·</span>
                                                        <span class="shrink-0 font-medium tabular-nums text-default-font" x-text="horasSemana(persona)"></span>
                                                    </span>
                                                    <span x-show="persona.horario_fijo" x-cloak
                                                          class="mt-1 inline-flex items-center gap-1 rounded-pill bg-surface-container/65 px-2 py-0.5 text-[10px] font-medium text-subtext-color">
                                                        <x-ui.icon name="refresh" class="text-[11px]" />
                                                        <span x-text="persona.horario_fijo ? ('Fijo · ' + persona.horario_fijo.resumen_dias) : ''"></span>
                                                    </span>
                                                    <span x-show="!persona.horario_fijo"
                                                          class="mt-0.5 block text-[11px] text-subtext-color/75 transition group-hover/p:text-default-font">
                                                        + Horario fijo
                                                    </span>
                                                </span>
                                            </button>
                                        </th>

                                        @foreach ($semanaDias as $dia)
                                            @php
                                                $diaInfo = [
                                                    'fecha' => $dia['fecha'],
                                                    'iso' => $dia['iso'],
                                                    'etiqueta' => $dia['etiqueta'],
                                                    'dia' => $dia['dia'],
                                                    'es_pasado' => $dia['es_pasado'],
                                                ];
                                            @endphp
                                            <td class="h-[68px] p-1 align-middle">
                                                <template x-if="jornadaEnDia(persona, '{{ $dia['fecha'] }}')">
                                                    <button type="button"
                                                            x-data="{ get j() { return jornadaEnDia(persona, '{{ $dia['fecha'] }}') } }"
                                                            @click="abrirEditarTurno(persona, @js($diaInfo), j)"
                                                            :aria-label="persona.nombre + ', {{ $dia['etiqueta'] }} {{ (int) $dia['dia'] }}: ' + j.inicio + ' a ' + j.fin + ', ' + etiquetaJornada(j)"
                                                            :class="[claseTurno(j), '{{ $dia['es_pasado'] ? 'opacity-60' : '' }}']"
                                                            class="flex h-full min-h-[58px] w-full cursor-pointer flex-col justify-center gap-0.5 overflow-hidden rounded-2xl px-2.5 py-2 text-left transition hover:brightness-[0.97] active:scale-[0.98] dark:hover:brightness-110">
                                                        <span class="whitespace-nowrap text-caption font-body-bold tabular-nums leading-tight">
                                                            <span class="xl:hidden" x-text="rangoCompacto(j)"></span>
                                                            <span class="hidden xl:inline" x-text="rangoSuave(j)"></span>
                                                        </span>
                                                        <span class="inline-flex min-w-0 items-center gap-1 text-[11px] leading-tight opacity-75">
                                                            <span class="truncate" x-text="etiquetaJornada(j)"></span>
                                                            <span x-show="j.es_fijo" x-cloak class="shrink-0" title="Horario fijo semanal">
                                                                <x-ui.icon name="refresh" class="text-[11px]" />
                                                            </span>
                                                        </span>
                                                    </button>
                                                </template>

                                                @if (! $dia['es_pasado'])
                                                    <template x-if="!jornadaEnDia(persona, '{{ $dia['fecha'] }}')">
                                                        <button type="button"
                                                                @click="abrirNuevoTurno(persona, @js($diaInfo))"
                                                                :aria-label="'Asignar turno a ' + persona.nombre + ' el {{ $dia['etiqueta'] }} {{ (int) $dia['dia'] }}'"
                                                                class="group flex h-full min-h-[58px] w-full cursor-pointer items-center justify-center rounded-2xl transition hover:bg-surface-container/45 focus-visible:bg-surface-container/45">
                                                            <x-ui.icon name="plus" class="text-[18px] text-subtext-color opacity-0 transition group-hover:opacity-90 group-focus-visible:opacity-100" />
                                                        </button>
                                                    </template>
                                                @else
                                                    <template x-if="!jornadaEnDia(persona, '{{ $dia['fecha'] }}')">
                                                        <div class="h-full min-h-[58px] w-full rounded-2xl"></div>
                                                    </template>
                                                @endif
                                            </td>
                                        @endforeach
                                    </tr>
                                </template>
                            </tbody>

                            {{-- Cobertura diaria alineada a cada columna (sin líneas) --}}
                            <tfoot>
                                <tr>
                                    <th scope="row" class="sticky left-0 z-10 bg-surface-lowest px-3 pb-1.5 pt-3 text-left align-middle font-normal dark:bg-surface-low">
                                        <span class="block text-caption font-body-bold text-default-font">Cobertura</span>
                                        <span class="block text-[11px] tabular-nums text-subtext-color" x-text="formatearHoras(minutosVisibles) + ' en la semana'"></span>
                                    </th>
                                    @foreach ($semanaDias as $dia)
                                        <td class="px-1.5 pb-1.5 pt-3 text-center align-middle">
                                            <span class="flex items-center justify-center gap-1 text-caption font-body-bold tabular-nums"
                                                  :class="turnosEnFecha('{{ $dia['fecha'] }}') === 0 ? 'text-subtext-color/65' : 'text-default-font'">
                                                <x-ui.icon name="users" class="text-[13px] opacity-70" />
                                                <span x-text="turnosEnFecha('{{ $dia['fecha'] }}')"></span>
                                            </span>
                                            <span class="block text-[11px] tabular-nums text-subtext-color/80" x-text="formatearHoras(minutosEnFecha('{{ $dia['fecha'] }}'))"></span>
                                        </td>
                                    @endforeach
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    {{-- MÓVIL: selector de día + agenda del día --}}
                    <div x-show="visibles.length > 0" class="md:hidden">
                        <div class="grid grid-cols-7 gap-1.5 px-3 py-3" role="tablist" aria-label="Día de la semana">
                            @foreach ($semanaDias as $dia)
                                <button type="button"
                                        role="tab"
                                        @click="diaMovil = '{{ $dia['fecha'] }}'"
                                        :aria-selected="diaMovil === '{{ $dia['fecha'] }}'"
                                        :class="diaMovil === '{{ $dia['fecha'] }}' ? 'bg-brand-primary text-on-brand-primary' : '{{ $dia['es_pasado'] ? 'text-subtext-color/60' : 'text-default-font' }} hover:bg-surface-container/60'"
                                        class="flex cursor-pointer flex-col items-center gap-0.5 rounded-2xl py-2 transition active:scale-[0.96] motion-reduce:transition-none">
                                    <span class="text-[10px] font-medium uppercase opacity-80">{{ mb_substr($dia['etiqueta'], 0, 1) }}</span>
                                    <span class="text-body-bold font-body-bold tabular-nums">{{ (int) $dia['dia'] }}</span>
                                    <span class="size-1 rounded-pill"
                                          :class="turnosEnFecha('{{ $dia['fecha'] }}') > 0 ? 'bg-current' : 'bg-transparent'"></span>
                                </button>
                            @endforeach
                        </div>

                        <div class="flex items-center justify-between px-4 pb-2 pt-1">
                            <span class="text-caption font-body-bold text-default-font" x-text="diaMovilInfo ? (diaMovilInfo.etiqueta + ' ' + Number(diaMovilInfo.dia)) : ''"></span>
                            <span class="text-[11px] tabular-nums text-subtext-color"
                                  x-text="turnosEnFecha(diaMovil) + (turnosEnFecha(diaMovil) === 1 ? ' turno · ' : ' turnos · ') + formatearHoras(minutosEnFecha(diaMovil))"></span>
                        </div>

                        <ul class="space-y-1.5 px-3 pb-3">
                            <template x-for="persona in agendaDia" :key="'m-' + persona.id">
                                <li class="flex items-center gap-3 rounded-2xl bg-surface-container/35 px-3.5 py-2.5">
                                    <button type="button" @click="abrirFijoPersona(persona)"
                                            :aria-label="'Horario fijo de ' + persona.nombre"
                                            class="grid size-9 shrink-0 cursor-pointer place-items-center rounded-pill bg-surface-container text-caption font-body-bold text-default-font"
                                            x-text="iniciales(persona.nombre)"></button>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-body-bold font-body-bold text-default-font" x-text="persona.nombre"></p>
                                        <p class="truncate text-[11px] text-subtext-color" x-text="persona.rol + ' · ' + horasSemana(persona) + ' semana'"></p>
                                    </div>
                                    <template x-if="jornadaEnDia(persona, diaMovil)">
                                        <button type="button"
                                                @click="abrirEditarTurno(persona, diaMovilInfo, jornadaEnDia(persona, diaMovil))"
                                                :class="claseTurno(jornadaEnDia(persona, diaMovil))"
                                                class="flex shrink-0 cursor-pointer flex-col items-end rounded-xl px-3 py-1.5 text-right">
                                            <span class="text-caption font-body-bold tabular-nums" x-text="rangoSuave(jornadaEnDia(persona, diaMovil))"></span>
                                            <span class="inline-flex items-center gap-1 text-[10px] opacity-80">
                                                <span x-text="etiquetaJornada(jornadaEnDia(persona, diaMovil))"></span>
                                                <span x-show="jornadaEnDia(persona, diaMovil).es_fijo" x-cloak>
                                                    <x-ui.icon name="refresh" class="text-[10px]" />
                                                </span>
                                            </span>
                                        </button>
                                    </template>
                                    <template x-if="!jornadaEnDia(persona, diaMovil) && diaMovilInfo && !diaMovilInfo.es_pasado">
                                        <button type="button"
                                                @click="abrirNuevoTurno(persona, diaMovilInfo)"
                                                :aria-label="'Asignar turno a ' + persona.nombre"
                                                class="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-pill bg-surface-container px-3 py-2 text-caption font-medium text-default-font hover:bg-surface-high">
                                            <x-ui.icon name="plus" class="text-[15px]" />
                                            Turno
                                        </button>
                                    </template>
                                    <template x-if="!jornadaEnDia(persona, diaMovil) && diaMovilInfo && diaMovilInfo.es_pasado">
                                        <span class="shrink-0 text-[11px] text-subtext-color">Libre</span>
                                    </template>
                                </li>
                            </template>
                        </ul>
                    </div>
                @endif
            </div>

            @if (! $equipo->isEmpty())
                {{-- Leyenda breve (sin líneas ni cajas) --}}
                <div class="mt-2.5 flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 px-2 text-[11px] text-subtext-color">
                    <div class="flex flex-wrap items-center gap-x-3.5 gap-y-1.5" aria-hidden="true">
                        <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-pill bg-secondary-container"></span>Mañana</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-pill bg-alert-bg"></span>Tarde</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-pill bg-success-bg"></span>Full</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-pill bg-surface-highest"></span>Personalizado</span>
                        <span class="inline-flex items-center gap-1"><x-ui.icon name="refresh" class="text-[12px]" />Fijo semanal</span>
                    </div>
                    <span class="hidden md:inline">Clic en un día para asignar o editar · Clic en un nombre para su horario fijo</span>
                </div>
            @endif
        </section>

        {{-- Modal unificado estilo Homebase / 7shifts / When I Work --}}
        <dialog id="turno-modal"
                x-data="{ modalAbierto: false }"
                x-init="$watch('modalAbierto', value => value ? $el.showModal() : $el.close())"
                x-on:abrir-modal.window="if ($event.detail === $el.id) modalAbierto = true"
                x-on:cerrar-modal.window="if (!$event.detail || $event.detail === $el.id) modalAbierto = false"
                x-on:close="modalAbierto = false"
                aria-labelledby="turno-modal-titulo"
                closedby="any"
                class="fc-modal rounded-modal bg-surface-lowest text-default-font shadow-[0_24px_56px_-32px_rgba(0,0,0,0.45)] max-w-[440px]">
            <div class="sticky top-0 z-10 flex items-start justify-between gap-4 bg-surface-lowest px-5 py-4 sm:px-6">
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <h2 id="turno-modal-titulo" class="text-title-large font-title-large leading-tight" x-text="tituloTurnoModal">Nuevo turno</h2>
                        <span x-show="turno.esExcepcion" x-cloak class="rounded-pill bg-surface-container px-2 py-0.5 text-[11px] font-medium text-subtext-color">
                            Excepción
                        </span>
                    </div>
                    <p class="mt-1 truncate text-caption tabular-nums text-subtext-color"
                       x-text="turno.nombre + ' · ' + (esGuardadoFijo ? 'Horario fijo semanal' : turno.diaLabel)"></p>
                </div>
                <button type="button" @click="modalAbierto = false" autofocus aria-label="Cerrar"
                        class="flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-pill bg-surface-low text-subtext-color transition hover:bg-surface-container hover:text-default-font active:scale-[0.96]">
                    <x-ui.icon name="close" class="text-[20px]" />
                </button>
            </div>

            <div class="px-5 pb-5 pt-2 sm:px-6">
                <template x-if="turno.tipoModal === 'editar' && !turno.cancelable">
                    <div class="space-y-3">
                        <p class="rounded-2xl bg-surface-low px-4 py-3 text-caption text-subtext-color">
                            <span x-text="turno.otraSede ? 'Este turno pertenece a otra sede. Cámbiale la sede arriba para editarlo.' : 'Los turnos pasados o con marcación registrada no se pueden modificar.'"></span>
                        </p>
                        <div class="flex justify-end">
                            <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'turno-modal')">Cerrar</x-ui.button>
                        </div>
                    </div>
                </template>

                <template x-if="turno.tipoModal !== 'editar' || turno.cancelable">
                    <div class="space-y-4">
                        <div x-show="turno.tipoModal === 'editar' && turno.esFijo" x-cloak
                             class="grid grid-cols-2 gap-1 rounded-pill bg-surface-low p-1" role="group" aria-label="Alcance de edición">
                            <button type="button"
                                    @click="cambiarAlcance('dia')"
                                    :class="turno.alcance === 'dia' ? 'bg-surface-lowest font-body-bold text-default-font shadow-[0_1px_2px_rgb(0_0_0/0.06)] dark:bg-surface-highest' : 'text-subtext-color hover:text-default-font'"
                                    class="cursor-pointer truncate rounded-pill px-3 py-1.5 text-caption transition"
                                    x-text="'Solo ' + turno.diaLabel"></button>
                            <button type="button"
                                    @click="cambiarAlcance('fijo')"
                                    :class="turno.alcance === 'fijo' ? 'bg-surface-lowest font-body-bold text-default-font shadow-[0_1px_2px_rgb(0_0_0/0.06)] dark:bg-surface-highest' : 'text-subtext-color hover:text-default-font'"
                                    class="cursor-pointer truncate rounded-pill px-3 py-1.5 text-caption transition">
                                Todas las semanas
                            </button>
                        </div>

                        <form method="post" :action="esGuardadoFijo ? '{{ route('horarios.fijos.store') }}' : '{{ route('asistencia.horarios') }}'" class="space-y-4">
                            @csrf
                            <input type="hidden" name="sede_id" value="{{ $sede }}">
                            <input type="hidden" name="personal_id" :value="turno.personalId">
                            <input type="hidden" name="inicio" :value="turno.inicio">
                            <input type="hidden" name="fin" :value="turno.fin">

                            <template x-if="!esGuardadoFijo">
                                <div>
                                    <template x-if="turno.tipoModal === 'editar' && turno.jornadaId">
                                        <input type="hidden" name="reemplazar_jornada_id" :value="turno.jornadaId">
                                    </template>
                                    <input type="hidden" name="desde" :value="desdeEnvio">
                                    <input type="hidden" name="hasta" :value="hastaEnvio">
                                    <input type="hidden" name="seleccion_dias" value="1">
                                    <input type="hidden" name="omitir_conflictos" value="1">
                                    <template x-for="d in diasEfectivos" :key="'tdia-u-' + d">
                                        <input type="hidden" name="dias[]" :value="d">
                                    </template>
                                </div>
                            </template>
                            <template x-if="esGuardadoFijo">
                                <div>
                                    <template x-for="d in turno.dias" :key="'tdia-f-' + d">
                                        <input type="hidden" name="dias[]" :value="d">
                                    </template>
                                </div>
                            </template>

                            {{-- 1. Horario (chips 1-clic + horas directas siempre visibles) --}}
                            <div class="space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-caption font-body-bold text-default-font">Horario</span>
                                    <span class="rounded-pill bg-surface-low px-2.5 py-0.5 text-[11px] font-medium tabular-nums text-subtext-color"
                                          x-text="duracionTurnoTexto"></span>
                                </div>

                                <div class="flex flex-wrap gap-1.5">
                                    <button type="button"
                                            @click="elegirPresetTurno('06:00', '14:00')"
                                            :class="presetTurnoActivo('06:00', '14:00') ? 'bg-secondary-container font-body-bold text-on-secondary-container' : 'bg-surface-low text-default-font hover:bg-surface-container'"
                                            class="cursor-pointer rounded-pill px-3.5 py-2 text-caption transition">
                                        Mañana · 6–14
                                    </button>
                                    <button type="button"
                                            @click="elegirPresetTurno('14:00', '22:00')"
                                            :class="presetTurnoActivo('14:00', '22:00') ? 'bg-alert-bg font-body-bold text-alert-text' : 'bg-surface-low text-default-font hover:bg-surface-container'"
                                            class="cursor-pointer rounded-pill px-3.5 py-2 text-caption transition">
                                        Tarde · 14–22
                                    </button>
                                    <button type="button"
                                            @click="elegirPresetTurno('08:00', '17:00')"
                                            :class="presetTurnoActivo('08:00', '17:00') ? 'bg-success-bg font-body-bold text-success-text' : 'bg-surface-low text-default-font hover:bg-surface-container'"
                                            class="cursor-pointer rounded-pill px-3.5 py-2 text-caption transition">
                                        Full · 8–17
                                    </button>
                                    @foreach ($plantillas as $p)
                                        <button type="button"
                                                @click="elegirPresetTurno('{{ $p->inicio }}', '{{ $p->fin }}', {{ $p->id }})"
                                                :class="presetTurnoActivo('{{ $p->inicio }}', '{{ $p->fin }}') ? 'bg-surface-highest font-body-bold text-default-font' : 'bg-surface-low text-subtext-color hover:bg-surface-container'"
                                                class="cursor-pointer rounded-pill px-3.5 py-2 text-caption transition">
                                            {{ $p->nombre }} · {{ $p->inicio }}–{{ $p->fin }}
                                        </button>
                                    @endforeach
                                </div>

                                <div class="rounded-2xl bg-surface-low p-2.5">
                                    <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2">
                                        <label for="turno-inicio" class="cursor-pointer rounded-xl bg-surface-lowest px-3.5 py-2 transition focus-within:shadow-[0_2px_10px_rgb(0_0_0/0.06)] dark:bg-surface-container">
                                            <span class="block text-[11px] text-subtext-color">Entrada</span>
                                            <input id="turno-inicio" type="time" x-model="turno.inicio"
                                                   class="fc-input-plain mt-0.5 block w-full bg-transparent p-0 text-body-bold font-body-bold tabular-nums text-default-font outline-none">
                                        </label>
                                        <x-ui.icon name="arrow_right" class="text-[16px] text-subtext-color/60" />
                                        <label for="turno-fin" class="cursor-pointer rounded-xl bg-surface-lowest px-3.5 py-2 transition focus-within:shadow-[0_2px_10px_rgb(0_0_0/0.06)] dark:bg-surface-container">
                                            <span class="block text-[11px] text-subtext-color">Salida</span>
                                            <input id="turno-fin" type="time" x-model="turno.fin"
                                                   class="fc-input-plain mt-0.5 block w-full bg-transparent p-0 text-body-bold font-body-bold tabular-nums text-default-font outline-none">
                                        </label>
                                    </div>
                                </div>
                            </div>

                            {{-- 2. Aplicar a (días de esta semana o días del horario fijo) --}}
                            <div x-show="turno.tipoModal === 'nuevo' || esGuardadoFijo" x-cloak class="space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-caption font-body-bold text-default-font">Aplicar a</span>
                                    <div class="flex items-center gap-1 text-[11px]">
                                        <button type="button"
                                                x-show="turno.tipoModal === 'nuevo' && !turno.repetir"
                                                @click="aplicarDiasTurno([turno.iso])"
                                                :class="diasTurnoCoinciden([turno.iso]) ? 'bg-surface-highest font-body-bold text-default-font' : 'text-subtext-color hover:bg-surface-container'"
                                                class="cursor-pointer rounded-pill px-2 py-0.5 transition">Solo este día</button>
                                        <button type="button" @click="aplicarDiasTurno([1, 2, 3, 4, 5])"
                                                :class="diasTurnoCoinciden([1, 2, 3, 4, 5]) ? 'bg-surface-highest font-body-bold text-default-font' : 'text-subtext-color hover:bg-surface-container'"
                                                class="cursor-pointer rounded-pill px-2 py-0.5 transition">L–V</button>
                                        <button type="button" @click="aplicarDiasTurno([1, 2, 3, 4, 5, 6])"
                                                :class="diasTurnoCoinciden([1, 2, 3, 4, 5, 6]) ? 'bg-surface-highest font-body-bold text-default-font' : 'text-subtext-color hover:bg-surface-container'"
                                                class="cursor-pointer rounded-pill px-2 py-0.5 transition">L–S</button>
                                        <button type="button" @click="aplicarDiasTurno([1, 2, 3, 4, 5, 6, 7])"
                                                :class="diasTurnoCoinciden([1, 2, 3, 4, 5, 6, 7]) ? 'bg-surface-highest font-body-bold text-default-font' : 'text-subtext-color hover:bg-surface-container'"
                                                class="cursor-pointer rounded-pill px-2 py-0.5 transition">Todos</button>
                                    </div>
                                </div>
                                <div class="grid grid-cols-7 gap-1.5">
                                    @foreach ($diasCortas as $num => $corta)
                                        <button type="button"
                                                @click="toggleDiaTurno({{ $num }})"
                                                :disabled="diaDeshabilitado({{ $num }})"
                                                :class="diaDeshabilitado({{ $num }})
                                                    ? 'cursor-not-allowed bg-surface-low/50 text-subtext-color/35'
                                                    : (turno.dias.includes({{ $num }})
                                                        ? 'cursor-pointer bg-secondary-container font-body-bold text-on-secondary-container'
                                                        : 'cursor-pointer bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font')"
                                                class="flex h-10 items-center justify-center rounded-2xl text-caption transition">
                                            {{ $corta }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            {{-- 3. Switch único de repetición (patrón When I Work con resumen en lenguaje claro) --}}
                            <label x-show="turno.tipoModal === 'nuevo'" x-cloak
                                   class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3">
                                <div class="min-w-0">
                                    <span class="block text-caption font-body-bold text-default-font">Repetir todas las semanas</span>
                                    <span class="mt-0.5 block text-[11px] text-subtext-color" x-text="resumenProgramacion"></span>
                                </div>
                                <input type="checkbox" x-model="turno.repetir" class="fc-switch">
                            </label>

                            {{-- 4. Pie único limpio --}}
                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                <div class="flex flex-wrap items-center gap-3">
                                    <button type="button"
                                            x-show="turno.tipoModal === 'editar' && turno.esFijo && turno.alcance === 'dia'"
                                            x-cloak
                                            @click="$refs.formExcluirDia.requestSubmit()"
                                            class="cursor-pointer text-caption font-medium text-error-text hover:underline">
                                        Dar día libre
                                    </button>
                                    <button type="button"
                                            x-show="(turno.tipoModal === 'editar' && turno.esFijo && turno.alcance === 'fijo') || (turno.tipoModal === 'fijo_persona' && turno.tieneFijo)"
                                            x-cloak
                                            @click="window.closeTopLayer($el.closest('dialog')); $refs.formEliminarFijo.requestSubmit()"
                                            class="cursor-pointer text-caption font-medium text-error-text hover:underline">
                                        Quitar fijo
                                    </button>
                                    <button type="button"
                                            x-show="turno.tipoModal === 'editar' && !turno.esFijo && turno.cancelarUrl"
                                            x-cloak
                                            @click="window.closeTopLayer($el.closest('dialog')); $refs.formCancelarTurno.requestSubmit()"
                                            class="cursor-pointer text-caption font-medium text-error-text hover:underline">
                                        Eliminar
                                    </button>
                                    <button type="button"
                                            x-show="turno.tipoModal === 'editar' && turno.esExcepcion"
                                            x-cloak
                                            @click="$refs.formRestaurarFijo.requestSubmit()"
                                            class="cursor-pointer text-caption font-medium text-subtext-color hover:text-default-font hover:underline">
                                        Volver al fijo
                                    </button>
                                </div>

                                <div class="ml-auto flex items-center gap-2">
                                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'turno-modal')">Cancelar</x-ui.button>
                                    <x-ui.button type="submit" data-submit-lock ::disabled="!puedeGuardarTurno">
                                        <span x-text="textoBotonGuardarTurno">Guardar turno</span>
                                    </x-ui.button>
                                </div>
                            </div>
                        </form>

                        {{-- Formularios ocultos de acciones secundarias/destructivas (sin anidar <form>) --}}
                        <form x-ref="formExcluirDia" method="post" action="{{ route('horarios.fijos.excluir') }}" class="hidden">
                            @csrf
                            <input type="hidden" name="sede_id" value="{{ $sede }}">
                            <input type="hidden" name="personal_id" :value="turno.personalId">
                            <input type="hidden" name="fecha" :value="turno.fecha">
                        </form>

                        <form x-ref="formRestaurarFijo" method="post" action="{{ route('horarios.fijos.restaurar') }}" class="hidden">
                            @csrf
                            <input type="hidden" name="sede_id" value="{{ $sede }}">
                            <input type="hidden" name="personal_id" :value="turno.personalId">
                            <input type="hidden" name="fecha" :value="turno.fecha">
                        </form>

                        <form x-ref="formCancelarTurno"
                              method="post"
                              :action="turno.cancelarUrl"
                              data-confirmar="Esta jornada programada se eliminará del calendario."
                              data-confirmar-titulo="¿Eliminar turno?"
                              data-confirmar-boton="Sí, eliminar"
                              class="hidden">
                            @csrf
                            @method('DELETE')
                        </form>

                        <form x-ref="formEliminarFijo"
                              method="post"
                              :action="'{{ url('/horarios/fijos') }}/' + turno.personalId"
                              data-confirmar="Se quitará la repetición semanal y las jornadas futuras sin marcación en esta sede."
                              data-confirmar-titulo="¿Quitar horario fijo?"
                              data-confirmar-boton="Sí, quitar"
                              class="hidden">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="sede_id" value="{{ $sede }}">
                        </form>
                    </div>
                </template>
            </div>
        </dialog>
    </div>

    {{-- Drawer C: Asignación en lote (con switch único Repetir cada semana) --}}
    <div x-data="{
             drawerAbierto: false,
             repetirMasivo: @js(! $reintentoReparto),
             abrir(detail = null) {
                 const dlg = this.$refs.drawerMasivo;
                 if (!dlg) return;
                 if (detail && detail.repetir !== undefined) {
                     this.repetirMasivo = Boolean(detail.repetir);
                 }
                 delete dlg.dataset.closing;
                 this.drawerAbierto = true;
                 if (!dlg.open) dlg.showModal();
                 if (detail && (detail.personalId || detail.horarioFijo || detail.autoSingle)) {
                     this.$dispatch('precargar-drawer-masivo', detail);
                 }
             },
             cerrar() {
                 const dlg = this.$refs.drawerMasivo;
                 if (!dlg || !dlg.open || dlg.dataset.closing) return;
                 dlg.dataset.closing = '1';
                 const finalizar = () => {
                     delete dlg.dataset.closing;
                     this.drawerAbierto = false;
                     if (dlg.open) dlg.close();
                 };
                 if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                     finalizar();
                     return;
                 }
                 dlg.addEventListener('transitionend', (e) => {
                     if (e.target === dlg) finalizar();
                 }, { once: true });
                 setTimeout(finalizar, 240);
             }
         }"
         @abrir-drawer-masivo.window="abrir($event.detail)"
         @if ($reintentoReparto && $errors->any()) x-init="$nextTick(() => abrir({ repetir: false }))" @endif
         @keydown.escape.window="if (drawerAbierto) cerrar()">
        <dialog x-ref="drawerMasivo"
                aria-labelledby="drawer-masivo-titulo"
                @click="if ($event.target === $refs.drawerMasivo) cerrar()"
                @cancel.prevent="cerrar()"
                @close="drawerAbierto = false"
                class="fc-drawer w-full max-w-lg flex-col overflow-hidden bg-surface-lowest p-0 text-default-font shadow-[-16px_0_48px_-24px_rgba(0,0,0,0.35)]">
            <div class="flex shrink-0 items-center justify-between gap-3 px-6 py-4">
                <div>
                    <h2 id="drawer-masivo-titulo" class="text-title-large font-title-large text-default-font">Asignar horario</h2>
                    <p class="mt-0.5 text-caption font-caption text-subtext-color">{{ $sedeActual?->nombre }} · Varios colaboradores a la vez.</p>
                </div>
                <button type="button" @click="cerrar()" autofocus aria-label="Cerrar"
                        class="flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-pill bg-surface-low text-subtext-color transition hover:bg-surface-container hover:text-default-font active:scale-[0.96] motion-reduce:transition-none">
                    <x-ui.icon name="close" class="text-[20px]" />
                </button>
            </div>

            <form method="post"
                  :action="repetirMasivo ? '{{ route('horarios.fijos.store') }}' : '{{ route('asistencia.horarios') }}'"
                  class="flex min-h-0 flex-1 flex-col"
                  x-data="horarioMasivo(@js($configHorario))"
                  @precargar-drawer-masivo.window="
                      if ($event.detail?.personalId) {
                          seleccionados = [Number($event.detail.personalId)];
                      } else if ($event.detail?.autoSingle && seleccionados.length === 0 && equipo.length === 1) {
                          seleccionados = [Number(equipo[0].id)];
                      }
                      if ($event.detail?.horarioFijo) {
                          modoPuntual = true;
                          plantillaId = null;
                          inicio = $event.detail.horarioFijo.inicio;
                          fin = $event.detail.horarioFijo.fin;
                          dias = [...$event.detail.horarioFijo.dias];
                          personalizadoAbierto = $event.detail.horarioFijo.tipo === 'personalizado';
                      }
                  "
                  @if ($origenModal && $errors->any()) x-init="$nextTick(() => $dispatch('abrir-modal', @js($origenModal)))" @endif>
                @csrf
                <input type="hidden" name="sede_id" value="{{ $sede }}">
                <template x-if="!repetirMasivo">
                    <input type="hidden" name="seleccion_dias" value="1">
                </template>
                <template x-if="!modoPuntual && plantillaId">
                    <input type="hidden" name="plantilla_horario_id" :value="plantillaId">
                </template>
                <input type="hidden" name="inicio" :value="inicio">
                <input type="hidden" name="fin" :value="fin">
                <template x-if="!repetirMasivo">
                    <div>
                        <input type="hidden" name="desde" :value="desde">
                        <input type="hidden" name="hasta" :value="hasta">
                    </div>
                </template>
                <template x-for="id in seleccionados" :key="'pid-' + id">
                    <input type="hidden" name="personal_ids[]" :value="id">
                </template>
                <template x-for="d in dias" :key="'dia-' + d">
                    <input type="hidden" name="dias[]" :value="d">
                </template>

                <div class="flex-1 space-y-6 overflow-y-auto px-6 py-4">
                    {{-- Paso 1: Turno, horas y días --}}
                    <div class="space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-body-bold font-body-bold text-default-font">1. Turno y días</h3>
                            <span class="rounded-pill bg-surface-low px-2.5 py-1 text-[11px] font-medium tabular-nums text-subtext-color" x-text="duracionTexto"></span>
                        </div>

                        <div class="grid grid-cols-2 gap-2">
                            @foreach ([
                                ['id' => 'manana', 'nombre' => 'Mañana', 'rango' => '06-14', 'suave' => '6:00 – 14:00', 'inicio' => '06:00', 'fin' => '14:00', 'activo' => 'bg-secondary-container text-on-secondary-container'],
                                ['id' => 'tarde', 'nombre' => 'Tarde', 'rango' => '14-22', 'suave' => '14:00 – 22:00', 'inicio' => '14:00', 'fin' => '22:00', 'activo' => 'bg-alert-bg text-alert-text'],
                                ['id' => 'full', 'nombre' => 'Full', 'rango' => '08-17', 'suave' => '8:00 – 17:00', 'inicio' => '08:00', 'fin' => '17:00', 'activo' => 'bg-success-bg text-success-text'],
                            ] as $presetWs)
                                <button type="button"
                                        @click="aplicarPresetWorkspace(@js($presetWs))"
                                        :class="presetWorkspaceActivo(@js($presetWs)) ? '{{ $presetWs['activo'] }}' : 'bg-surface-low text-default-font hover:bg-surface-container/80'"
                                        class="flex cursor-pointer flex-col items-start rounded-2xl px-3.5 py-2.5 text-left transition">
                                    <span class="text-caption font-body-bold">{{ $presetWs['nombre'] }}</span>
                                    <span class="text-[11px] tabular-nums opacity-80">
                                        {{ $presetWs['suave'] }}
                                        <span class="sr-only">{{ $presetWs['rango'] }}</span>
                                    </span>
                                </button>
                            @endforeach
                            <button type="button"
                                    @click="activarPersonalizado(); $nextTick(() => document.getElementById('ws-hora-inicio')?.focus())"
                                    :class="personalizadoAbierto ? 'bg-surface-highest text-default-font' : 'bg-surface-low text-default-font hover:bg-surface-container/80'"
                                    class="flex cursor-pointer flex-col items-start rounded-2xl px-3.5 py-2.5 text-left transition">
                                <span class="text-caption font-body-bold">Personalizado</span>
                                <span class="text-[11px] tabular-nums opacity-80" x-text="personalizadoAbierto && etiquetaTurnoCorto ? etiquetaTurnoCorto : 'Ajustar horas'"></span>
                            </button>
                        </div>

                        @if ($plantillas->isNotEmpty())
                            <div class="space-y-1.5 pt-1">
                                <p class="text-[11px] font-medium text-subtext-color">Plantillas de la sede</p>
                                <div class="space-y-1.5">
                                    @foreach ($plantillas as $p)
                                        <button type="button"
                                                @click="seleccionarPlantilla(@js($p))"
                                                :class="!modoPuntual && Number(plantillaId) === {{ $p->id }} ? 'bg-secondary-container text-on-secondary-container' : 'bg-surface-low text-default-font hover:bg-surface-container/80'"
                                                class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-2xl px-3.5 py-2.5 text-left transition">
                                            <span class="truncate text-caption font-body-bold">{{ $p->nombre }}</span>
                                            <span class="text-caption tabular-nums opacity-80">{{ $p->inicio }} a {{ $p->fin }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        {{-- Cápsula suave de horas siempre visible (sin bordes) --}}
                        <div class="space-y-2.5 rounded-2xl bg-surface-low p-2.5">
                            <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2">
                                <label for="ws-hora-inicio" class="cursor-pointer rounded-xl bg-surface-lowest px-3.5 py-2 transition focus-within:shadow-[0_2px_10px_rgb(0_0_0/0.06)] dark:bg-surface-container">
                                    <span class="block text-[11px] text-subtext-color">Entrada</span>
                                    <input id="ws-hora-inicio" type="time" x-model="inicio" @input="editarHorasManual()"
                                           class="fc-input-plain mt-0.5 block w-full bg-transparent p-0 text-body-bold font-body-bold tabular-nums text-default-font outline-none">
                                </label>
                                <x-ui.icon name="arrow_right" class="text-[16px] text-subtext-color/60" />
                                <label for="ws-hora-fin" class="cursor-pointer rounded-xl bg-surface-lowest px-3.5 py-2 transition focus-within:shadow-[0_2px_10px_rgb(0_0_0/0.06)] dark:bg-surface-container">
                                    <span class="block text-[11px] text-subtext-color">Salida</span>
                                    <input id="ws-hora-fin" type="time" x-model="fin" @input="editarHorasManual()"
                                           class="fc-input-plain mt-0.5 block w-full bg-transparent p-0 text-body-bold font-body-bold tabular-nums text-default-font outline-none">
                                </label>
                            </div>
                            <div class="fc-collapse" :data-open="(personalizadoAbierto && !repetirMasivo) ? 'true' : 'false'" :inert="!(personalizadoAbierto && !repetirMasivo)">
                                <div class="fc-collapse-inner">
                                    <div class="space-y-2 px-1 pt-1">
                                        <label class="flex cursor-pointer items-center justify-between gap-2 text-caption text-default-font">
                                            <span>Guardar como plantilla en la sede</span>
                                            <input type="checkbox" name="guardar_plantilla" value="1" x-model="guardarPlantilla" @change="alCambiarGuardarPlantilla()" class="fc-switch">
                                        </label>
                                        <div class="fc-collapse" :data-open="guardarPlantilla ? 'true' : 'false'" :inert="!guardarPlantilla">
                                            <div class="fc-collapse-inner">
                                                <div class="p-0.5">
                                                    <input type="text" name="nombre_plantilla" maxlength="80"
                                                           x-model="nombrePlantilla" @input="nombrePlantillaManual = true" placeholder="Nombre de la plantilla (ej. Apertura)"
                                                           class="fc-input-plain block w-full rounded-xl bg-surface-lowest px-3.5 py-2 text-caption text-default-font outline-none dark:bg-surface-container">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="space-y-2 pt-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-caption font-medium text-subtext-color">Días a aplicar</span>
                                <div class="flex items-center gap-1 text-[11px]">
                                    <button type="button" @click="aplicarDias([1, 2, 3, 4, 5])"
                                            :class="diasCoinciden([1, 2, 3, 4, 5]) ? 'bg-surface-container font-body-bold text-default-font' : 'text-subtext-color hover:bg-surface-low'"
                                            class="cursor-pointer rounded-pill px-2.5 py-0.5 transition">L–V</button>
                                    <button type="button" @click="aplicarDias([1, 2, 3, 4, 5, 6])"
                                            :class="diasCoinciden([1, 2, 3, 4, 5, 6]) ? 'bg-surface-container font-body-bold text-default-font' : 'text-subtext-color hover:bg-surface-low'"
                                            class="cursor-pointer rounded-pill px-2.5 py-0.5 transition">L–S</button>
                                    <button type="button" @click="aplicarDias([1, 2, 3, 4, 5, 6, 7])"
                                            :class="diasCoinciden([1, 2, 3, 4, 5, 6, 7]) ? 'bg-surface-container font-body-bold text-default-font' : 'text-subtext-color hover:bg-surface-low'"
                                            class="cursor-pointer rounded-pill px-2.5 py-0.5 transition">Todos</button>
                                </div>
                            </div>
                            <div class="grid grid-cols-7 gap-1.5">
                                @foreach ($diasCortas as $num => $corta)
                                    <button type="button"
                                            @click="toggleDia({{ $num }})"
                                            :class="dias.includes({{ $num }}) ? 'bg-secondary-container font-body-bold text-on-secondary-container' : 'bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font'"
                                            class="flex h-10 cursor-pointer items-center justify-center rounded-2xl text-caption transition">
                                        {{ $corta }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    {{-- Paso 2: Frecuencia --}}
                    <div class="space-y-2.5">
                        <h3 class="text-body-bold font-body-bold text-default-font">2. Frecuencia</h3>
                        <label class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3">
                            <span class="min-w-0">
                                <span class="block text-caption font-body-bold text-default-font">Repetir cada semana</span>
                                <span class="mt-0.5 block text-[11px] text-subtext-color"
                                      x-text="repetirMasivo ? ('Horario fijo permanente · ' + resumenDias(dias)) : 'Solo en las fechas seleccionadas'"></span>
                            </span>
                            <input type="checkbox" x-model="repetirMasivo" class="fc-switch">
                        </label>

                        {{-- Fechas solo visibles cuando NO repite cada semana --}}
                        <div class="fc-collapse" :data-open="!repetirMasivo ? 'true' : 'false'" :inert="repetirMasivo">
                            <div class="fc-collapse-inner">
                                <div class="space-y-2.5">
                                    <div class="space-y-2.5 rounded-2xl bg-surface-low p-3">
                                        <div class="flex flex-wrap gap-1.5">
                                            @foreach ($periodosCortos as $per)
                                                <button type="button"
                                                        @click="aplicarPeriodo('{{ $per['id'] }}')"
                                                        :class="periodoActivo('{{ $per['id'] }}') ? 'bg-surface-highest font-body-bold text-default-font' : 'bg-surface-lowest text-subtext-color hover:bg-surface-container dark:bg-surface-container'"
                                                        class="cursor-pointer rounded-pill px-2.5 py-1 text-[11px] transition active:scale-[0.98] motion-reduce:transition-none">
                                                    {{ $per['etiqueta'] }}
                                                </button>
                                            @endforeach
                                        </div>
                                        <div class="grid grid-cols-2 gap-2">
                                            <label for="ws-desde" class="cursor-pointer rounded-xl bg-surface-lowest px-3 py-2 dark:bg-surface-container">
                                                <span class="block text-[11px] text-subtext-color">Desde</span>
                                                <input id="ws-desde" type="date" x-model="desde"
                                                       class="fc-input-plain mt-0.5 block w-full bg-transparent p-0 text-caption font-medium tabular-nums text-default-font outline-none">
                                            </label>
                                            <label for="ws-hasta" class="cursor-pointer rounded-xl bg-surface-lowest px-3 py-2 dark:bg-surface-container">
                                                <span class="block text-[11px] text-subtext-color">Hasta</span>
                                                <input id="ws-hasta" type="date" x-model="hasta"
                                                       class="fc-input-plain mt-0.5 block w-full bg-transparent p-0 text-caption font-medium tabular-nums text-default-font outline-none">
                                            </label>
                                        </div>
                                    </div>

                                    <label class="flex cursor-pointer items-center justify-between gap-2 rounded-2xl bg-surface-low px-4 py-3 text-caption text-default-font">
                                        <span>Omitir conflictos existentes</span>
                                        <input type="hidden" name="omitir_conflictos" value="0">
                                        <input type="checkbox" name="omitir_conflictos" value="1" x-model="omitirConflictos" class="fc-switch">
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Paso 3: Colaboradores --}}
                    <div class="space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <h3 class="text-body-bold font-body-bold text-default-font">3. Colaboradores</h3>
                                <span class="rounded-pill bg-surface-low px-2 py-0.5 text-[11px] font-medium tabular-nums text-subtext-color"
                                      x-text="seleccionados.length + ' de ' + equipo.length"></span>
                            </div>
                            <button type="button" @click="toggleVisibles()"
                                    class="cursor-pointer rounded-pill bg-surface-low px-3 py-1 text-caption font-body-bold text-default-font transition hover:bg-surface-container"
                                    x-text="todosVisiblesSeleccionados ? 'Quitar todos' : 'Seleccionar todos'"></button>
                        </div>

                        @if ($equipo->count() > 5)
                            <div class="relative">
                                <x-ui.icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-[16px] text-subtext-color" />
                                <input type="search" x-model="q" placeholder="Buscar colaborador..." aria-label="Buscar colaborador"
                                       class="w-full rounded-pill bg-surface-low py-2 pl-9 pr-3.5 text-caption text-default-font outline-none">
                            </div>
                        @endif

                        <div class="max-h-52 space-y-1.5 overflow-y-auto rounded-2xl bg-surface-low p-2">
                            <template x-for="persona in visibles" :key="'masivo-' + persona.id">
                                <label :class="estaSeleccionado(persona.id) ? 'bg-surface-lowest shadow-[0_1px_3px_rgb(0_0_0/0.05)] dark:bg-surface-highest' : 'hover:bg-surface-container/50'"
                                       class="flex cursor-pointer items-center justify-between gap-3 rounded-xl px-3 py-2.5 transition">
                                    <input type="checkbox" :checked="estaSeleccionado(persona.id)" @change="togglePersona(persona.id)" class="sr-only">
                                    <span class="flex min-w-0 items-center gap-2.5">
                                        <span :class="estaSeleccionado(persona.id) ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-container text-transparent'"
                                              class="grid size-5 shrink-0 place-items-center rounded-pill transition">
                                            <svg class="size-3" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M2.5 6.2 5 8.7 9.5 3.5" />
                                            </svg>
                                        </span>
                                        <span class="grid size-8 shrink-0 place-items-center rounded-pill bg-surface-container text-[11px] font-body-bold text-default-font"
                                              x-text="iniciales(persona.nombre)"></span>
                                        <span class="min-w-0">
                                            <span class="block truncate text-caption font-body-bold text-default-font" x-text="persona.nombre"></span>
                                            <span class="block truncate text-[11px] text-subtext-color" x-text="persona.rol"></span>
                                        </span>
                                    </span>
                                </label>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="flex shrink-0 items-center justify-between gap-3 bg-surface-low/70 px-6 py-4 dark:bg-surface-low">
                    <div class="min-w-0">
                        <p x-show="repetirMasivo" class="text-caption font-body-bold text-default-font"
                           x-text="seleccionados.length > 0 ? ('Se repite cada semana · ' + seleccionados.length + ' ' + (seleccionados.length === 1 ? 'colaborador' : 'colaboradores')) : 'Selecciona al menos un colaborador.'"></p>
                        <p x-show="!repetirMasivo" x-cloak class="text-caption font-body-bold tabular-nums text-default-font"
                           x-text="seleccionados.length + ' pers × ' + resumenRango.diasCoincidentes + 'd = ' + totalJornadas + ' jornadas'"></p>
                        <p x-show="!repetirMasivo && avisoValidacion" x-cloak class="truncate text-[11px] text-alert-text" x-text="avisoValidacion"></p>
                    </div>
                    <x-ui.button type="submit"
                                 data-loading-text="Guardando..."
                                 ::disabled="repetirMasivo ? (seleccionados.length === 0 || duracion.invalido || dias.length === 0) : !puedeGuardar"
                                 class="whitespace-nowrap">
                        <span x-show="repetirMasivo">Guardar horario fijo</span>
                        <span x-show="!repetirMasivo" x-cloak>Aplicar horario</span>
                    </x-ui.button>
                </div>
            </form>
        </dialog>
    </div>

    {{-- Drawer D: Plantillas --}}
    <div x-data="{
             drawerAbierto: false,
             abrir() {
                 const dlg = this.$refs.drawerPlantillas;
                 if (!dlg) return;
                 delete dlg.dataset.closing;
                 this.drawerAbierto = true;
                 if (!dlg.open) dlg.showModal();
             },
             cerrar() {
                 const dlg = this.$refs.drawerPlantillas;
                 if (!dlg || !dlg.open || dlg.dataset.closing) return;
                 dlg.dataset.closing = '1';
                 const finalizar = () => {
                     delete dlg.dataset.closing;
                     this.drawerAbierto = false;
                     if (dlg.open) dlg.close();
                 };
                 if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                     finalizar();
                     return;
                 }
                 dlg.addEventListener('transitionend', (e) => {
                     if (e.target === dlg) finalizar();
                 }, { once: true });
                 setTimeout(finalizar, 240);
             }
         }"
         @abrir-drawer-plantillas.window="abrir()"
         @keydown.escape.window="if (drawerAbierto) cerrar()">
        <dialog x-ref="drawerPlantillas"
                aria-labelledby="drawer-plantillas-titulo"
                @click="if ($event.target === $refs.drawerPlantillas) cerrar()"
                @cancel.prevent="cerrar()"
                @close="drawerAbierto = false"
                class="fc-drawer w-full max-w-md flex-col overflow-hidden bg-surface-lowest p-0 text-default-font shadow-[-16px_0_48px_-24px_rgba(0,0,0,0.35)]">
            <div class="flex shrink-0 items-center justify-between gap-3 px-6 py-4">
                <div>
                    <h2 id="drawer-plantillas-titulo" class="text-title-large font-title-large text-default-font">
                        Plantillas ({{ $plantillas->count() }})
                    </h2>
                    <p class="mt-0.5 text-caption font-caption text-subtext-color">Turnos reutilizables de {{ $sedeActual?->nombre }}.</p>
                </div>
                <button type="button" @click="cerrar()" autofocus aria-label="Cerrar"
                        class="flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-pill bg-surface-low text-subtext-color transition hover:bg-surface-container hover:text-default-font active:scale-[0.96] motion-reduce:transition-none">
                    <x-ui.icon name="close" class="text-[20px]" />
                </button>
            </div>

            <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-6 py-5">
                <x-ui.button type="button" @click="cerrar(); $dispatch('abrir-modal', 'nuevo-horario')">
                    + Nueva plantilla
                </x-ui.button>

                @if ($plantillas->isEmpty())
                    <x-ui.empty-state icono="schedule" titulo="Sin plantillas guardadas" descripcion="Crea una plantilla reutilizable para asignar turnos frecuentes en un clic." />
                @else
                    <ul class="rounded-2xl bg-surface-lowest">
                        @foreach ($plantillas as $p)
                            <li class="flex items-center justify-between gap-3 p-4">
                                <div class="min-w-0">
                                    <p class="truncate text-body-bold font-body-bold text-default-font">{{ $p->nombre }}</p>
                                    <p class="text-caption font-caption tabular-nums text-subtext-color">
                                        {{ $p->inicio }} a {{ $p->fin }} · {{ $resumirDias($p->dias) }}
                                    </p>
                                </div>
                                <div class="flex shrink-0 items-center gap-1">
                                    <button type="button"
                                            @click="cerrar(); $dispatch('abrir-modal', 'editar-horario-{{ $p->id }}')"
                                            aria-label="Editar {{ $p->nombre }}"
                                            class="inline-flex size-8 cursor-pointer items-center justify-center rounded-pill text-subtext-color transition hover:bg-surface-container hover:text-default-font">
                                        <x-ui.icon name="edit" class="text-[16px]" />
                                    </button>
                                    <form method="post"
                                          action="{{ route('horarios.plantillas.destroy', $p->id) }}"
                                          data-confirmar="Se quitará del catálogo, pero las jornadas ya asignadas se conservan."
                                          data-confirmar-titulo="¿Eliminar horario?"
                                          data-confirmar-boton="Eliminar">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                data-submit-lock
                                                aria-label="Eliminar {{ $p->nombre }}"
                                                class="inline-flex size-8 cursor-pointer items-center justify-center rounded-pill text-subtext-color transition hover:bg-error-bg hover:text-error-text">
                                            <x-ui.icon name="delete" class="text-[16px]" />
                                        </button>
                                    </form>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </dialog>
    </div>
@endsection

@push('modales')
    <x-ui.modal id="nuevo-horario" titulo="Nueva plantilla de horario" subtitulo="Guárdala en la sede para aplicarla en 1 clic" maxWidth="max-w-[520px]">
        <form method="post"
              action="{{ route('horarios.plantillas.store') }}"
              class="space-y-4"
              x-data="formPlantilla(@js([
                  'nombre' => $origenModal === 'nuevo-horario' ? old('nombre', '') : '',
                  'inicio' => $origenModal === 'nuevo-horario' ? old('inicio', '08:00') : '08:00',
                  'fin' => $origenModal === 'nuevo-horario' ? old('fin', '14:00') : '14:00',
                  'dias' => $origenModal === 'nuevo-horario' ? array_map('intval', (array) old('dias', [1, 2, 3, 4, 5, 6])) : [1, 2, 3, 4, 5, 6],
                  'existentes' => $plantillas->pluck('nombre')->values()->all(),
              ]))">
            @csrf
            <input type="hidden" name="sede_id" value="{{ $sede }}">
            <input type="hidden" name="_origen_modal" value="nuevo-horario">

            <div class="flex flex-wrap gap-1.5">
                <template x-for="preset in presets" :key="preset.id">
                    <button type="button"
                            @click="aplicarPreset(preset)"
                            :class="presetActivo(preset) ? 'bg-surface-highest font-body-bold text-default-font' : 'bg-surface-low text-subtext-color hover:bg-surface-container'"
                            class="cursor-pointer rounded-pill px-3 py-1 text-caption font-caption transition">
                        <span x-text="preset.etiqueta"></span>
                    </button>
                </template>
            </div>

            <div>
                <x-ui.input id="nuevo-horario-nombre" name="nombre" label="Nombre del horario" maxlength="80" x-model="nombre" @input="nombreManual = true" required />
                <p x-cloak x-show="nombreDuplicado" role="alert" class="mt-1 text-caption font-body-bold text-error-text">
                    Ya existe un horario con ese nombre en esta sede.
                </p>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-ui.input id="nuevo-horario-inicio" name="inicio" label="Entrada" type="time" x-model="inicio" required />
                <x-ui.input id="nuevo-horario-fin" name="fin" label="Salida" type="time" x-model="fin" required />
            </div>

            <fieldset class="space-y-2">
                <legend class="text-body-bold font-body-bold text-default-font">Días habituales</legend>
                <div class="grid grid-cols-7 gap-1.5">
                    @foreach ($diasEtiquetas as $num => $etiqueta)
                        <label :class="dias.includes({{ $num }}) ? 'bg-secondary-container font-body-bold text-on-secondary-container dark:bg-surface-highest dark:text-default-font' : 'bg-surface-low text-subtext-color hover:bg-surface-container'"
                               class="flex h-10 cursor-pointer items-center justify-center rounded-2xl text-caption transition select-none">
                            <input type="checkbox" name="dias[]" value="{{ $num }}" class="sr-only" :checked="dias.includes({{ $num }})" @change="toggleDia({{ $num }})">
                            <span>{{ $etiqueta }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-horario')">Cancelar</x-ui.button>
                <x-ui.button type="submit" data-loading-text="Creando..." ::disabled="!puedeGuardar">Crear horario</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    @foreach ($plantillas as $p)
        <x-ui.modal id="editar-horario-{{ $p->id }}" titulo="Editar horario" subtitulo="{{ $p->nombre }}" maxWidth="max-w-[520px]">
            <form method="post"
                  action="{{ route('horarios.plantillas.update', $p->id) }}"
                  class="space-y-4"
                  x-data="formPlantilla(@js([
                      'nombre' => $origenModal === 'editar-horario-'.$p->id ? old('nombre', $p->nombre) : $p->nombre,
                      'inicio' => $origenModal === 'editar-horario-'.$p->id ? old('inicio', $p->inicio) : $p->inicio,
                      'fin' => $origenModal === 'editar-horario-'.$p->id ? old('fin', $p->fin) : $p->fin,
                      'dias' => $origenModal === 'editar-horario-'.$p->id ? array_map('intval', (array) old('dias', $p->dias)) : $p->dias,
                      'existentes' => $plantillas->where('id', '!=', $p->id)->pluck('nombre')->values()->all(),
                  ]))">
                @csrf
                @method('PUT')
                <input type="hidden" name="_origen_modal" value="editar-horario-{{ $p->id }}">

                <div>
                    <x-ui.input id="editar-{{ $p->id }}-nombre" name="nombre" label="Nombre del horario" :value="$p->nombre" maxlength="80" x-model="nombre" @input="nombreManual = true" required />
                    <p x-cloak x-show="nombreDuplicado" role="alert" class="mt-1 text-caption font-body-bold text-error-text">
                        Ya existe un horario con ese nombre en esta sede.
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <x-ui.input id="editar-{{ $p->id }}-inicio" name="inicio" label="Entrada" type="time" :value="$p->inicio" x-model="inicio" required />
                    <x-ui.input id="editar-{{ $p->id }}-fin" name="fin" label="Salida" type="time" :value="$p->fin" x-model="fin" required />
                </div>

                <fieldset class="space-y-2">
                    <legend class="text-body-bold font-body-bold text-default-font">Días habituales</legend>
                    <div class="grid grid-cols-7 gap-1.5">
                        @foreach ($diasEtiquetas as $num => $etiqueta)
                            <label :class="dias.includes({{ $num }}) ? 'bg-secondary-container font-body-bold text-on-secondary-container dark:bg-surface-highest dark:text-default-font' : 'bg-surface-low text-subtext-color hover:bg-surface-container'"
                                   class="flex h-10 cursor-pointer items-center justify-center rounded-2xl text-caption transition select-none">
                                <input type="checkbox" name="dias[]" value="{{ $num }}" class="sr-only" :checked="dias.includes({{ $num }})" @change="toggleDia({{ $num }})">
                                <span>{{ $etiqueta }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-horario-{{ $p->id }}')">Cancelar</x-ui.button>
                    <x-ui.button type="submit" data-loading-text="Guardando..." ::disabled="!puedeGuardar">Guardar cambios</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endforeach
@endpush
