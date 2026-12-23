@extends('layouts.app')
@section('titulo', 'Historial de accesos')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Operación · Recepción</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Historial de accesos</h1>
        </div>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-acceso')

    <x-ui.table label="Historial de accesos" :responsive="true" :headers="['Fecha y hora', 'Socio', 'Sede', 'Resultado', 'Detalle']">
        <x-slot:filtros>
            <form method="GET" action="{{ route('accesos.index') }}" class="flex flex-wrap items-center gap-2.5">
                <input type="search" name="q" value="{{ $filtros['q'] }}" placeholder="Buscar socio..." aria-label="Buscar socio"
                       class="rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-1.5 text-caption font-caption text-default-font outline-none">
                <input type="date" name="fecha" value="{{ $filtros['fecha'] }}" aria-label="Filtrar por fecha" onchange="this.form.submit()"
                       class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">

                @if ($sedes->count() > 1)
                    <select name="sede_id" aria-label="Filtrar por sede" onchange="this.form.submit()"
                            class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                        <option value="">Todas las sedes</option>
                        @foreach ($sedes as $s)
                            <option value="{{ $s->id }}" @selected((int) $filtros['sede_id'] === (int) $s->id)>{{ $s->nombre }}</option>
                        @endforeach
                    </select>
                @endif

                <select name="resultado" aria-label="Filtrar por resultado" onchange="this.form.submit()"
                        class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                    <option value="">Todos los resultados</option>
                    <option value="permitido" @selected($filtros['resultado'] === 'permitido')>Permitido</option>
                    <option value="rechazado" @selected($filtros['resultado'] === 'rechazado')>Rechazado</option>
                </select>

                @if ($filtros['q'] !== '' || $filtros['fecha'] !== '' || ! empty($filtros['sede_id']) || $filtros['resultado'] !== '')
                    <a href="{{ route('accesos.index') }}"
                       class="rounded-pill px-3 py-1.5 text-caption font-caption text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                        Limpiar ×
                    </a>
                @endif
            </form>
        </x-slot:filtros>

        @forelse ($registros as $a)
            <tr>
                <td data-label="Fecha y hora" class="px-6 py-4 text-caption font-caption tabular-nums text-default-font">{{ \Illuminate\Support\Carbon::parse($a->ocurrido_en)->timezone('America/Lima')->format('d/m/Y H:i') }}</td>
                <td data-primary class="px-6 py-4">
                    <span class="text-body-bold font-body-bold text-default-font">{{ $a->socio?->nombre_completo }}</span>
                    <span class="block text-caption font-caption tabular-nums text-subtext-color">N° {{ $a->socio?->numero_socio }}</span>
                </td>
                <td data-label="Sede" class="px-6 py-4 text-subtext-color">{{ $a->sede?->nombre }}</td>
                <td data-label="Resultado" class="px-6 py-4">
                    @if ($a->resultado === 'permitido')
                        <x-ui.badge tono="verde">Permitido</x-ui.badge>
                            @if ($a->salida_en)
                                <span class="text-caption">Salida {{ $a->salida_en->copy()->timezone('America/Lima')->format('H:i') }}</span>
                            @endif
                    @else
                        <x-ui.badge tono="rojo">Rechazado</x-ui.badge>
                    @endif
                </td>
                <td data-label="Detalle" class="px-6 py-4 text-caption font-caption text-subtext-color">{{ $a->motivo ?? ($a->membresia?->plan?->nombre ?? '—') }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="p-6">
                    <x-ui.empty-state icono="qr" titulo="Sin registros" descripcion="No hay registros de acceso con los filtros seleccionados." />
                </td>
            </tr>
        @endforelse

        <x-slot:pie>
            <x-ui.pagination :paginator="$registros" />
        </x-slot:pie>
    </x-ui.table>
@endsection
