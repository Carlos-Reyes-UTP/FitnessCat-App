@extends('layouts.app')
@section('titulo', 'Asistencia del personal')

@php
    $ahoraLima = now('America/Lima');
    $hoyLegible = ucfirst($ahoraLima->locale('es')->translatedFormat('l d \d\e F'));
    $horaInicialLima = $ahoraLima->format('H:i');
    $horas = fn ($min) => intdiv($min, 60).' h '.($min % 60).' min';
    $totalMinutos = $resumen->sum('minutos');
    $totalTardanzas = $resumen->sum('tardanzas');
    $totalAusencias = $resumen->sum('ausencias');
    $totalPendientes = (int) ($sinSalidaCount ?? $resumen->sum('pendientes'));
    $sedeNombre = $sedes->firstWhere('id', $sede)?->nombre;
    $hayDatos = $resumen->isNotEmpty() || $jornadas->isNotEmpty();
    $maxMinutos = max(1, (int) ($resumen->max('minutos') ?? 1));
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
@endphp

@section('encabezado')
    <header class="flex w-full flex-wrap items-center justify-between gap-3">
        <h1 class="text-headline-small font-headline-small text-default-font">Asistencia</h1>

        <search class="w-full sm:w-auto">
            <form method="get" class="flex flex-wrap items-center gap-2">
                @if ($sedes->count() > 1)
                    <select id="filtro-sede" name="sede_id" aria-label="Sede" onchange="this.form.submit()"
                            class="fc-control-sm rounded-pill bg-surface-lowest px-3.5 py-1.5 text-caption font-caption text-default-font outline-none">
                        @foreach ($sedes as $opcion)
                            <option value="{{ $opcion->id }}" @selected($opcion->id == $sede)>{{ $opcion->nombre }}</option>
                        @endforeach
                    </select>
                @elseif ($sedeNombre)
                    <input type="hidden" name="sede_id" value="{{ $sede }}">
                    <span class="rounded-pill bg-surface-lowest px-3.5 py-1.5 text-caption font-caption text-subtext-color">{{ $sedeNombre }}</span>
                @endif
                <input id="filtro-mes" name="mes" type="month" value="{{ $mes }}" aria-label="Mes" required
                       onchange="this.form.submit()"
                       class="fc-control-sm rounded-pill bg-surface-lowest px-3.5 py-1.5 text-caption font-caption text-default-font outline-none">
                <button type="submit" class="sr-only">Consultar</button>
            </form>
        </search>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-equipo')

    @if ($errors->any())
        <p role="alert" class="w-full rounded-2xl bg-error-bg px-4 py-2.5 text-caption font-body-bold text-error-text">{{ $errors->first() }}</p>
    @endif

    <div class="grid w-full grid-cols-1 items-start gap-6 lg:grid-cols-12">
        {{-- Panel derecho: Mi turno de hoy (reloj en vivo + marcación) --}}
        <aside class="card-enter w-full space-y-5 rounded-card bg-surface-lowest p-6 lg:sticky lg:top-6 lg:order-2 lg:col-span-4">
            <div class="flex items-start justify-between gap-3">
                <div x-data="{
                         hora: @js($horaInicialLima),
                         timer: null,
                         init() {
                             const actualizar = () => {
                                 try {
                                     this.hora = new Intl.DateTimeFormat('es-PE', {
                                         timeZone: 'America/Lima',
                                         hour: '2-digit',
                                         minute: '2-digit',
                                         hour12: false,
                                     }).format(new Date());
                                 } catch (e) {}
                             };
                             this.timer = setInterval(actualizar, 30000);
                         },
                         destroy() {
                             if (this.timer) clearInterval(this.timer);
                         }
                     }">
                    <span class="text-caption font-caption text-subtext-color">Mi turno de hoy</span>
                    <p class="mt-0.5 text-kpi-value font-kpi-value tabular-nums text-default-font" x-text="hora">{{ $horaInicialLima }}</p>
                    <p class="text-caption font-caption text-subtext-color">{{ $hoyLegible }} · Lima</p>
                </div>

                @if ($terminal)
                    @if ($miAsistenciaAbierta)
                        <x-ui.badge tono="verde" class="tabular-nums">En turno {{ substr($miAsistenciaAbierta->entrada, 11, 5) }}</x-ui.badge>
                    @else
                        <x-ui.badge tono="gris">Sin entrada</x-ui.badge>
                    @endif
                @endif
            </div>

            <div class="flex items-center gap-3 rounded-2xl bg-surface-low px-3.5 py-3">
                <span class="grid size-9 shrink-0 place-items-center rounded-pill bg-surface-container text-caption font-body-bold text-default-font">
                    {{ $inicialesNombre(auth()->user()->nombre) }}
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-body-bold font-body-bold text-default-font">{{ auth()->user()->nombre }}</p>
                    <p class="truncate text-caption font-caption text-subtext-color">{{ $sedeNombre ?? 'Sede actual' }}</p>
                </div>
            </div>

            @if ($terminal)
                @if ($miAsistenciaAbierta)
                    <form method="post" action="{{ route('asistencia.marcar') }}" class="w-full">
                        @csrf
                        <input type="hidden" name="sede_id" value="{{ $sede }}">
                        <input type="hidden" name="tipo" value="salida">
                        <x-ui.button type="submit" data-submit-lock class="min-h-11 w-full justify-center active:scale-[0.98]">
                            <x-ui.icon name="logout" class="text-[18px]" />
                            <span>Marcar salida</span>
                        </x-ui.button>
                    </form>
                @else
                    <form method="post" action="{{ route('asistencia.marcar') }}" class="w-full">
                        @csrf
                        <input type="hidden" name="sede_id" value="{{ $sede }}">
                        <input type="hidden" name="tipo" value="entrada">
                        <x-ui.button type="submit" data-submit-lock class="min-h-11 w-full justify-center active:scale-[0.98]">
                            <x-ui.icon name="login" class="text-[18px]" />
                            <span>Marcar entrada</span>
                        </x-ui.button>
                    </form>
                @endif
            @else
                <div class="space-y-3 rounded-2xl bg-alert-bg px-4 py-3.5 text-alert-text" role="status">
                    <div class="flex items-start gap-2.5">
                        <x-ui.icon name="devices" class="mt-0.5 shrink-0 text-[18px]" />
                        <p class="text-caption font-caption">
                            {{ $gestiona ? 'Autoriza este navegador para habilitar las marcaciones de esta sede.' : 'Inicia sesión en la terminal autorizada de esta sede para marcar.' }}
                        </p>
                    </div>
                    @if ($gestiona)
                        <form method="post" action="{{ route('asistencia.terminal') }}">
                            @csrf
                            <input type="hidden" name="sede_id" value="{{ $sede }}">
                            <x-ui.button type="submit" data-submit-lock class="w-full justify-center active:scale-[0.98]">Autorizar esta terminal</x-ui.button>
                        </form>
                    @endif
                </div>
            @endif

            <div class="flex items-center justify-between gap-2 pt-1 text-caption">
                @if ($terminal)
                    <span class="inline-flex items-center gap-1.5 text-success-text">
                        <x-ui.icon name="check" class="text-[16px]" />
                        <span>Terminal autorizada</span>
                    </span>
                    @if ($gestiona)
                        <button type="button"
                                @click="$dispatch('abrir-modal', 'gestionar-terminal')"
                                class="cursor-pointer rounded-pill px-2.5 py-1 text-caption font-body-bold text-subtext-color transition hover:bg-surface-container hover:text-default-font">
                            Gestionar
                        </button>
                    @endif
                @else
                    <span class="inline-flex items-center gap-1.5 text-alert-text">
                        <x-ui.icon name="warning" class="text-[16px]" />
                        <span>Terminal sin autorizar</span>
                    </span>
                @endif
            </div>
        </aside>

        {{-- Panel principal izquierdo: Control mensual del equipo --}}
        <section class="card-enter w-full overflow-hidden rounded-card bg-surface-lowest lg:order-1 lg:col-span-8"
                 x-data="{ vistaAsist: 'diario' }">
            {{-- Resumen compacto en línea (sin 4 cajas vacías) --}}
            <div class="flex flex-wrap items-center justify-between gap-4 px-6 py-5">
                <div>
                    <h2 class="text-title-medium font-title-medium text-default-font">Control del mes · {{ $mes }}</h2>
                    <p class="text-caption font-caption text-subtext-color">
                        {{ $resumen->count() }} {{ $resumen->count() === 1 ? 'trabajador' : 'trabajadores' }} · {{ $horas($totalMinutos) }} acumuladas
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-4 tabular-nums">
                    <div class="text-right">
                        <span class="block text-[11px] text-subtext-color">Tardanzas</span>
                        <span @class(['text-body-bold font-body-bold', 'text-alert-text' => $totalTardanzas > 0, 'text-default-font' => $totalTardanzas === 0])>{{ $totalTardanzas }}</span>
                    </div>
                    <div class="text-right">
                        <span class="block text-[11px] text-subtext-color">Ausencias</span>
                        <span @class(['text-body-bold font-body-bold', 'text-error-text' => $totalAusencias > 0, 'text-default-font' => $totalAusencias === 0])>{{ $totalAusencias }}</span>
                    </div>
                    <div class="text-right">
                        <span class="block text-[11px] text-subtext-color">Sin salida</span>
                        <span @class(['text-body-bold font-body-bold', 'text-error-text' => $totalPendientes > 0, 'text-success-text' => $totalPendientes === 0])>{{ $totalPendientes }}</span>
                    </div>
                </div>
            </div>

            @if (! $hayDatos)
                {{-- Guía de 3 pasos cuando no hay jornadas en el mes --}}
                <div class="space-y-4 px-6 pb-8 pt-2">
                    <div class="space-y-1">
                        <h3 class="text-body-bold font-body-bold text-default-font">Aún no hay jornadas en {{ $mes }}</h3>
                        <p class="text-caption font-caption text-subtext-color">
                            Sigue estos pasos para empezar a registrar asistencia y horas del equipo.
                        </p>
                    </div>

                    <ol class="space-y-2.5">
                        <li class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface-container/45 px-4 py-3">
                            <div class="flex items-center gap-3">
                                <span @class([
                                    'grid size-8 shrink-0 place-items-center rounded-pill text-caption font-body-bold',
                                    'bg-success-bg text-success-text' => $terminal,
                                    'bg-alert-bg text-alert-text' => ! $terminal,
                                ])>
                                    <x-ui.icon :name="$terminal ? 'check' : 'devices'" class="text-[16px]" />
                                </span>
                                <div>
                                    <p class="text-body-bold font-body-bold text-default-font">1. Terminal de marcación</p>
                                    <p class="text-caption text-subtext-color">
                                        {{ $terminal ? "Autorizada en {$sedeNombre}." : "Pendiente de autorizar en el panel derecho." }}
                                    </p>
                                </div>
                            </div>
                        </li>

                        <li class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface-container/45 px-4 py-3">
                            <div class="flex items-center gap-3">
                                <span class="grid size-8 shrink-0 place-items-center rounded-pill bg-surface-highest text-caption font-body-bold text-default-font">
                                    <x-ui.icon name="schedule" class="text-[16px]" />
                                </span>
                                <div>
                                    <p class="text-body-bold font-body-bold text-default-font">2. Horarios del equipo</p>
                                    <p class="text-caption text-subtext-color">Asigna turnos semanales para habilitar las marcaciones del mes.</p>
                                </div>
                            </div>
                            @if ($gestiona)
                                <x-ui.button :href="route('horarios.index', ['sede_id' => $sede, 'mes' => $mes])" variant="tonal" class="whitespace-nowrap">
                                    Ir a Horarios
                                </x-ui.button>
                            @endif
                        </li>

                        <li class="flex items-center gap-3 rounded-2xl bg-surface-container/45 px-4 py-3">
                            <span class="grid size-8 shrink-0 place-items-center rounded-pill bg-surface-container text-caption font-body-bold text-subtext-color">
                                <x-ui.icon name="chart" class="text-[16px]" />
                            </span>
                            <div>
                                <p class="text-body-bold font-body-bold text-default-font">3. Control diario automático</p>
                                <p class="text-caption text-subtext-color">Las entradas, salidas, tardanzas y horas trabajadas aparecerán aquí automáticamente.</p>
                            </div>
                        </li>
                    </ol>
                </div>
            @else
                {{-- Conmutador de vista dentro del control mensual --}}
                <div class="flex flex-wrap items-center justify-between gap-3 px-6 pb-3">
                    <div class="inline-flex items-center gap-1 rounded-pill bg-surface-low p-1" role="tablist" aria-label="Vista de asistencia">
                        <button type="button"
                                role="tab"
                                :aria-selected="vistaAsist === 'diario' ? 'true' : 'false'"
                                @click="vistaAsist = 'diario'"
                                :class="vistaAsist === 'diario' ? 'bg-surface-lowest font-body-bold text-default-font shadow-[0_1px_2px_rgb(0_0_0/0.06)] dark:bg-surface-highest' : 'text-subtext-color hover:text-default-font'"
                                class="cursor-pointer rounded-pill px-3.5 py-1.5 text-caption transition">
                            Registro diario ({{ $jornadas->count() }})
                        </button>
                        <button type="button"
                                role="tab"
                                :aria-selected="vistaAsist === 'trabajador' ? 'true' : 'false'"
                                @click="vistaAsist = 'trabajador'"
                                :class="vistaAsist === 'trabajador' ? 'bg-surface-lowest font-body-bold text-default-font shadow-[0_1px_2px_rgb(0_0_0/0.06)] dark:bg-surface-highest' : 'text-subtext-color hover:text-default-font'"
                                class="cursor-pointer rounded-pill px-3.5 py-1.5 text-caption transition">
                            Por trabajador ({{ $resumen->count() }})
                        </button>
                    </div>

                    @if ($gestiona)
                        <a href="{{ route('horarios.index', ['sede_id' => $sede, 'mes' => $mes]) }}"
                           class="inline-flex items-center gap-1.5 text-caption font-body-bold text-subtext-color transition hover:text-default-font">
                            <x-ui.icon name="schedule" class="text-[16px]" />
                            <span>Gestionar horarios</span>
                        </a>
                    @endif
                </div>

                @if ($totalPendientes > 0)
                    <div role="alert" class="mx-6 mb-3 flex items-center gap-2.5 rounded-2xl bg-error-bg px-4 py-3 text-caption font-body-bold text-error-text">
                        <x-ui.icon name="warning" class="shrink-0 text-[18px]" />
                        <span>Jornadas sin salida pendiente de revisión · {{ $totalPendientes }}</span>
                    </div>
                @endif

                {{-- Vista 1: Registro diario --}}
                <div x-show="vistaAsist === 'diario'" x-data="filtroJornadas">
                    <div class="flex flex-wrap items-center gap-2 px-6 pb-3">
                        <div class="relative min-w-48 flex-1">
                            <x-ui.icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-[16px] text-subtext-color" />
                            <input
                                type="search"
                                x-model="q"
                                aria-label="Filtrar jornadas por trabajador"
                                placeholder="Filtrar jornadas por trabajador..."
                                class="w-full rounded-pill bg-surface-low py-1.5 pl-9 pr-4 text-caption font-caption text-default-font outline-none transition placeholder:text-subtext-color"
                            >
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filtrar jornadas por estado">
                            @foreach (['todas' => 'Todas', 'sin_salida' => 'Sin salida ('.$totalPendientes.')', 'pendientes' => 'Por revisar', 'programadas' => 'Programadas', 'completadas' => 'Completadas'] as $clave => $etiqueta)
                                <button
                                    type="button"
                                    @click="estado = '{{ $clave }}'"
                                    :class="estado === '{{ $clave }}' ? 'bg-surface-highest font-body-bold text-default-font' : 'bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font'"
                                    class="cursor-pointer rounded-pill px-3 py-1.5 text-caption transition active:scale-[0.98]"
                                >
                                    {{ $etiqueta }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    <ul class="pb-2">
                        @foreach ($jornadas as $j)
                            @php
                                $tonoEstado = match ($j->estado) {
                                    'puntual', 'completada', 'asistió' => 'verde',
                                    'tardanza', 'justificada' => 'azul',
                                    'en curso', 'trabajando' => 'ambar',
                                    'ausente', 'sin salida' => 'rojo',
                                    default => 'gris',
                                };
                            @endphp
                            <li x-show="coincide(@js($j->nombre), @js($j->estado))"
                                @class([
                                    'space-y-2.5 px-6 py-3.5 transition hover:bg-surface-container/35',
                                    'fc-list-deferred' => $loop->index >= 12,
                                ])>
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div class="flex min-w-0 items-center gap-3">
                                        <span class="grid size-9 shrink-0 place-items-center rounded-pill bg-surface-container text-caption font-body-bold text-default-font">
                                            {{ $inicialesNombre($j->nombre) }}
                                        </span>
                                        <div class="min-w-0">
                                            <p class="truncate text-body-bold font-body-bold text-default-font">{{ $j->nombre }}</p>
                                            <p class="text-caption font-caption tabular-nums text-subtext-color">{{ substr($j->inicio, 0, 16) }} a {{ substr($j->fin, 0, 16) }}</p>
                                        </div>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($j->tardanza_minutos > 0)
                                            <x-ui.badge tono="ambar">Tardanza {{ $j->tardanza_minutos }} min</x-ui.badge>
                                        @endif
                                        @if ($j->anticipada_minutos > 0)
                                            <x-ui.badge tono="ambar">Salida anticipada {{ $j->anticipada_minutos }} min</x-ui.badge>
                                        @endif
                                        <x-ui.badge :tono="$tonoEstado">{{ $j->estado === 'tardanza' ? 'Completada con tardanza' : ucfirst($j->estado) }}</x-ui.badge>
                                    </div>
                                </div>

                                @if ($j->entrada)
                                    <div class="flex flex-wrap items-center gap-x-5 gap-y-1 pl-12 text-caption tabular-nums text-default-font">
                                        <span><span class="text-subtext-color">Entrada:</span> {{ $j->entrada }}</span>
                                        <span><span class="text-subtext-color">Salida:</span> {{ $j->salida ?? 'Sin marcar' }}</span>
                                        <span><span class="text-subtext-color">Trabajado:</span> {{ $horas($j->trabajados_minutos) }}</span>
                                    </div>
                                @endif

                                @if ($j->justificacion || $j->revision)
                                    <p class="ml-12 rounded-xl bg-surface-container/55 px-3.5 py-2 text-caption text-subtext-color">{{ $j->justificacion ?? $j->revision }}</p>
                                @endif

                                @if ($gestiona && ! $j->entrada && $j->inicio > now('America/Lima')->toDateTimeString())
                                    <details class="fc-disclosure pl-12 pt-1">
                                        <summary class="text-caption font-body-bold text-error-text">Cancelar horario</summary>
                                        <form method="post" action="{{ route('asistencia.cancelar', $j->id) }}" class="mt-3">
                                            @csrf
                                            @method('DELETE')
                                            <x-ui.button type="submit" variant="danger" class="active:scale-[0.98]">Confirmar cancelación de esta jornada</x-ui.button>
                                        </form>
                                    </details>
                                @endif

                                @if ($gestiona && in_array($j->estado, ['ausente', 'sin salida']))
                                    <form method="post" action="{{ route('asistencia.justificar', $j->id) }}" class="grid grid-cols-1 gap-3 pl-12 pt-2 sm:grid-cols-12 sm:items-end">
                                        @csrf
                                        @if ($j->entrada)
                                            <div class="sm:col-span-4">
                                                <label for="salida-{{ $j->id }}" class="mb-1 block text-caption font-body-bold text-default-font">Salida real</label>
                                                <input id="salida-{{ $j->id }}" class="w-full rounded-control px-3.5 py-2 text-caption text-default-font outline-none transition" type="datetime-local" name="salida" required>
                                            </div>
                                        @endif
                                        <div class="{{ $j->entrada ? 'sm:col-span-5' : 'sm:col-span-9' }}">
                                            <label for="motivo-{{ $j->id }}" class="mb-1 block text-caption font-body-bold text-default-font">Motivo</label>
                                            <input id="motivo-{{ $j->id }}" class="w-full rounded-control px-3.5 py-2 text-caption text-default-font outline-none transition" name="motivo" required maxlength="500" placeholder="Describe el motivo de la revisión">
                                        </div>
                                        <div class="sm:col-span-3 sm:justify-self-end">
                                            <x-ui.button type="submit" variant="outlined" class="w-full whitespace-nowrap active:scale-[0.98] sm:w-auto">{{ $j->entrada ? 'Corregir salida' : 'Justificar ausencia' }}</x-ui.button>
                                        </div>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>

                {{-- Vista 2: Consolidado por trabajador --}}
                <div x-show="vistaAsist === 'trabajador'" x-cloak>
                    <div class="fc-table-responsive px-2 pb-2 sm:px-0 sm:pb-0" tabindex="0" role="region" aria-label="Resumen mensual por trabajador">
                        <table class="w-full text-left text-body font-body">
                            <thead class="bg-surface-container/45 text-label-medium uppercase text-subtext-color dark:bg-surface-low">
                                <tr>
                                    <th scope="col" class="px-6 py-3">Trabajador</th>
                                    <th scope="col" class="px-6 py-3 text-right">Horas</th>
                                    <th scope="col" class="px-6 py-3 text-right">Tardanzas</th>
                                    <th scope="col" class="px-6 py-3 text-right">Ausencias</th>
                                    <th scope="col" class="px-6 py-3 text-right">Justificadas</th>
                                    <th scope="col" class="px-6 py-3 text-right">Sin salida</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($resumen as $r)
                                    @php $pct = min(100, (int) round(($r['minutos'] / $maxMinutos) * 100)); @endphp
                                    <tr class="transition hover:bg-surface-container/35">
                                        <td data-primary class="px-6 py-3.5 font-body-bold text-default-font">{{ $r['nombre'] }}</td>
                                        <td data-label="Horas" class="px-6 py-3.5 text-right tabular-nums text-default-font">
                                            <div class="inline-flex flex-col items-end gap-1">
                                                <span>{{ $horas($r['minutos']) }}</span>
                                                <span class="hidden h-1 w-20 overflow-hidden rounded-pill bg-surface-container sm:block" aria-hidden="true">
                                                    <span class="block h-full rounded-pill bg-default-font/60" style="width: {{ $pct }}%"></span>
                                                </span>
                                            </div>
                                        </td>
                                        <td data-label="Tardanzas" class="px-6 py-3.5 text-right tabular-nums">
                                            @if ($r['tardanzas'] > 0)
                                                <x-ui.badge tono="ambar">{{ $r['tardanzas'] }}</x-ui.badge>
                                            @else
                                                <span class="text-subtext-color">0</span>
                                            @endif
                                        </td>
                                        <td data-label="Ausencias" class="px-6 py-3.5 text-right tabular-nums">
                                            @if ($r['ausencias'] > 0)
                                                <x-ui.badge tono="rojo">{{ $r['ausencias'] }}</x-ui.badge>
                                            @else
                                                <span class="text-subtext-color">0</span>
                                            @endif
                                        </td>
                                        <td data-label="Justificadas" class="px-6 py-3.5 text-right tabular-nums">
                                            @if ($r['justificadas'] > 0)
                                                <x-ui.badge tono="azul">{{ $r['justificadas'] }}</x-ui.badge>
                                            @else
                                                <span class="text-subtext-color">0</span>
                                            @endif
                                        </td>
                                        <td data-label="Sin salida" class="px-6 py-3.5 text-right tabular-nums">
                                            @if ($r['pendientes'] > 0)
                                                <x-ui.badge tono="rojo">{{ $r['pendientes'] }}</x-ui.badge>
                                            @else
                                                <span class="text-subtext-color">0</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </section>
    </div>

    @if ($gestiona)
        @push('modales')
            <x-ui.modal id="gestionar-terminal" titulo="Terminal de asistencia" subtitulo="Solo se autoriza un navegador por sede durante 30 días" maxWidth="max-w-md">
                <div class="space-y-5">
                    <p class="text-body text-subtext-color">
                        Al autorizar otro navegador, el anterior pierde acceso de marcación. Cada trabajador debe cerrar sesión al terminar su turno.
                    </p>
                    <div class="flex flex-col gap-2.5 pt-5">
                        <form method="post" action="{{ route('asistencia.terminal') }}">
                            @csrf
                            <input type="hidden" name="sede_id" value="{{ $sede }}">
                            <x-ui.button type="submit" data-submit-lock class="w-full active:scale-[0.98]">
                                Autorizar este navegador y reemplazar el anterior
                            </x-ui.button>
                        </form>
                        <form method="post"
                              action="{{ route('asistencia.terminal') }}"
                              data-confirmar="Los colaboradores dejarán de poder marcar desde este navegador hasta volver a autorizarlo."
                              data-confirmar-titulo="¿Revocar terminal de esta sede?"
                              data-confirmar-boton="Sí, revocar">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="sede_id" value="{{ $sede }}">
                            <x-ui.button type="submit" data-submit-lock variant="danger-outline" class="w-full active:scale-[0.98]">
                                Revocar terminal de la sede
                            </x-ui.button>
                        </form>
                    </div>
                </div>
            </x-ui.modal>
        @endpush
    @endif
@endsection
