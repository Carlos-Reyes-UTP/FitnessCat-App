@extends('layouts.app')
@section('titulo', 'Horarios del equipo')

@section('encabezado')
    @php
        $sedeActual = $resumenSedes->firstWhere('id', (int) $sede) ?? $sedes->firstWhere('id', (int) $sede);
        $tieneVariasSedes = $sedes->count() > 1;
    @endphp
    <header class="flex w-full flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col items-start gap-1">
            <span class="text-caption font-caption text-subtext-color">Equipo</span>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-headline-small font-headline-small text-default-font">Horarios del equipo</h1>
                @if ($tieneVariasSedes)
                    @if ($sedes->count() <= 6)
                        <nav aria-label="Sedes" class="flex flex-wrap items-center gap-1.5">
                            @foreach ($resumenSedes as $item)
                                @php $esActiva = (int) $item->id === (int) $sede; @endphp
                                <a href="{{ route('horarios.index', ['sede_id' => $item->id, 'semana' => $semanaInicio]) }}"
                                   @if ($esActiva) aria-current="page" @endif
                                   @class([
                                       'inline-flex items-center gap-1.5 rounded-pill px-3 py-1 text-caption transition',
                                       'bg-brand-primary font-body-bold text-on-brand-primary' => $esActiva,
                                       'bg-surface-lowest text-subtext-color hover:bg-surface-container hover:text-default-font dark:border dark:border-solid dark:border-surface-high' => ! $esActiva,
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
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <div class="inline-flex items-center rounded-pill border border-solid border-surface-high bg-surface-lowest p-0.5">
                <a href="{{ route('horarios.index', ['sede_id' => $sede, 'semana' => $semanaAnterior]) }}"
                   aria-label="Semana anterior"
                   class="inline-flex size-8 items-center justify-center rounded-pill text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                    <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12.5 5l-5 5 5 5"/></svg>
                </a>
                <span class="px-2.5 text-caption font-body-bold tabular-nums text-default-font">
                    Semana {{ $semanaEtiqueta }}
                </span>
                <a href="{{ route('horarios.index', ['sede_id' => $sede, 'semana' => $semanaSiguiente]) }}"
                   aria-label="Semana siguiente"
                   class="inline-flex size-8 items-center justify-center rounded-pill text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                    <svg class="size-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 5l5 5-5 5"/></svg>
                </a>
            </div>

            @if ($semanaInicio !== $semanaActualInicio)
                <x-ui.button variant="ghost" :href="route('horarios.index', ['sede_id' => $sede, 'semana' => $semanaActualInicio])">
                    Esta semana
                </x-ui.button>
            @endif

            <x-ui.button variant="outlined" @click="$dispatch('abrir-drawer-plantillas')">
                Plantillas ({{ $plantillas->count() }})
            </x-ui.button>
        </div>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-equipo')

    @php
        $hoy = now('America/Lima')->toDateString();
        $diasEtiquetas = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];
        $diasCortas = [1 => 'L', 2 => 'M', 3 => 'X', 4 => 'J', 5 => 'V', 6 => 'S', 7 => 'D'];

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

            return $nocturno ? "{$texto}, nocturno" : $texto;
        };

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

        $inicioInicial = $modoPuntualInicial
            ? (old('inicio') ?: '06:00')
            : '';
        $finInicial = $modoPuntualInicial
            ? (old('fin') ?: '14:00')
            : '';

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

    @if ($errors->any())
        <div role="alert" class="w-full rounded-2xl bg-error-bg px-4 py-3 text-caption font-body-bold text-error-text">
            {{ $errors->first() }}
        </div>
    @endif

    <form
        method="post"
        action="{{ route('asistencia.horarios') }}"
        class="w-full"
        x-data="horarioMasivo(@js($configHorario))"
        @if ($origenModal && $errors->any()) x-init="$nextTick(() => $dispatch('abrir-modal', @js($origenModal)))" @endif
    >
        @csrf
        <input type="hidden" name="sede_id" value="{{ $sede }}">
        <input type="hidden" name="seleccion_dias" value="1">
        <template x-if="!modoPuntual && plantillaId">
            <input type="hidden" name="plantilla_horario_id" :value="plantillaId">
        </template>
        <input type="hidden" name="inicio" :value="inicio">
        <input type="hidden" name="fin" :value="fin">
        <input type="hidden" name="desde" :value="desde">
        <input type="hidden" name="hasta" :value="hasta">
        <template x-for="id in seleccionados" :key="'pid-' + id">
            <input type="hidden" name="personal_ids[]" :value="id">
        </template>
        <template x-for="d in dias" :key="'dia-' + d">
            <input type="hidden" name="dias[]" :value="d">
        </template>

        <div class="grid w-full grid-cols-1 items-start gap-5 lg:grid-cols-12">
            {{-- Columna izquierda: 1. Turno y días --}}
            <aside class="w-full space-y-4 rounded-card bg-surface-lowest p-5 dark:border dark:border-solid dark:border-surface-high lg:sticky lg:top-6 lg:col-span-4">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-title-medium font-title-medium text-default-font">1. Turno y días</h2>
                    <span class="text-caption font-caption tabular-nums text-subtext-color" x-text="duracionTexto"></span>
                </div>

                {{-- Presets integrados de 1 clic (funcionan sin plantillas guardadas) --}}
                <div class="space-y-2">
                    <p class="text-caption font-body-bold text-subtext-color">Turno rápido</p>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ([
                            ['id' => 'manana', 'nombre' => 'Mañana', 'rango' => '06-14', 'inicio' => '06:00', 'fin' => '14:00'],
                            ['id' => 'tarde', 'nombre' => 'Tarde', 'rango' => '14-22', 'inicio' => '14:00', 'fin' => '22:00'],
                            ['id' => 'full', 'nombre' => 'Full', 'rango' => '08-17', 'inicio' => '08:00', 'fin' => '17:00'],
                        ] as $presetWs)
                            <button type="button"
                                    @click="aplicarPresetWorkspace(@js($presetWs))"
                                    :aria-pressed="presetWorkspaceActivo(@js($presetWs)) ? 'true' : 'false'"
                                    :class="presetWorkspaceActivo(@js($presetWs)) ? 'border-brand-primary bg-brand-primary text-on-brand-primary' : 'border-surface-high bg-surface-low text-default-font hover:bg-surface-container'"
                                    class="flex cursor-pointer flex-col items-start rounded-xl border border-solid px-3 py-2 text-left transition active:scale-[0.98]">
                                <span class="text-caption font-body-bold">{{ $presetWs['nombre'] }}</span>
                                <span class="text-[11px] tabular-nums opacity-80">{{ $presetWs['rango'] }}</span>
                            </button>
                        @endforeach
                        <button type="button"
                                @click="activarPersonalizado()"
                                :aria-pressed="personalizadoAbierto ? 'true' : 'false'"
                                :class="personalizadoAbierto ? 'border-brand-primary bg-brand-primary text-on-brand-primary' : 'border-surface-high bg-surface-low text-default-font hover:bg-surface-container'"
                                class="flex cursor-pointer flex-col items-start rounded-xl border border-solid px-3 py-2 text-left transition active:scale-[0.98]">
                            <span class="text-caption font-body-bold">Personalizado</span>
                            <span class="text-[11px] opacity-80" x-text="personalizadoAbierto && etiquetaTurnoCorto ? etiquetaTurnoCorto : 'Elegir horas'"></span>
                        </button>
                    </div>
                </div>

                {{-- Panel de horario personalizado --}}
                <div x-show="personalizadoAbierto" x-cloak class="space-y-3 rounded-2xl border border-solid border-surface-high bg-surface-low p-3.5">
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label for="ws-hora-inicio" class="mb-1 block text-caption font-caption text-subtext-color">Entrada</label>
                            <input id="ws-hora-inicio" type="time" x-model="inicio"
                                   class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3 py-2 text-body font-body text-default-font outline-none focus:border-brand-primary">
                        </div>
                        <div>
                            <label for="ws-hora-fin" class="mb-1 block text-caption font-caption text-subtext-color">Salida</label>
                            <input id="ws-hora-fin" type="time" x-model="fin"
                                   class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3 py-2 text-body font-body text-default-font outline-none focus:border-brand-primary">
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-[11px] text-subtext-color">Duración:</span>
                        @foreach ([4, 6, 8, 9] as $horasRapidas)
                            <button type="button"
                                    @click="aplicarDuracionPuntual({{ $horasRapidas }})"
                                    :class="duracionCoincide({{ $horasRapidas }}) ? 'bg-surface-highest font-body-bold text-default-font' : 'bg-surface-lowest text-subtext-color hover:bg-surface-container'"
                                    class="cursor-pointer rounded-pill px-2.5 py-1 text-[11px] tabular-nums transition">
                                {{ $horasRapidas }} h
                            </button>
                        @endforeach
                    </div>

                    <div class="space-y-2 border-t border-solid border-surface-high pt-2.5">
                        <label class="flex cursor-pointer items-center gap-2 text-caption font-caption text-default-font">
                            <input type="checkbox" name="guardar_plantilla" value="1" x-model="guardarPlantilla" @change="alCambiarGuardarPlantilla()" class="accent-brand-primary">
                            <span>Guardar como plantilla en la sede</span>
                        </label>
                        <input x-show="guardarPlantilla" x-cloak
                               type="text"
                               name="nombre_plantilla"
                               maxlength="80"
                               x-model="nombrePlantilla"
                               @input="nombrePlantillaManual = true"
                               placeholder="Nombre de la plantilla"
                               class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3 py-2 text-caption font-body text-default-font outline-none focus:border-brand-primary">
                    </div>
                </div>

                {{-- Plantillas guardadas de la sede --}}
                @if ($plantillas->isNotEmpty())
                    <div class="space-y-2 border-t border-solid border-surface-high pt-3">
                        <div class="flex items-center justify-between">
                            <p class="text-caption font-body-bold text-subtext-color">Plantillas de la sede</p>
                            <button type="button" @click="$dispatch('abrir-drawer-plantillas')" class="cursor-pointer text-[11px] font-body-bold text-brand-primary hover:underline">
                                Gestionar
                            </button>
                        </div>
                        <div class="space-y-1.5">
                            @foreach ($plantillas as $p)
                                <button type="button"
                                        @click="seleccionarPlantilla(@js($p))"
                                        :aria-pressed="(!modoPuntual && Number(plantillaId) === {{ $p->id }}) ? 'true' : 'false'"
                                        :class="!modoPuntual && Number(plantillaId) === {{ $p->id }} ? 'border-brand-primary bg-secondary-container/45 text-default-font' : 'border-surface-high bg-surface-low text-default-font hover:bg-surface-container'"
                                        class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-xl border border-solid px-3 py-2 text-left transition">
                                    <span class="min-w-0">
                                        <span class="block truncate text-caption font-body-bold">{{ $p->nombre }}</span>
                                        <span class="block text-[11px] text-subtext-color">{{ $resumirDias($p->dias) }}</span>
                                    </span>
                                    <span class="shrink-0 text-right">
                                        <span class="block text-caption font-caption tabular-nums">{{ $p->inicio }} a {{ $p->fin }}</span>
                                        <span class="block text-[11px] text-subtext-color">{{ $duracionPlantilla($p->inicio, $p->fin) }}</span>
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Días a aplicar --}}
                <div class="space-y-2 border-t border-solid border-surface-high pt-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-caption font-body-bold text-subtext-color">Días a aplicar</p>
                        <div class="flex items-center gap-1">
                            <button type="button"
                                    @click="aplicarDias([1, 2, 3, 4, 5])"
                                    :class="diasCoinciden([1, 2, 3, 4, 5]) ? 'bg-surface-highest font-body-bold text-default-font' : 'text-subtext-color hover:bg-surface-container'"
                                    class="cursor-pointer rounded-pill px-2 py-0.5 text-[11px] transition">
                                L-V
                            </button>
                            <button type="button"
                                    @click="aplicarDias([1, 2, 3, 4, 5, 6])"
                                    :class="diasCoinciden([1, 2, 3, 4, 5, 6]) ? 'bg-surface-highest font-body-bold text-default-font' : 'text-subtext-color hover:bg-surface-container'"
                                    class="cursor-pointer rounded-pill px-2 py-0.5 text-[11px] transition">
                                L-S
                            </button>
                            <button type="button"
                                    @click="aplicarDias([1, 2, 3, 4, 5, 6, 7])"
                                    :class="diasCoinciden([1, 2, 3, 4, 5, 6, 7]) ? 'bg-surface-highest font-body-bold text-default-font' : 'text-subtext-color hover:bg-surface-container'"
                                    class="cursor-pointer rounded-pill px-2 py-0.5 text-[11px] transition">
                                Todos
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-7 gap-1.5">
                        @foreach ($diasCortas as $num => $corta)
                            <button type="button"
                                    @click="toggleDia({{ $num }})"
                                    :aria-pressed="dias.includes({{ $num }}) ? 'true' : 'false'"
                                    :class="dias.includes({{ $num }}) ? 'border-brand-primary bg-brand-primary text-on-brand-primary' : 'border-surface-high bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font'"
                                    class="flex h-9 cursor-pointer items-center justify-center rounded-xl border border-solid text-caption font-body-bold transition active:scale-[0.96]">
                                {{ $corta }}
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Rango personalizado colapsable --}}
                <div class="space-y-2 border-t border-solid border-surface-high pt-3">
                    <button type="button"
                            @click="rangoPersonalizadoAbierto = !rangoPersonalizadoAbierto"
                            class="flex w-full cursor-pointer items-center justify-between text-left text-caption font-body-bold text-default-font">
                        <span x-text="rangoPersonalizadoAbierto ? '▾ Rango de fechas' : '▸ Rango personalizado'"></span>
                        <span class="font-caption tabular-nums text-subtext-color" x-text="desde + ' → ' + hasta"></span>
                    </button>

                    <div x-show="rangoPersonalizadoAbierto" x-cloak class="space-y-2.5 rounded-2xl bg-surface-low p-3">
                        <div class="flex flex-wrap gap-1">
                            @foreach ($periodosCortos as $per)
                                <button type="button"
                                        @click="aplicarPeriodo('{{ $per['id'] }}')"
                                        :class="periodoActivo('{{ $per['id'] }}') ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-lowest text-subtext-color hover:bg-surface-container'"
                                        class="cursor-pointer rounded-pill px-2.5 py-1 text-[11px] font-caption transition">
                                    {{ $per['etiqueta'] }}
                                </button>
                            @endforeach
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label for="ws-desde" class="mb-1 block text-[11px] text-subtext-color">Desde</label>
                                <input id="ws-desde" type="date" x-model="desde"
                                       class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-2.5 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">
                            </div>
                            <div>
                                <label for="ws-hasta" class="mb-1 block text-[11px] text-subtext-color">Hasta</label>
                                <input id="ws-hasta" type="date" x-model="hasta"
                                       class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-2.5 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">
                            </div>
                        </div>
                    </div>

                    <label class="flex cursor-pointer items-center justify-between gap-2 rounded-xl bg-surface-low px-3 py-2 text-caption font-caption text-default-font">
                        <span>Omitir conflictos existentes</span>
                        <input type="hidden" name="omitir_conflictos" value="0">
                        <input type="checkbox" name="omitir_conflictos" value="1" x-model="omitirConflictos" class="h-4 w-4 accent-brand-primary cursor-pointer">
                    </label>
                </div>
            </aside>

            {{-- Columna derecha: 2. Equipo y grilla semanal --}}
            <section class="w-full min-w-0 space-y-4 lg:col-span-8">
                <div class="w-full rounded-card bg-surface-lowest p-5 dark:border dark:border-solid dark:border-surface-high space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-title-medium font-title-medium text-default-font">Equipo de {{ $sedeActual?->nombre }}</h2>
                            <p class="text-caption font-caption text-subtext-color">
                                Cobertura semanal ({{ $semanaEtiqueta }}) · Marca colaboradores para ver la vista previa.
                            </p>
                        </div>
                        <span class="rounded-pill bg-surface-low px-3 py-1 text-caption font-caption tabular-nums text-subtext-color">
                            <strong class="text-default-font" x-text="seleccionados.length"></strong> seleccionados
                        </span>
                    </div>

                    {{-- Filtros del equipo --}}
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="search"
                               x-model="q"
                               placeholder="Buscar colaborador..."
                               aria-label="Buscar colaborador"
                               class="min-w-44 flex-1 rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">

                        <div class="flex flex-wrap items-center gap-1.5">
                            <button type="button"
                                    @click="filtro = 'todos'"
                                    :class="filtro === 'todos' ? 'bg-brand-primary text-on-brand-primary font-body-bold' : 'bg-surface-low text-subtext-color hover:bg-surface-container'"
                                    class="cursor-pointer rounded-pill px-3 py-1.5 text-caption transition">
                                Todos ({{ $equipo->count() }})
                            </button>
                            <button type="button"
                                    @click="filtro = 'sin_horario'"
                                    :class="filtro === 'sin_horario' ? 'bg-brand-primary text-on-brand-primary font-body-bold' : 'bg-surface-low text-subtext-color hover:bg-surface-container'"
                                    class="cursor-pointer rounded-pill px-3 py-1.5 text-caption transition">
                                Sin horario (<span x-text="sinHorarioCount"></span>)
                            </button>
                            <button type="button"
                                    @click="filtro = 'seleccionados'"
                                    :class="filtro === 'seleccionados' ? 'bg-brand-primary text-on-brand-primary font-body-bold' : 'bg-surface-low text-subtext-color hover:bg-surface-container'"
                                    class="cursor-pointer rounded-pill px-3 py-1.5 text-caption transition">
                                Selec. (<span x-text="seleccionados.length"></span>)
                            </button>
                        </div>

                        @if ($rolesEquipo->count() > 1)
                            <select x-model="filtroRol" aria-label="Filtrar por rol"
                                    class="rounded-pill border border-solid border-surface-high bg-surface-low px-3 py-1.5 text-caption font-caption text-default-font outline-none">
                                <option value="">Todos los roles</option>
                                @foreach ($rolesEquipo as $rolNombre)
                                    <option value="{{ $rolNombre }}">{{ $rolNombre }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>

                    @if ($equipo->isEmpty())
                        <x-ui.empty-state icono="group" titulo="Sin colaboradores en esta sede" descripcion="Asigna personal a esta sede para programar sus horarios." />
                    @else
                        {{-- Encabezado de la grilla semanal (Desktop) --}}
                        <div class="hidden items-center gap-2 border-b border-solid border-surface-high pb-2.5 text-caption font-body-bold text-subtext-color md:grid md:grid-cols-[minmax(0,1.7fr)_repeat(7,minmax(0,1fr))]">
                            <label class="flex cursor-pointer items-center gap-2.5">
                                <input type="checkbox"
                                       :checked="todosVisiblesSeleccionados"
                                       :indeterminate.prop="algunosVisiblesSeleccionados"
                                       @change="toggleVisibles()"
                                       aria-label="Seleccionar todos los visibles"
                                       class="h-4 w-4 accent-brand-primary cursor-pointer">
                                <span>Colaborador</span>
                            </label>
                            @foreach ($semanaDias as $dia)
                                <div class="text-center leading-tight">
                                    <span @class(['block text-[11px] uppercase', 'text-brand-primary' => $dia['es_hoy']])>{{ $dia['corta'] }}</span>
                                    <span @class(['block text-[11px] tabular-nums font-caption', 'text-brand-primary font-body-bold' => $dia['es_hoy'], 'opacity-70' => ! $dia['es_hoy']])>{{ $dia['dia'] }}</span>
                                </div>
                            @endforeach
                        </div>

                        {{-- Acción rápida seleccionar todos en móvil --}}
                        <div class="flex items-center justify-between border-b border-solid border-surface-high pb-2 md:hidden">
                            <label class="flex cursor-pointer items-center gap-2 text-caption font-body-bold text-default-font">
                                <input type="checkbox"
                                       :checked="todosVisiblesSeleccionados"
                                       :indeterminate.prop="algunosVisiblesSeleccionados"
                                       @change="toggleVisibles()"
                                       class="h-4 w-4 accent-brand-primary cursor-pointer">
                                <span>Seleccionar visibles</span>
                            </label>
                            <span class="text-[11px] text-subtext-color" x-text="visibles.length + ' visibles'"></span>
                        </div>

                        {{-- Filas del equipo + Grilla 7 días --}}
                        <div class="divide-y divide-surface-high">
                            <template x-for="persona in visiblesPaginados" :key="persona.id">
                                <div @click="togglePersona(persona.id)"
                                     :class="estaSeleccionado(persona.id) ? 'bg-secondary-container/25' : 'hover:bg-surface-low/60'"
                                     class="cursor-pointer py-3 transition first:pt-2">
                                    {{-- Vista Desktop: 1 fila con 7 columnas --}}
                                    <div class="hidden items-center gap-2 md:grid md:grid-cols-[minmax(0,1.7fr)_repeat(7,minmax(0,1fr))]">
                                        <div class="flex min-w-0 items-center gap-2.5 pr-2">
                                            <input type="checkbox"
                                                   :checked="estaSeleccionado(persona.id)"
                                                   @click.stop
                                                   @change="togglePersona(persona.id)"
                                                   :aria-label="'Seleccionar a ' + persona.nombre"
                                                   class="h-4 w-4 shrink-0 accent-brand-primary cursor-pointer">
                                            <span class="grid size-8 shrink-0 place-items-center rounded-pill bg-surface-container text-[11px] font-body-bold text-default-font"
                                                  x-text="iniciales(persona.nombre)"></span>
                                            <div class="min-w-0">
                                                <p class="truncate text-body-bold font-body-bold text-default-font" x-text="persona.nombre"></p>
                                                <p class="truncate text-[11px] text-subtext-color">
                                                    <span x-text="persona.rol"></span>
                                                    <span x-show="persona.area" x-text="' · ' + persona.area"></span>
                                                    <span x-show="persona.jornadas_otras_sedes > 0" class="text-alert-text" x-text="' · +' + persona.jornadas_otras_sedes + ' otra sede'"></span>
                                                </p>
                                            </div>
                                        </div>

                                        @foreach ($semanaDias as $dia)
                                            @php
                                                $diaJson = ['fecha' => $dia['fecha'], 'iso' => $dia['iso']];
                                            @endphp
                                            <div class="flex justify-center">
                                                <template x-if="jornadaEnDia(persona, '{{ $dia['fecha'] }}')">
                                                    <span :title="jornadaEnDia(persona, '{{ $dia['fecha'] }}').inicio + ' a ' + jornadaEnDia(persona, '{{ $dia['fecha'] }}').fin"
                                                          :class="[
                                                              jornadaEnDia(persona, '{{ $dia['fecha'] }}').otra_sede
                                                                  ? 'bg-surface-container text-subtext-color'
                                                                  : 'bg-surface-high text-default-font',
                                                              esDiaPreview(persona, @js($diaJson)) && !omitirConflictos
                                                                  ? 'ring-2 ring-error-text'
                                                                  : ''
                                                          ]"
                                                          class="inline-flex rounded-lg px-1.5 py-1 text-[11px] font-caption tabular-nums leading-none"
                                                          x-text="jornadaEnDia(persona, '{{ $dia['fecha'] }}').corto"></span>
                                                </template>

                                                <template x-if="!jornadaEnDia(persona, '{{ $dia['fecha'] }}') && esDiaPreview(persona, @js($diaJson))">
                                                    <span class="inline-flex rounded-lg border border-dashed border-brand-primary bg-brand-primary/10 px-1.5 py-1 text-[11px] font-body-bold tabular-nums leading-none text-brand-primary"
                                                          x-text="'+' + etiquetaTurnoCorto"></span>
                                                </template>

                                                <template x-if="!jornadaEnDia(persona, '{{ $dia['fecha'] }}') && !esDiaPreview(persona, @js($diaJson))">
                                                    <span class="text-caption text-subtext-color/40">·</span>
                                                </template>
                                            </div>
                                        @endforeach
                                    </div>

                                    {{-- Vista Móvil (< 768px): cabecera + mini-grilla 7 días sin desbordamiento --}}
                                    <div class="space-y-2.5 px-1 md:hidden">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex min-w-0 items-center gap-2.5">
                                                <input type="checkbox"
                                                       :checked="estaSeleccionado(persona.id)"
                                                       @click.stop
                                                       @change="togglePersona(persona.id)"
                                                       class="h-4 w-4 shrink-0 accent-brand-primary cursor-pointer">
                                                <span class="grid size-8 shrink-0 place-items-center rounded-pill bg-surface-container text-[11px] font-body-bold text-default-font"
                                                      x-text="iniciales(persona.nombre)"></span>
                                                <div class="min-w-0">
                                                    <p class="truncate text-body-bold font-body-bold text-default-font" x-text="persona.nombre"></p>
                                                    <p class="truncate text-[11px] text-subtext-color" x-text="persona.rol"></p>
                                                </div>
                                            </div>
                                            <span class="shrink-0 text-[11px] tabular-nums text-subtext-color" x-text="persona.jornadas_mes + ' jor.'"></span>
                                        </div>

                                        <div class="grid grid-cols-7 gap-1">
                                            @foreach ($semanaDias as $dia)
                                                @php $diaJson = ['fecha' => $dia['fecha'], 'iso' => $dia['iso']]; @endphp
                                                <div class="flex flex-col items-center gap-0.5 rounded-lg bg-surface-low py-1">
                                                    <span @class(['text-[10px] font-caption', 'text-brand-primary font-body-bold' => $dia['es_hoy'], 'text-subtext-color' => ! $dia['es_hoy']])>
                                                        {{ $dia['corta'] }}
                                                    </span>
                                                    <template x-if="jornadaEnDia(persona, '{{ $dia['fecha'] }}')">
                                                        <span class="text-[10px] font-body-bold tabular-nums text-default-font"
                                                              x-text="jornadaEnDia(persona, '{{ $dia['fecha'] }}').corto"></span>
                                                    </template>
                                                    <template x-if="!jornadaEnDia(persona, '{{ $dia['fecha'] }}') && esDiaPreview(persona, @js($diaJson))">
                                                        <span class="rounded border border-dashed border-brand-primary px-1 text-[10px] font-body-bold tabular-nums text-brand-primary"
                                                              x-text="'+' + etiquetaTurnoCorto.slice(0, 2)"></span>
                                                    </template>
                                                    <template x-if="!jornadaEnDia(persona, '{{ $dia['fecha'] }}') && !esDiaPreview(persona, @js($diaJson))">
                                                        <span class="text-[10px] text-subtext-color/50">·</span>
                                                    </template>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div x-show="hayMasVisibles" x-cloak class="flex items-center justify-center gap-2 pt-2">
                            <x-ui.button type="button" variant="ghost" @click="mostrarMas()">
                                Mostrar más (<span x-text="restantesVisibles"></span>)
                            </x-ui.button>
                        </div>
                    @endif
                </div>

                {{-- Barra sticky de resumen y Aplicar horario --}}
                <div class="sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-solid border-surface-high bg-surface-lowest/95 px-4 py-3 shadow-lg backdrop-blur">
                    <div class="min-w-0 space-y-0.5">
                        <p class="text-caption font-body-bold text-default-font">
                            <span x-text="nombreTurnoResumen"></span>
                            <span class="font-caption tabular-nums text-subtext-color" x-text="'(' + (inicio || '--:--') + '–' + (fin || '--:--') + ')'"></span>
                            ·
                            <span class="tabular-nums" x-text="seleccionados.length + ' pers × ' + resumenRango.diasCoincidentes + 'd = ' + totalJornadas + ' jornadas'"></span>
                        </p>
                        <p x-show="avisoValidacion" x-cloak class="text-[11px] font-caption text-alert-text" x-text="avisoValidacion"></p>
                    </div>

                    <x-ui.button type="submit" data-loading-text="Aplicando..." ::disabled="!puedeGuardar">
                        Aplicar horario
                    </x-ui.button>
                </div>
            </section>
        </div>
    </form>

    {{-- Drawer de Plantillas --}}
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
                 setTimeout(finalizar, 320);
             }
         }"
         @abrir-drawer-plantillas.window="abrir()"
         @keydown.escape.window="if (drawerAbierto) cerrar()">
        <dialog x-ref="drawerPlantillas"
                aria-labelledby="drawer-plantillas-titulo"
                @click="if ($event.target === $refs.drawerPlantillas) cerrar()"
                @cancel.prevent="cerrar()"
                @close="drawerAbierto = false"
                class="fc-drawer w-full max-w-md flex-col overflow-hidden border-l border-solid border-surface-high bg-surface-lowest p-0 text-default-font shadow-[-16px_0_48px_-24px_rgba(0,0,0,0.35)]">
            <div class="flex shrink-0 items-center justify-between gap-3 border-b border-solid border-surface-high px-6 py-4">
                <div>
                    <h2 id="drawer-plantillas-titulo" class="text-title-large font-title-large text-default-font">
                        Plantillas ({{ $plantillas->count() }})
                    </h2>
                    <p class="mt-0.5 text-caption font-caption text-subtext-color">Turnos reutilizables de {{ $sedeActual?->nombre }}.</p>
                </div>
                <button type="button" @click="cerrar()" autofocus aria-label="Cerrar"
                        class="flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-lg text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                    <x-ui.icon name="close" class="text-[20px]" />
                </button>
            </div>

            <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-6 py-5">
                <x-ui.button type="button" @click="cerrar(); $dispatch('abrir-modal', 'nuevo-horario')">
                    + Nueva plantilla
                </x-ui.button>

                @if ($plantillas->isEmpty())
                    <x-ui.empty-state icono="schedule" titulo="Sin plantillas guardadas" descripcion="Puedes usar los turnos rápidos de la izquierda o crear una plantilla reutilizable." />
                @else
                    <ul class="divide-y divide-surface-high rounded-2xl border border-solid border-surface-high bg-surface-lowest">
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
                            :class="presetActivo(preset) ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-low text-subtext-color hover:bg-surface-container'"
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
                        <label :class="dias.includes({{ $num }}) ? 'border-brand-primary bg-brand-primary text-on-brand-primary' : 'border-surface-high bg-surface-low text-subtext-color'"
                               class="flex h-9 cursor-pointer items-center justify-center rounded-xl border border-solid text-caption font-body-bold transition select-none">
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
                            <label :class="dias.includes({{ $num }}) ? 'border-brand-primary bg-brand-primary text-on-brand-primary' : 'border-surface-high bg-surface-low text-subtext-color'"
                                   class="flex h-9 cursor-pointer items-center justify-center rounded-xl border border-solid text-caption font-body-bold transition select-none">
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
