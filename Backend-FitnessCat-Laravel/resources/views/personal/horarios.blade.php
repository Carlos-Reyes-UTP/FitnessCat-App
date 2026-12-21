@extends('layouts.app')
@section('titulo', 'Horarios del equipo')

@section('encabezado')
    <header class="flex w-full flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Equipo y sedes</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Horarios del equipo</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button variant="outlined" :href="route('asistencia.index', ['sede_id' => $sede, 'mes' => $mes])">
                Ver asistencia
            </x-ui.button>
            <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-horario')" class="active:scale-[0.98]">
                <x-ui.icon name="plus" class="text-[18px]" />
                <span>Nuevo horario</span>
            </x-ui.button>
        </div>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-equipo')
    @include('partials.filtro-sede-mes')

    @php
        $hoy = now('America/Lima')->toDateString();
        $diasEtiquetas = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];
        $duracionPlantilla = static function (string $inicio, string $fin): string {
            [$hi, $mi] = array_map('intval', explode(':', $inicio));
            [$hf, $mf] = array_map('intval', explode(':', $fin));
            $minIni = $hi * 60 + $mi;
            $minFin = $hf * 60 + $mf;
            $nocturno = $minFin < $minIni;
            $total = $nocturno ? (1440 - $minIni + $minFin) : ($minFin - $minIni);
            $h = intdiv($total, 60);
            $m = $total % 60;
            $texto = $m > 0 ? "{$h} h {$m} min" : "{$h} h";

            return $nocturno ? "{$texto} · nocturno" : $texto;
        };

        $seleccionInicial = collect(old('personal_ids', old('personal_id') ? [old('personal_id')] : []))
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->values()
            ->all();

        $reintentoReparto = (int) old('seleccion_dias') === 1 || old('personal_ids') !== null || old('personal_id') !== null;
        $modoPuntualInicial = $reintentoReparto && old('plantilla_horario_id') === null;
        $plantillaInicial = (int) old('plantilla_horario_id', session('plantilla_seleccionada_id', $plantillas->first()?->id ?? 0));

        $configHorario = [
            'equipo' => $equipo->values()->all(),
            'plantillas' => $plantillas->values()->all(),
            'hoy' => $hoy,
            'seleccionados' => $seleccionInicial,
            'plantillaInicial' => $plantillaInicial ?: null,
            'modoPuntual' => $modoPuntualInicial,
            'desde' => old('desde', $hoy),
            'hasta' => old('hasta', $hoy),
            'inicio' => $modoPuntualInicial ? old('inicio', '') : '',
            'fin' => $modoPuntualInicial ? old('fin', '') : '',
            'dias' => $reintentoReparto ? array_map('intval', (array) old('dias', [])) : null,
            'omitirConflictos' => (bool) old('omitir_conflictos', true),
        ];
    @endphp

    <div
        class="w-full space-y-6"
        x-data="horarioMasivo(@js($configHorario))"
        @if ($errors->has('nombre')) x-init="$dispatch('abrir-modal', 'nuevo-horario')" @endif
    >
        {{-- Sección 1: Catálogo de horarios creados por el gimnasio --}}
        <section class="card-enter w-full rounded-card bg-surface-lowest p-6">
            <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-title-medium font-title-medium text-default-font">Horarios de esta sede</h2>
                    <p class="mt-0.5 text-caption font-caption text-subtext-color">Define los turnos reales de tu gimnasio y selecciona uno para repartirlo al equipo.</p>
                </div>
                <span class="text-caption font-caption text-subtext-color">
                    {{ $plantillas->count() }} {{ $plantillas->count() === 1 ? 'horario' : 'horarios' }}
                </span>
            </div>

            @if ($plantillas->isEmpty())
                <x-ui.empty-state
                    icono="schedule"
                    titulo="Aún no creaste horarios para esta sede"
                    descripcion="Crea los horarios reales de tu gimnasio (por ejemplo apertura, tarde o fin de semana) y luego repártelos a tu equipo."
                >
                    <x-slot:accion>
                        <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-horario')">Crear primer horario</x-ui.button>
                    </x-slot:accion>
                </x-ui.empty-state>
            @else
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($plantillas as $p)
                        <article
                            :class="!modoPuntual && Number(plantillaId) === {{ $p->id }} ? 'border-brand-primary bg-secondary-container/35' : 'border-surface-high bg-surface-low/70'"
                            class="flex flex-col justify-between gap-4 rounded-2xl border border-solid p-4 transition"
                        >
                            <div class="space-y-2.5">
                                <div class="flex items-start justify-between gap-2">
                                    <h3 class="text-body-bold font-body-bold text-default-font">{{ $p->nombre }}</h3>
                                    <span
                                        x-cloak
                                        x-show="!modoPuntual && Number(plantillaId) === {{ $p->id }}"
                                        class="shrink-0 rounded-pill bg-brand-primary px-2.5 py-0.5 text-[11px] font-body-bold text-on-brand-primary"
                                    >
                                        Seleccionado
                                    </span>
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-title-medium font-title-medium tabular-nums text-default-font">{{ $p->inicio }} a {{ $p->fin }}</span>
                                    <x-ui.badge tono="gris">{{ $duracionPlantilla($p->inicio, $p->fin) }}</x-ui.badge>
                                </div>

                                <div class="flex flex-wrap gap-1">
                                    @foreach ($p->dias as $d)
                                        <span class="rounded-pill bg-surface-lowest px-2 py-0.5 text-[11px] font-caption text-subtext-color">{{ $diasEtiquetas[$d] ?? $d }}</span>
                                    @endforeach
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5 border-t border-solid border-surface-high pt-3">
                                <button
                                    type="button"
                                    @click="seleccionarPlantilla(@js($p))"
                                    :class="!modoPuntual && Number(plantillaId) === {{ $p->id }} ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-lowest text-default-font hover:bg-surface-container'"
                                    class="cursor-pointer rounded-pill px-3 py-1.5 text-caption font-body-bold transition active:scale-[0.98]"
                                    x-text="!modoPuntual && Number(plantillaId) === {{ $p->id }} ? 'Listo para repartir' : 'Usar para repartir'"
                                >
                                    Usar para repartir
                                </button>
                                <button
                                    type="button"
                                    @click="$dispatch('abrir-modal', 'editar-horario-{{ $p->id }}')"
                                    class="cursor-pointer rounded-pill bg-surface-lowest px-3 py-1.5 text-caption font-caption text-default-font transition hover:bg-surface-container"
                                >
                                    Editar
                                </button>
                                <form method="post" action="{{ route('horarios.plantillas.destroy', $p->id) }}" class="ml-auto">
                                    @csrf
                                    @method('DELETE')
                                    <button
                                        type="submit"
                                        class="cursor-pointer rounded-pill px-2.5 py-1.5 text-caption font-caption text-error-text transition hover:bg-error-bg"
                                    >
                                        Eliminar
                                    </button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Sección 2: Reparto masivo siempre visible --}}
        <section class="card-enter w-full rounded-card bg-surface-lowest p-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-title-medium font-title-medium text-default-font">Repartir horario al equipo</h2>
                    <p class="mt-0.5 text-caption font-caption text-subtext-color">Selecciona a los colaboradores, define el rango de fechas y asigna sus jornadas en un solo paso.</p>
                </div>
                <div class="flex items-center gap-1.5 rounded-pill bg-surface-low p-1" role="group" aria-label="Origen del horario">
                    <button
                        type="button"
                        @click="usarPlantillas()"
                        :class="!modoPuntual ? 'bg-brand-primary text-on-brand-primary' : 'text-subtext-color hover:text-default-font'"
                        class="cursor-pointer rounded-pill px-3.5 py-1.5 text-caption font-body-bold transition"
                    >
                        Usar horario creado
                    </button>
                    <button
                        type="button"
                        @click="usarHorarioPuntual()"
                        :class="modoPuntual ? 'bg-brand-primary text-on-brand-primary' : 'text-subtext-color hover:text-default-font'"
                        class="cursor-pointer rounded-pill px-3.5 py-1.5 text-caption font-body-bold transition"
                    >
                        Horario puntual
                    </button>
                </div>
            </div>

            <form method="post" action="{{ route('asistencia.horarios') }}" aria-label="Repartir horario al equipo" class="mt-5 space-y-5 border-t border-solid border-surface-high pt-5">
                @csrf
                <input type="hidden" name="sede_id" value="{{ $sede }}">
                <input type="hidden" name="seleccion_dias" value="1">
                <input type="hidden" name="plantilla_horario_id" :value="plantillaId" :disabled="modoPuntual || !plantillaId">
                <template x-for="id in seleccionados" :key="id">
                    <input type="hidden" name="personal_ids[]" :value="id">
                </template>
                <template x-for="d in dias" :key="'dia-' + d">
                    <input type="hidden" name="dias[]" :value="d">
                </template>

                <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                    {{-- Columna 1: Colaboradores --}}
                    <div class="space-y-3 lg:col-span-6">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-body-bold font-body-bold text-default-font">1. Selecciona colaboradores</h3>
                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="todosVisiblesSeleccionados ? deseleccionarVisibles() : seleccionarVisibles()"
                                    :disabled="visibles.length === 0"
                                    class="cursor-pointer rounded-pill bg-surface-low px-3 py-1 text-caption font-body-bold text-default-font transition hover:bg-surface-container disabled:cursor-not-allowed disabled:opacity-40"
                                    x-text="todosVisiblesSeleccionados ? 'Quitar visibles' : 'Seleccionar visibles'"
                                ></button>
                                <button
                                    type="button"
                                    x-cloak
                                    x-show="seleccionados.length > 0"
                                    @click="limpiarSeleccion()"
                                    class="cursor-pointer rounded-pill px-2.5 py-1 text-caption font-body-bold text-error-text transition hover:bg-error-bg"
                                >
                                    Limpiar
                                </button>
                            </div>
                        </div>

                        <div class="relative flex items-center">
                            <x-ui.icon name="search" class="pointer-events-none absolute left-3.5 text-[18px] text-subtext-color" />
                            <input
                                type="search"
                                x-model="q"
                                aria-label="Buscar trabajador o rol"
                                placeholder="Buscar trabajador o rol..."
                                autocorrect="off"
                                autocapitalize="none"
                                spellcheck="false"
                                class="w-full rounded-pill border border-solid border-surface-high bg-surface-low py-2 pl-10 pr-10 text-caption font-caption text-default-font outline-none transition placeholder:text-subtext-color"
                            >
                            <button
                                type="button"
                                x-cloak
                                x-show="q !== ''"
                                @click="q = ''"
                                aria-label="Limpiar búsqueda de colaboradores"
                                class="absolute right-2 inline-flex size-6 cursor-pointer items-center justify-center rounded-pill bg-surface-container text-subtext-color hover:bg-surface-high hover:text-default-font"
                            >
                                <x-ui.icon name="close" class="text-[14px]" />
                            </button>
                        </div>

                        <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5" role="group" aria-label="Filtrar colaboradores">
                            <button
                                type="button"
                                @click="filtro = 'todos'"
                                :class="filtro === 'todos' ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font'"
                                class="shrink-0 cursor-pointer rounded-pill px-3 py-1 text-caption font-body-bold transition active:scale-[0.98]"
                            >
                                Todos ({{ $equipo->count() }})
                            </button>
                            <button
                                type="button"
                                @click="filtro = 'sin_horario'"
                                :class="filtro === 'sin_horario' ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font'"
                                class="shrink-0 cursor-pointer rounded-pill px-3 py-1 text-caption font-body-bold transition active:scale-[0.98]"
                            >
                                Sin horario (<span x-text="sinHorarioCount"></span>)
                            </button>
                            @foreach ($rolesEquipo as $rolNombre)
                                <button
                                    type="button"
                                    @click="filtro = @js($rolNombre)"
                                    :class="filtro === @js($rolNombre) ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font'"
                                    class="shrink-0 cursor-pointer rounded-pill px-3 py-1 text-caption font-body-bold transition active:scale-[0.98]"
                                >
                                    {{ $rolNombre }}
                                </button>
                            @endforeach
                        </div>

                        <div class="fc-scroll-area max-h-80 divide-y divide-surface-high/60 rounded-2xl border border-solid border-surface-high bg-surface-low/50">
                            <template x-for="p in visibles" :key="p.id">
                                <label
                                    :class="estaSeleccionado(p.id) ? 'bg-secondary-container/50' : 'hover:bg-surface-low'"
                                    class="flex cursor-pointer items-center gap-3 px-3.5 py-2.5 transition"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="estaSeleccionado(p.id)"
                                        @change="togglePersona(p.id)"
                                        class="size-4 shrink-0 accent-brand-primary"
                                    >
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-body-bold font-body-bold text-default-font" x-text="p.nombre"></p>
                                        <p class="truncate text-caption text-subtext-color" x-text="p.rol"></p>
                                    </div>
                                    <span
                                        class="shrink-0 rounded-pill px-2.5 py-0.5 text-[11px] font-caption tabular-nums"
                                        :class="Number(p.jornadas_mes || 0) === 0 ? 'bg-alert-bg text-alert-text' : 'bg-surface-container text-subtext-color'"
                                        x-text="Number(p.jornadas_mes || 0) === 0 ? 'Sin horario' : (p.jornadas_mes + (Number(p.jornadas_mes) === 1 ? ' jornada' : ' jornadas'))"
                                    ></span>
                                </label>
                            </template>
                            <div x-cloak x-show="visibles.length === 0" class="px-4 py-8 text-center text-caption text-subtext-color">
                                No hay colaboradores que coincidan con el filtro actual.
                            </div>
                        </div>

                        @error('personal_ids')
                            <p role="alert" class="text-caption font-body-bold text-error-text">{{ $message }}</p>
                        @enderror
                        @error('personal_id')
                            <p role="alert" class="text-caption font-body-bold text-error-text">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Columna 2: Horario seleccionado y fechas --}}
                    <div class="space-y-4 lg:col-span-6">
                        <h3 class="text-body-bold font-body-bold text-default-font">2. Horario a repartir y fechas</h3>

                        {{-- Modo: Horario creado por el gimnasio --}}
                        <div x-show="!modoPuntual" class="space-y-2.5">
                            @if ($plantillas->isNotEmpty())
                                <span class="block text-caption font-body-bold text-subtext-color">Horario seleccionado</span>
                                <div class="flex flex-wrap gap-1.5">
                                    <template x-for="p in plantillas" :key="p.id">
                                        <button
                                            type="button"
                                            @click="seleccionarPlantilla(p)"
                                            :class="Number(plantillaId) === Number(p.id) ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-low text-default-font hover:bg-surface-container'"
                                            class="cursor-pointer rounded-pill px-3 py-1.5 text-caption font-body-bold tabular-nums transition active:scale-[0.98]"
                                            x-text="p.nombre + ' · ' + p.inicio + ' a ' + p.fin"
                                        ></button>
                                    </template>
                                </div>
                                <div x-cloak x-show="plantillaActiva" class="rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <strong class="text-body-bold font-body-bold text-default-font" x-text="plantillaActiva?.nombre"></strong>
                                        <span class="font-mono text-caption tabular-nums text-default-font" x-text="plantillaActiva ? (plantillaActiva.inicio + ' a ' + plantillaActiva.fin) : ''"></span>
                                    </div>
                                    <p class="mt-0.5 text-caption text-subtext-color" x-text="duracionTexto"></p>
                                </div>
                            @else
                                <div class="space-y-3 rounded-2xl border border-solid border-surface-high bg-surface-low p-4">
                                    <p class="text-caption text-subtext-color">Primero crea un horario propio de tu gimnasio o cambia a <strong class="text-default-font">Horario puntual</strong> para asignar una excepción.</p>
                                    <div class="flex flex-wrap gap-2">
                                        <x-ui.button type="button" @click="$dispatch('abrir-modal', 'nuevo-horario')">Crear primer horario</x-ui.button>
                                        <x-ui.button type="button" variant="outlined" @click="usarHorarioPuntual()">Usar horario puntual</x-ui.button>
                                    </div>
                                </div>
                            @endif
                        </div>

                        {{-- Modo: Horario puntual (excepción sin plantilla) --}}
                        <fieldset x-cloak x-show="modoPuntual" :disabled="!modoPuntual" class="space-y-2">
                            <legend class="sr-only">Horas del turno puntual</legend>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <x-ui.input id="puntual-inicio" name="inicio" label="Entrada" type="time" x-model="inicio" required />
                                <x-ui.input id="puntual-fin" name="fin" label="Salida" type="time" x-model="fin" required />
                            </div>
                            <p class="text-caption font-caption text-subtext-color" x-text="duracionTexto"></p>
                        </fieldset>

                        <div class="space-y-2">
                            <span class="block text-caption font-body-bold text-subtext-color">Periodo rápido</span>
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="per in periodos" :key="per.id">
                                    <button
                                        type="button"
                                        @click="aplicarPeriodo(per.id)"
                                        :class="periodoActivo(per.id) ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-low text-default-font hover:bg-surface-container'"
                                        class="cursor-pointer rounded-pill px-3 py-1.5 text-caption font-body-bold transition active:scale-[0.98]"
                                        x-text="per.etiqueta"
                                    ></button>
                                </template>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <x-ui.input id="repartir-desde" name="desde" label="Desde" type="date" ::min="hoy" x-model="desde" required />
                            <x-ui.input id="repartir-hasta" name="hasta" label="Hasta" type="date" ::min="hoy" x-model="hasta" required />
                        </div>

                        <fieldset class="space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <legend class="text-caption font-body-bold text-subtext-color">Días de aplicación</legend>
                                <div class="flex flex-wrap gap-1.5">
                                    <button
                                        type="button"
                                        @click="aplicarDias([1, 2, 3, 4, 5])"
                                        :class="diasCoinciden([1, 2, 3, 4, 5]) ? 'bg-secondary-container text-on-secondary-container' : 'bg-surface-low text-subtext-color hover:bg-surface-container'"
                                        class="cursor-pointer rounded-pill px-2.5 py-1 text-[11px] font-body-bold transition"
                                    >Lun a Vie</button>
                                    <button
                                        type="button"
                                        @click="aplicarDias([1, 2, 3, 4, 5, 6])"
                                        :class="diasCoinciden([1, 2, 3, 4, 5, 6]) ? 'bg-secondary-container text-on-secondary-container' : 'bg-surface-low text-subtext-color hover:bg-surface-container'"
                                        class="cursor-pointer rounded-pill px-2.5 py-1 text-[11px] font-body-bold transition"
                                    >Lun a Sáb</button>
                                    <button
                                        type="button"
                                        @click="aplicarDias([1, 2, 3, 4, 5, 6, 7])"
                                        :class="diasCoinciden([1, 2, 3, 4, 5, 6, 7]) ? 'bg-secondary-container text-on-secondary-container' : 'bg-surface-low text-subtext-color hover:bg-surface-container'"
                                        class="cursor-pointer rounded-pill px-2.5 py-1 text-[11px] font-body-bold transition"
                                    >Todos</button>
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($diasEtiquetas as $num => $etiqueta)
                                    <label class="fc-choice-pill text-caption font-body-bold">
                                        <input
                                            type="checkbox"
                                            :checked="dias.includes({{ $num }})"
                                            @change="toggleDia({{ $num }})"
                                        >
                                        <span>{{ $etiqueta }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @error('dias')
                                <p role="alert" class="text-caption font-body-bold text-error-text">{{ $message }}</p>
                            @enderror
                        </fieldset>

                        <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-3 transition hover:bg-surface-container">
                            <input type="hidden" name="omitir_conflictos" value="0">
                            <input type="checkbox" name="omitir_conflictos" value="1" x-model="omitirConflictos" class="mt-0.5 size-4 shrink-0 accent-brand-primary">
                            <span class="block">
                                <span class="block text-caption font-body-bold text-default-font">Omitir días que ya tienen horario</span>
                                <span class="block text-caption text-subtext-color">Evita detener el lote si algún colaborador ya tiene turno asignado.</span>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-solid border-surface-high pt-4">
                    <div class="text-caption">
                        <p x-cloak x-show="puedeGuardar" class="font-body-bold text-default-font">
                            <span x-show="!modoPuntual && plantillaActiva" x-text="plantillaActiva ? (plantillaActiva.nombre + ' (' + inicio + ' a ' + fin + ') · ') : ''"></span>
                            <span x-show="modoPuntual" x-text="'Turno puntual (' + inicio + ' a ' + fin + ') · '"></span>
                            <span x-text="seleccionados.length + (seleccionados.length === 1 ? ' trabajador' : ' trabajadores')"></span>
                            · <span x-text="resumenRango.diasCoincidentes + (resumenRango.diasCoincidentes === 1 ? ' día' : ' días')"></span>
                            · <span class="tabular-nums" x-text="totalJornadas + (totalJornadas === 1 ? ' jornada' : ' jornadas')"></span>
                        </p>
                        <p x-show="!puedeGuardar" class="text-subtext-color" x-text="avisoValidacion"></p>
                    </div>
                    <x-ui.button type="submit" class="active:scale-[0.98]" ::disabled="!puedeGuardar">
                        <span x-text="totalJornadas > 0 ? 'Repartir ' + totalJornadas + (totalJornadas === 1 ? ' jornada' : ' jornadas') : 'Repartir horario'">Repartir horario</span>
                    </x-ui.button>
                </div>
            </form>
        </section>
    </div>
@endsection

@push('modales')
    <x-ui.modal id="nuevo-horario" titulo="Nuevo horario" subtitulo="Define un turno reutilizable para esta sede" maxWidth="max-w-[520px]">
        <form method="post" action="{{ route('horarios.plantillas.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="sede_id" value="{{ $sede }}">
            <x-ui.input id="nuevo-nombre" name="nombre" label="Nombre del horario" placeholder="Ej. Turno apertura" maxlength="80" required />
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-ui.input id="nuevo-inicio" name="inicio" label="Entrada" type="time" required />
                <x-ui.input id="nuevo-fin" name="fin" label="Salida" type="time" required />
            </div>
            <fieldset class="space-y-2">
                <legend class="text-body-bold font-body-bold text-default-font">Días habituales</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($diasEtiquetas as $num => $etiqueta)
                        <label class="fc-choice-pill text-caption font-body-bold">
                            <input type="checkbox" name="dias[]" value="{{ $num }}" @checked(in_array($num, old('dias', [1, 2, 3, 4, 5, 6])))>
                            <span>{{ $etiqueta }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <p class="text-caption font-caption text-subtext-color">Si la salida es anterior a la entrada, el turno se considera nocturno y termina al día siguiente. Hora de Lima.</p>
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-horario')">Cancelar</x-ui.button>
                <x-ui.button type="submit">Crear horario</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    @foreach ($plantillas as $p)
        <x-ui.modal id="editar-horario-{{ $p->id }}" titulo="Editar horario" subtitulo="{{ $p->nombre }}" maxWidth="max-w-[520px]">
            <form method="post" action="{{ route('horarios.plantillas.update', $p->id) }}" class="space-y-4">
                @csrf
                @method('PUT')
                <x-ui.input id="editar-{{ $p->id }}-nombre" name="nombre" label="Nombre del horario" :value="$p->nombre" maxlength="80" required />
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <x-ui.input id="editar-{{ $p->id }}-inicio" name="inicio" label="Entrada" type="time" :value="$p->inicio" required />
                    <x-ui.input id="editar-{{ $p->id }}-fin" name="fin" label="Salida" type="time" :value="$p->fin" required />
                </div>
                <fieldset class="space-y-2">
                    <legend class="text-body-bold font-body-bold text-default-font">Días habituales</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($diasEtiquetas as $num => $etiqueta)
                            <label class="fc-choice-pill text-caption font-body-bold">
                                <input type="checkbox" name="dias[]" value="{{ $num }}" @checked(in_array($num, $p->dias))>
                                <span>{{ $etiqueta }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-horario-{{ $p->id }}')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Guardar cambios</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endforeach
@endpush
