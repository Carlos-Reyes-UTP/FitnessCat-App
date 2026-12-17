@extends('layouts.app')
@section('titulo', 'Áreas')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Equipo y Sedes</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Áreas por sede</h1>
        </div>
        <x-ui.button @click="$dispatch('abrir-modal', 'nueva-area')">Nueva área</x-ui.button>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-equipo')

    <x-ui.table :headers="['Área', 'Sede', 'Ubicación', 'Acciones']">
        @if ($sedes->count() > 1)
            <x-slot:filtros>
                <form method="GET" action="{{ route('areas.index') }}" class="flex flex-wrap items-center gap-2">
                    <select name="sede_id" onchange="this.form.submit()"
                            class="rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-1.5 text-caption font-caption text-default-font">
                        <option value="">Todas las sedes</option>
                        @foreach ($sedes as $s)
                            <option value="{{ $s->id }}" @selected($sedeFiltro === (int) $s->id)>{{ $s->nombre }}</option>
                        @endforeach
                    </select>
                </form>
            </x-slot:filtros>
        @endif

        @forelse ($areas as $area)
            <tr>
                <td class="px-6 py-4 font-medium text-default-font">{{ $area->nombre }}</td>
                <td class="px-6 py-4 text-subtext-color">{{ $area->sede?->nombre }}</td>
                <td class="px-6 py-4 text-subtext-color">{{ $area->ubicacion ?: '—' }}</td>
                <td class="px-6 py-4">
                    <button type="button" @click="$dispatch('abrir-modal', 'editar-area-{{ $area->id }}')"
                            class="rounded-pill bg-surface-low px-3.5 py-1 text-caption font-caption text-default-font hover:bg-surface-container">
                        Editar
                    </button>
                </td>
            </tr>

            @push('modales')
                <x-ui.modal id="editar-area-{{ $area->id }}" titulo="Editar área" subtitulo="{{ $area->sede?->nombre }}">
                    <form method="POST" action="{{ route('areas.update', $area->id) }}" class="space-y-4">
                        @csrf
                        @method('PUT')
                        <x-ui.input name="nombre" label="Nombre del área" :value="$area->nombre" required />
                        <x-ui.input name="ubicacion" label="Ubicación (opcional)" :value="$area->ubicacion" placeholder="Ej. Piso 2" />
                        <div class="flex justify-end gap-2 pt-2">
                            <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-area-{{ $area->id }}')">Cancelar</x-ui.button>
                            <x-ui.button type="submit">Guardar</x-ui.button>
                        </div>
                    </form>
                </x-ui.modal>
            @endpush
        @empty
            <tr>
                <td colspan="4" class="p-6">
                    <x-ui.empty-state icono="location" titulo="Sin áreas registradas" descripcion="Agrega áreas como Piscina, Cafetería o Sala de máquinas." />
                </td>
            </tr>
        @endforelse
    </x-ui.table>
@endsection

@push('modales')
    <x-ui.modal id="nueva-area" titulo="Nueva área" subtitulo="Organiza espacios operativos dentro de una sede">
        <form method="POST" action="{{ route('areas.store') }}" class="space-y-4">
            @csrf
            <x-ui.select name="sede_id" label="Sede" required>
                @foreach ($sedes as $s)
                    <option value="{{ $s->id }}">{{ $s->nombre }} ({{ $s->codigo }})</option>
                @endforeach
            </x-ui.select>
            <x-ui.input name="nombre" label="Nombre del área" placeholder="Ej. Cafetería" required />
            <x-ui.input name="ubicacion" label="Ubicación (opcional)" placeholder="Ej. Piso 1" />
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nueva-area')">Cancelar</x-ui.button>
                <x-ui.button type="submit">Crear área</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
@endpush
