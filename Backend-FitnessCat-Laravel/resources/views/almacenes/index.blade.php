@extends('layouts.app')
@section('titulo', 'Almacenes')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Equipo y Sedes</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Almacenes</h1>
        </div>
        @permiso('inventario.ingresar')
            @if ($puedeMultiplesAlmacenes)
                <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-almacen')">Nuevo almacén</x-ui.button>
            @else
                <x-ui.badge tono="ambar">Agregar más almacenes requiere licencia Plus o Profesional</x-ui.badge>
            @endif
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-equipo')

    <x-ui.table :headers="['Almacén', 'Sede', 'Tipo', 'Acciones']">
        @forelse ($almacenes as $al)
            <tr>
                <td class="px-6 py-4 text-body-bold font-body-bold text-default-font">{{ $al->nombre }}</td>
                <td class="px-6 py-4 text-subtext-color">{{ $al->sede?->nombre }}</td>
                <td class="px-6 py-4">
                    @if ($al->es_principal)
                        <x-ui.badge tono="azul">Principal</x-ui.badge>
                    @else
                        <x-ui.badge>Secundario</x-ui.badge>
                    @endif
                </td>
                <td class="px-6 py-4">
                    @permiso('inventario.ingresar')
                        <button type="button" @click="$dispatch('abrir-modal', 'editar-almacen-{{ $al->id }}')"
                                class="rounded-pill bg-surface-low px-3.5 py-1 text-caption font-caption text-default-font hover:bg-surface-container">
                            Editar
                        </button>
                    @endpermiso
                </td>
            </tr>

            @push('modales')
                <x-ui.modal id="editar-almacen-{{ $al->id }}" titulo="Editar almacén" subtitulo="{{ $al->sede?->nombre }}">
                    <form method="POST" action="{{ route('almacenes.update', $al->id) }}" class="space-y-4">
                        @csrf
                        @method('PUT')
                        <x-ui.input name="nombre" label="Nombre del almacén" :value="$al->nombre" required />
                        <div class="flex justify-end gap-2 pt-2">
                            <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-almacen-{{ $al->id }}')">Cancelar</x-ui.button>
                            <x-ui.button type="submit">Guardar</x-ui.button>
                        </div>
                    </form>
                </x-ui.modal>
            @endpush
        @empty
            <tr>
                <td colspan="4" class="p-6">
                    <x-ui.empty-state icono="box" titulo="Sin almacenes" descripcion="No se encontraron almacenes en tus sedes." />
                </td>
            </tr>
        @endforelse
    </x-ui.table>
@endsection

@push('modales')
    @if ($puedeMultiplesAlmacenes)
        <x-ui.modal id="nuevo-almacen" titulo="Nuevo almacén" subtitulo="Agrega un almacén adicional a una sede">
            <form method="POST" action="{{ route('almacenes.store') }}" class="space-y-4">
                @csrf
                <x-ui.select name="sede_id" label="Sede" required>
                    @foreach ($sedes as $s)
                        <option value="{{ $s->id }}">{{ $s->nombre }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.input name="nombre" label="Nombre del almacén" placeholder="Ej. Almacén Cafetería" required />
                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-almacen')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Crear almacén</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
@endpush
