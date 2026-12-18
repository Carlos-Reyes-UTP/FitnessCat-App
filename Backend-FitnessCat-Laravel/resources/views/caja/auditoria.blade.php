@extends('layouts.app')
@section('titulo','Bitácora de auditoría')
@section('encabezado')
    <header class="flex w-full items-center justify-between gap-3">
        <h1 class="text-headline-small font-headline-small">Bitácora de auditoría</h1>
        <x-ui.button variant="outlined" :href="route('caja.index')">Volver a caja</x-ui.button>
    </header>
@endsection
@section('contenido')
    <form class="flex flex-wrap items-end gap-3 rounded-card bg-surface-lowest p-4">
        <label>Fecha en Lima <input class="block rounded-lg bg-surface-low p-2" type="date" name="fecha" value="{{ $filtros['fecha'] ?? '' }}"></label>
        <label>Acción
            <select class="block rounded-lg bg-surface-low p-2" name="accion">
                <option value="">Todas</option>
                @foreach ($acciones as $accion)
                    <option @selected(($filtros['accion'] ?? '') === $accion)>{{ $accion }}</option>
                @endforeach
            </select>
        </label>
        @foreach (['sede_id'=>'Sede','turno_caja_id'=>'Turno','personal_id'=>'Personal'] as $campo=>$etiqueta)
            <label>{{ $etiqueta }} # <input type="number" min="1" name="{{ $campo }}" value="{{ $filtros[$campo] ?? '' }}" class="block w-24 rounded-lg bg-surface-low p-2"></label>
        @endforeach
        <x-ui.button type="submit">Filtrar</x-ui.button>
        <a href="{{ route('caja.auditoria') }}">Limpiar</a>
    </form>
    <section class="w-full space-y-3">
        @forelse ($eventos as $e)
            <article class="space-y-2 rounded-card bg-surface-lowest p-4">
                <div class="flex flex-wrap justify-between gap-2">
                    <strong>{{ ucfirst(str_replace('.', ' · ', $e->accion)) }} · #{{ $e->entidad_id }}</strong>
                    <span>{{ \Illuminate\Support\Carbon::parse($e->registrado_en,'UTC')->timezone('America/Lima')->format('d/m/Y H:i:s') }}</span>
                </div>
                <p class="text-caption text-subtext-color">{{ $e->responsable }} (#{{ $e->personal_id }}) · {{ $e->sede ? $e->sede.' (#'.$e->sede_id.')' : 'Organización' }} @if ($e->turno_caja_id) · Turno #{{ $e->turno_caja_id }} @endif</p>
                <div class="flex flex-wrap gap-3 text-caption">
                    @foreach ($e->detalles as $campo=>$valor)
                        @if ($valor !== null)
                            <span>{{ ucfirst(str_replace('_',' ',str_replace('_centimos','',$campo))) }} · {{ str_ends_with($campo,'_centimos') ? \App\Support\Dinero::formato($valor) : (is_array($valor) ? json_encode($valor, JSON_UNESCAPED_UNICODE) : $valor) }}</span>
                        @endif
                    @endforeach
                </div>
            </article>
        @empty
            <p>No se encontraron eventos con esos filtros.</p>
        @endforelse
        <x-ui.pagination :paginator="$eventos" />
    </section>
@endsection
