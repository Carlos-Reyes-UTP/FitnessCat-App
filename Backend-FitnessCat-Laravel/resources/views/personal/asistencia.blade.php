@extends('layouts.app')
@section('titulo', 'Asistencia del personal')
@section('encabezado')
    <h1 class="text-headline-small font-headline-small text-default-font">Asistencia del personal</h1>
@endsection
@section('contenido')
    @include('partials.filtro-sede-mes')
    @php
        $hoy = now('America/Lima')->toDateString();
        $horas = fn ($min) => intdiv($min,60).' h '.($min%60).' min';
    @endphp
    <section class="space-y-3 rounded-2xl bg-surface-lowest p-5">
        <h2 class="font-body-bold">Mi marcación de hoy · {{ auth()->user()->nombre }}</h2>
        @if ($terminal)
            <div class="flex flex-wrap gap-3">
                @foreach (['entrada','salida'] as $tipo)
                    <form method="post" action="{{ route('asistencia.marcar') }}">
                        @csrf
                        <input type="hidden" name="sede_id" value="{{ $sede }}">
                        <input type="hidden" name="tipo" value="{{ $tipo }}">
                        <x-ui.button type="submit" :variant="$tipo==='entrada' ? 'primary' : 'outlined'">Marcar {{ $tipo }}</x-ui.button>
                    </form>
                @endforeach
            </div>
        @else
            <p>Para marcar, inicia sesión con tu cuenta en la terminal autorizada de esta sede.</p>
        @endif
        @if ($gestiona)
            <details>
                <summary class="cursor-pointer text-brand-primary">Administrar terminal</summary>
                <p class="my-3">Se autoriza un navegador por sede durante 30 días. Al reemplazarlo, el anterior pierde acceso. Cada trabajador debe cerrar sesión al terminar.</p>
                <div class="flex flex-wrap gap-3">
                    @foreach (['POST'=>'Autorizar este navegador y reemplazar el anterior','DELETE'=>'Revocar terminal de la sede'] as $metodo=>$texto)
                        <form method="post" action="{{ route('asistencia.terminal') }}">
                            @csrf
                            @method($metodo)
                            <input type="hidden" name="sede_id" value="{{ $sede }}">
                            <x-ui.button type="submit" variant="outlined">{{ $texto }}</x-ui.button>
                        </form>
                    @endforeach
                </div>
            </details>
        @endif
    </section>
    @if ($gestiona)
        <details class="rounded-2xl bg-surface-lowest p-5">
            <summary class="cursor-pointer font-body-bold">Programar horario</summary>
            <form method="post" action="{{ route('asistencia.horarios') }}" class="mt-4 space-y-3">
                @csrf
                <input type="hidden" name="sede_id" value="{{ $sede }}">
                <label>Trabajador
                    <select name="personal_id" required class="rounded-xl border border-surface-high bg-surface-low px-3 py-2 text-default-font">
                        <option value="">Seleccionar</option>
                        @foreach ($equipo as $persona)
                            <option value="{{ $persona['id'] }}" @selected(old('personal_id') == $persona['id'])>{{ $persona['nombre'] }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <x-ui.input name="desde" label="Desde" type="date" :min="$hoy" :value="$hoy" required/>
                    <x-ui.input name="hasta" label="Hasta" type="date" :min="$hoy" :value="$hoy" required/>
                    <x-ui.input name="inicio" label="Entrada" type="time" required/>
                    <x-ui.input name="fin" label="Salida" type="time" required/>
                </div>
                <fieldset class="flex flex-wrap gap-3">
                    <legend class="mb-2">Días de trabajo</legend>
                    <input type="hidden" name="seleccion_dias" value="1">
                    @foreach (['Lun','Mar','Mié','Jue','Vie','Sáb','Dom'] as $dia)
                        <label><input type="checkbox" name="dias[]" value="{{ $loop->iteration }}" @checked(in_array($loop->iteration,old('dias',range(1,7))))> {{ $dia }}</label>
                    @endforeach
                </fieldset>
                <p class="text-caption text-subtext-color">Hasta 31 días. Una jornada por día de inicio. Si la salida es anterior a la entrada se considera al día siguiente. Hora de Lima.</p>
                <x-ui.button type="submit">Guardar horario</x-ui.button>
            </form>
        </details>
    @endif
    <section class="space-y-3 overflow-x-auto rounded-2xl bg-surface-lowest p-5">
        <h2 class="font-body-bold">Resumen mensual · {{ $mes }}</h2>
        @if ($resumen->sum('pendientes'))
            <p role="alert" class="font-body-bold text-error-text">Jornadas sin salida pendiente de revisión · {{ $resumen->sum('pendientes') }}</p>
        @endif
        <table class="w-full whitespace-nowrap text-left">
            <thead><tr><th>Trabajador</th><th>Horas registradas</th><th>Tardanzas</th><th>Ausencias</th><th>Justificadas</th><th>Sin salida</th></tr></thead>
            <tbody>
                @forelse ($resumen as $r)
                    <tr class="border-t border-surface-high"><td class="py-3 pr-4">{{ $r['nombre'] }}</td><td>{{ $horas($r['minutos']) }}</td>
                        <td>{{ $r['tardanzas'] }}</td><td>{{ $r['ausencias'] }}</td><td>{{ $r['justificadas'] }}</td><td>{{ $r['pendientes'] }}</td></tr>
                @empty
                    <tr><td class="py-3" colspan="6">No hay jornadas para este mes.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
    <section class="space-y-3 rounded-2xl bg-surface-lowest p-5">
        <h2 class="font-body-bold">Jornadas · hora de Lima</h2>
        @foreach ($jornadas as $j)
            <article class="space-y-2 border-t border-surface-high pt-3">
                <div class="flex flex-wrap justify-between gap-2">
                    <strong>{{ $j->nombre }} · {{ substr($j->inicio,0,16) }} – {{ substr($j->fin,0,16) }}</strong>
                    <span>{{ ucfirst($j->estado) }}</span>
                </div>
                @if ($j->entrada)
                    <p>Entrada {{ $j->entrada }} · Salida {{ $j->salida ?? '—' }} · {{ $horas($j->trabajados_minutos) }}</p>
                    <p class="text-caption text-subtext-color">Tardanza {{ $j->tardanza_minutos }} min · Salida anticipada {{ $j->anticipada_minutos }} min</p>
                @endif
                <p>{{ $j->justificacion ?? $j->revision }}</p>
                @if ($gestiona && !$j->entrada && $j->inicio > now('America/Lima')->toDateTimeString())
                    <details>
                        <summary class="cursor-pointer text-error-text">Cancelar horario</summary>
                        <form method="post" action="{{ route('asistencia.cancelar',$j->id) }}">
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" variant="danger">Confirmar cancelación de esta jornada</x-ui.button>
                        </form>
                    </details>
                @endif
                @if ($gestiona && in_array($j->estado,['ausente','sin salida']))
                    <form method="post" action="{{ route('asistencia.justificar',$j->id) }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        @if ($j->entrada)
                            <label>Salida real <input class="rounded-xl border border-surface-high bg-surface-low px-3 py-2 text-default-font" type="datetime-local" name="salida" required></label>
                        @endif
                        <label>Motivo <input class="rounded-xl border border-surface-high bg-surface-low px-3 py-2 text-default-font" name="motivo" required maxlength="500"></label>
                        <x-ui.button type="submit" variant="outlined">{{ $j->entrada ? 'Corregir salida' : 'Justificar ausencia' }}</x-ui.button>
                    </form>
                @endif
            </article>
        @endforeach
    </section>
@endsection
