@extends('layouts.app')
@section('titulo', 'Asistencia del personal')

@section('encabezado')
    <header class="flex w-full flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Equipo y operación</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Asistencia del personal</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.badge :tono="$terminal ? 'verde' : 'ambar'" class="px-3.5 py-1.5">
                <x-ui.icon :name="$terminal ? 'check' : 'devices'" class="text-[16px]" />
                <span>{{ $terminal ? 'Terminal autorizada' : 'Terminal no autorizada' }}</span>
            </x-ui.badge>
            @if ($gestiona)
                <x-ui.button variant="outlined" :href="route('horarios.index', ['sede_id' => $sede, 'mes' => $mes])" class="active:scale-[0.98]">
                    <x-ui.icon name="schedule" class="text-[18px]" />
                    <span>Gestionar horarios</span>
                </x-ui.button>
            @endif
        </div>
    </header>
@endsection

@section('contenido')
    @include('partials.filtro-sede-mes')

    @php
        $hoyLegible = ucfirst(now('America/Lima')->locale('es')->translatedFormat('l d \d\e F'));
        $horas = fn ($min) => intdiv($min, 60).' h '.($min % 60).' min';
        $totalMinutos = $resumen->sum('minutos');
        $totalTardanzas = $resumen->sum('tardanzas');
        $totalAusencias = $resumen->sum('ausencias');
        $totalPendientes = $resumen->sum('pendientes');
    @endphp

    {{-- Bloque superior: marcación del día + resumen KPI del mes --}}
    <div class="grid w-full grid-cols-1 gap-4 lg:grid-cols-12">
        <section class="card-enter flex w-full flex-col justify-between gap-4 rounded-card bg-surface-lowest p-6 lg:col-span-7">
            <div class="space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="grid size-11 shrink-0 place-items-center rounded-pill bg-surface-low text-default-font">
                            <x-ui.icon name="user" class="text-[22px]" />
                        </span>
                        <div>
                            <h2 class="text-title-medium font-title-medium text-default-font">Mi marcación de hoy · {{ auth()->user()->nombre }}</h2>
                            <p class="text-caption font-caption text-subtext-color">{{ $hoyLegible }} · Hora de Lima</p>
                        </div>
                    </div>
                    <x-ui.badge :tono="$terminal ? 'verde' : 'ambar'">
                        {{ $terminal ? 'Lista para marcar' : 'Requiere terminal' }}
                    </x-ui.badge>
                </div>

                @if ($terminal)
                    <div class="flex flex-wrap gap-3 pt-1">
                        @foreach (['entrada' => ['variante' => 'primary', 'icono' => 'login'], 'salida' => ['variante' => 'outlined', 'icono' => 'logout']] as $tipo => $cfg)
                            <form method="post" action="{{ route('asistencia.marcar') }}">
                                @csrf
                                <input type="hidden" name="sede_id" value="{{ $sede }}">
                                <input type="hidden" name="tipo" value="{{ $tipo }}">
                                <x-ui.button type="submit" :variant="$cfg['variante']" class="min-h-11 active:scale-[0.98]">
                                    <x-ui.icon :name="$cfg['icono']" class="text-[18px]" />
                                    <span>Marcar {{ $tipo }}</span>
                                </x-ui.button>
                            </form>
                        @endforeach
                    </div>
                @else
                    <div class="flex items-start gap-3 rounded-2xl bg-surface-low px-4 py-3.5 text-body text-subtext-color">
                        <x-ui.icon name="devices" class="mt-0.5 shrink-0 text-[20px] text-default-font" />
                        <p>Para marcar, inicia sesión con tu cuenta en la terminal autorizada de esta sede.</p>
                    </div>
                @endif
            </div>

            @if ($gestiona)
                <div class="border-t border-solid border-surface-high pt-3.5">
                    <details class="fc-disclosure">
                        <summary class="text-caption font-body-bold text-default-font">Administrar terminal de esta sede</summary>
                        <div class="mt-3 space-y-3">
                            <p class="text-caption font-caption text-subtext-color">Se autoriza un navegador por sede durante 30 días. Al reemplazarlo, el anterior pierde acceso. Cada trabajador debe cerrar sesión al terminar.</p>
                            <div class="flex flex-wrap gap-2.5">
                                @foreach (['POST' => ['texto' => 'Autorizar este navegador y reemplazar el anterior', 'variante' => 'secondary'], 'DELETE' => ['texto' => 'Revocar terminal de la sede', 'variante' => 'danger']] as $metodo => $cfg)
                                    <form method="post" action="{{ route('asistencia.terminal') }}">
                                        @csrf
                                        @method($metodo)
                                        <input type="hidden" name="sede_id" value="{{ $sede }}">
                                        <x-ui.button type="submit" :variant="$cfg['variante']" class="active:scale-[0.98]">{{ $cfg['texto'] }}</x-ui.button>
                                    </form>
                                @endforeach
                            </div>
                        </div>
                    </details>
                </div>
            @endif
        </section>

        <div class="grid grid-cols-2 gap-3 lg:col-span-5">
            <div class="card-enter flex flex-col justify-between gap-2 rounded-card bg-surface-lowest p-5">
                <span class="text-caption font-caption text-subtext-color">Horas del mes</span>
                <span class="text-title-large font-title-large tabular-nums text-default-font">{{ $horas($totalMinutos) }}</span>
                <span class="text-caption font-caption text-subtext-color">{{ $mes }}</span>
            </div>
            <div class="card-enter flex flex-col justify-between gap-2 rounded-card bg-surface-lowest p-5">
                <span class="text-caption font-caption text-subtext-color">Tardanzas</span>
                <span class="text-kpi-value font-kpi-value tabular-nums text-default-font">{{ $totalTardanzas }}</span>
                @if ($totalTardanzas > 0)
                    <x-ui.badge tono="ambar" class="w-fit">Revisar puntualidad</x-ui.badge>
                @else
                    <span class="text-caption font-caption text-subtext-color">Sin tardanzas</span>
                @endif
            </div>
            <div class="card-enter flex flex-col justify-between gap-2 rounded-card bg-surface-lowest p-5">
                <span class="text-caption font-caption text-subtext-color">Ausencias</span>
                <span class="text-kpi-value font-kpi-value tabular-nums text-default-font">{{ $totalAusencias }}</span>
                @if ($totalAusencias > 0)
                    <x-ui.badge tono="rojo" class="w-fit">Requiere justificación</x-ui.badge>
                @else
                    <span class="text-caption font-caption text-subtext-color">Sin ausencias</span>
                @endif
            </div>
            <div class="card-enter flex flex-col justify-between gap-2 rounded-card bg-surface-lowest p-5">
                <span class="text-caption font-caption text-subtext-color">Sin salida</span>
                <span class="text-kpi-value font-kpi-value tabular-nums text-default-font">{{ $totalPendientes }}</span>
                @if ($totalPendientes > 0)
                    <x-ui.badge tono="rojo" class="w-fit">Pendiente de revisión</x-ui.badge>
                @else
                    <x-ui.badge tono="verde" class="w-fit">Al día</x-ui.badge>
                @endif
            </div>
        </div>
    </div>

    {{-- Resumen mensual con tabla responsiva --}}
    <section class="card-enter w-full overflow-hidden rounded-card bg-surface-lowest">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-solid border-surface-high px-6 py-4">
            <h2 id="resumen-mensual-titulo" class="text-title-medium font-title-medium text-default-font">Resumen mensual · {{ $mes }}</h2>
            <span class="text-caption font-caption text-subtext-color">{{ $resumen->count() }} {{ $resumen->count() === 1 ? 'trabajador' : 'trabajadores' }}</span>
        </div>

        @if ($totalPendientes > 0)
            <div role="alert" class="mx-6 mt-4 flex items-center gap-2.5 rounded-2xl bg-error-bg px-4 py-3 text-caption font-body-bold text-error-text">
                <x-ui.icon name="warning" class="shrink-0 text-[18px]" />
                <span>Jornadas sin salida pendiente de revisión · {{ $totalPendientes }}</span>
            </div>
        @endif

        @if ($resumen->isEmpty())
            <div class="p-6">
                <x-ui.empty-state
                    icono="schedule"
                    titulo="No hay jornadas para este mes"
                    descripcion="Cuando el equipo tenga horarios o marcaciones en {{ $mes }}, verás aquí el consolidado de horas e incidencias."
                >
                    @if ($gestiona)
                        <x-slot:accion>
                            <x-ui.button :href="route('horarios.index', ['sede_id' => $sede, 'mes' => $mes])">Ir a Horarios</x-ui.button>
                        </x-slot:accion>
                    @endif
                </x-ui.empty-state>
            </div>
        @else
            <div class="fc-table-responsive px-2 pb-2 sm:px-0 sm:pb-0" tabindex="0" role="region" aria-labelledby="resumen-mensual-titulo">
                <table class="w-full text-left text-body font-body">
                    <thead class="bg-surface-low text-label-medium uppercase text-subtext-color">
                        <tr>
                            <th scope="col" class="px-6 py-3.5">Trabajador</th>
                            <th scope="col" class="px-6 py-3.5 text-right">Horas registradas</th>
                            <th scope="col" class="px-6 py-3.5 text-right">Tardanzas</th>
                            <th scope="col" class="px-6 py-3.5 text-right">Ausencias</th>
                            <th scope="col" class="px-6 py-3.5 text-right">Justificadas</th>
                            <th scope="col" class="px-6 py-3.5 text-right">Sin salida</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-high">
                        @foreach ($resumen as $r)
                            <tr class="transition hover:bg-surface-low/60">
                                <td data-primary class="px-6 py-3.5 font-body-bold text-default-font">{{ $r['nombre'] }}</td>
                                <td data-label="Horas registradas" class="px-6 py-3.5 text-right tabular-nums text-default-font">{{ $horas($r['minutos']) }}</td>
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
        @endif
    </section>

    {{-- Detalle de jornadas del mes --}}
    <section class="card-enter w-full rounded-card bg-surface-lowest p-6" x-data="filtroJornadas">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-title-medium font-title-medium text-default-font">Jornadas · hora de Lima</h2>
            <span class="text-caption font-caption text-subtext-color">{{ $jornadas->count() }} {{ $jornadas->count() === 1 ? 'jornada' : 'jornadas' }}</span>
        </div>

        @if ($jornadas->isNotEmpty())
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <div class="relative min-w-52 flex-1">
                    <x-ui.icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-[16px] text-subtext-color" />
                    <input
                        type="search"
                        x-model="q"
                        aria-label="Filtrar jornadas por trabajador"
                        placeholder="Filtrar jornadas por trabajador..."
                        class="w-full rounded-pill border border-solid border-surface-high bg-surface-low py-1.5 pl-9 pr-4 text-caption font-caption text-default-font outline-none transition placeholder:text-subtext-color"
                    >
                </div>
                <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filtrar jornadas por estado">
                    @foreach (['todas' => 'Todas', 'pendientes' => 'Por revisar', 'programadas' => 'Programadas', 'completadas' => 'Completadas'] as $clave => $etiqueta)
                        <button
                            type="button"
                            @click="estado = '{{ $clave }}'"
                            :class="estado === '{{ $clave }}' ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font'"
                            class="cursor-pointer rounded-pill px-3 py-1.5 text-caption font-body-bold transition active:scale-[0.98]"
                        >
                            {{ $etiqueta }}
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="space-y-3">
            @forelse ($jornadas as $j)
                @php
                    $tonoEstado = match ($j->estado) {
                        'puntual', 'completada', 'asistió' => 'verde',
                        'tardanza', 'justificada' => 'azul',
                        'en curso', 'trabajando' => 'ambar',
                        'ausente', 'sin salida' => 'rojo',
                        default => 'gris',
                    };
                @endphp
                <article
                    x-show="coincide(@js($j->nombre), @js($j->estado))"
                    @class([
                        'space-y-3 rounded-2xl border border-solid border-surface-high bg-surface-low/60 p-4',
                        'fc-list-deferred' => $loop->index >= 12,
                    ])
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                            <strong class="text-body-bold font-body-bold text-default-font">{{ $j->nombre }}</strong>
                            <span class="font-mono text-caption text-subtext-color">{{ substr($j->inicio, 0, 16) }} a {{ substr($j->fin, 0, 16) }}</span>
                        </div>
                        <x-ui.badge :tono="$tonoEstado">{{ $j->estado === 'tardanza' ? 'Completada con tardanza' : ucfirst($j->estado) }}</x-ui.badge>
                    </div>

                    @if ($j->entrada)
                        <div class="flex flex-wrap items-center gap-x-5 gap-y-1 text-caption tabular-nums text-default-font">
                            <span><span class="text-subtext-color">Entrada:</span> {{ $j->entrada }}</span>
                            <span><span class="text-subtext-color">Salida:</span> {{ $j->salida ?? 'Sin marcar' }}</span>
                            <span><span class="text-subtext-color">Trabajado:</span> {{ $horas($j->trabajados_minutos) }}</span>
                            @if ($j->tardanza_minutos > 0)
                                <x-ui.badge tono="ambar">Tardanza {{ $j->tardanza_minutos }} min</x-ui.badge>
                            @endif
                            @if ($j->anticipada_minutos > 0)
                                <x-ui.badge tono="ambar">Salida anticipada {{ $j->anticipada_minutos }} min</x-ui.badge>
                            @endif
                        </div>
                    @endif

                    @if ($j->justificacion || $j->revision)
                        <p class="rounded-xl bg-surface-lowest px-3.5 py-2 text-caption text-subtext-color">{{ $j->justificacion ?? $j->revision }}</p>
                    @endif

                    @if ($gestiona && ! $j->entrada && $j->inicio > now('America/Lima')->toDateTimeString())
                        <details class="fc-disclosure pt-1">
                            <summary class="text-caption font-body-bold text-error-text">Cancelar horario</summary>
                            <form method="post" action="{{ route('asistencia.cancelar', $j->id) }}" class="mt-3">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" variant="danger" class="active:scale-[0.98]">Confirmar cancelación de esta jornada</x-ui.button>
                            </form>
                        </details>
                    @endif

                    @if ($gestiona && in_array($j->estado, ['ausente', 'sin salida']))
                        <form method="post" action="{{ route('asistencia.justificar', $j->id) }}" class="grid grid-cols-1 gap-3 border-t border-solid border-surface-high pt-3 sm:grid-cols-12 sm:items-end">
                            @csrf
                            @if ($j->entrada)
                                <div class="sm:col-span-4">
                                    <label for="salida-{{ $j->id }}" class="mb-1 block text-caption font-body-bold text-default-font">Salida real</label>
                                    <input id="salida-{{ $j->id }}" class="w-full rounded-2xl border border-solid border-surface-high bg-surface-lowest px-3.5 py-2 text-caption text-default-font outline-none transition" type="datetime-local" name="salida" required>
                                </div>
                            @endif
                            <div class="{{ $j->entrada ? 'sm:col-span-5' : 'sm:col-span-9' }}">
                                <label for="motivo-{{ $j->id }}" class="mb-1 block text-caption font-body-bold text-default-font">Motivo</label>
                                <input id="motivo-{{ $j->id }}" class="w-full rounded-2xl border border-solid border-surface-high bg-surface-lowest px-3.5 py-2 text-caption text-default-font outline-none transition" name="motivo" required maxlength="500" placeholder="Describe el motivo de la revisión">
                            </div>
                            <div class="sm:col-span-3 sm:justify-self-end">
                                <x-ui.button type="submit" variant="outlined" class="w-full active:scale-[0.98] sm:w-auto">{{ $j->entrada ? 'Corregir salida' : 'Justificar ausencia' }}</x-ui.button>
                            </div>
                        </form>
                    @endif
                </article>
            @empty
                <x-ui.empty-state
                    icono="calendar_month"
                    titulo="Sin jornadas en este mes"
                    descripcion="Asigna horarios desde Equipo y sedes o consulta otro mes en la barra superior."
                >
                    @if ($gestiona)
                        <x-slot:accion>
                            <x-ui.button :href="route('horarios.index', ['sede_id' => $sede, 'mes' => $mes])">Ir a Horarios</x-ui.button>
                        </x-slot:accion>
                    @endif
                </x-ui.empty-state>
            @endforelse
        </div>
    </section>
@endsection
