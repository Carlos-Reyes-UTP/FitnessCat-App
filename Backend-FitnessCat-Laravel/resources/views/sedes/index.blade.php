@extends('layouts.app')
@section('titulo', 'Sedes')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Equipo y Sedes</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Sedes</h1>
        </div>
        @permiso('roles.gestionar')
            @if ($sedes->isEmpty() || $puedeMultiplesSedes)
                <x-ui.button @click="$dispatch('abrir-modal', 'nueva-sede')">Nueva sede</x-ui.button>
            @else
                <x-ui.badge tono="ambar">Agregar más sedes requiere licencia Profesional</x-ui.badge>
            @endif
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-equipo')

    <div class="grid w-full gap-4 md:grid-cols-2">
        @forelse ($sedes as $sede)
            <div class="card-enter flex flex-col justify-between gap-4 rounded-card bg-surface-lowest p-6">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-title-medium font-title-medium text-default-font">{{ $sede->nombre }}</h2>
                            <x-ui.badge tono="azul">{{ $sede->codigo }}</x-ui.badge>
                        </div>
                        <p class="mt-1 font-mono text-caption text-subtext-color">{{ $sede->zona_horaria }}</p>
                    </div>
                    <button type="button" @click="$dispatch('abrir-modal', 'editar-sede-{{ $sede->id }}')"
                            class="rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font hover:bg-surface-container">
                        Editar
                    </button>
                </div>

                <div class="grid grid-cols-3 gap-2 rounded-2xl bg-surface-low p-3 text-center">
                    <div>
                        <p class="font-title-medium text-title-medium tabular-nums text-default-font">{{ $sede->areas->count() }}</p>
                        <p class="text-caption font-caption text-subtext-color">Áreas</p>
                    </div>
                    <div>
                        <p class="font-title-medium text-title-medium tabular-nums text-default-font">{{ $sede->puntosVenta->count() }}</p>
                        <p class="text-caption font-caption text-subtext-color">Puntos venta</p>
                    </div>
                    <div>
                        <p class="font-title-medium text-title-medium tabular-nums text-default-font">{{ $sede->almacenes->count() }}</p>
                        <p class="text-caption font-caption text-subtext-color">Almacenes</p>
                    </div>
                </div>
            </div>

            @push('modales')
                <x-ui.modal id="editar-sede-{{ $sede->id }}" titulo="Editar sede" subtitulo="{{ $sede->nombre }}">
                    <form method="POST" action="{{ route('sedes.update', $sede->id) }}" class="space-y-4">
                        @csrf
                        @method('PUT')
                        <x-ui.input name="nombre" label="Nombre" :value="$sede->nombre" required />
                        <div class="grid gap-3 sm:grid-cols-2">
                            <x-ui.input name="codigo" label="Código" :value="$sede->codigo" maxlength="20" required />
                            <x-ui.input name="zona_horaria" label="Zona horaria" :value="$sede->zona_horaria" required />
                        </div>
                        <div class="flex justify-end gap-2 pt-2">
                            <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-sede-{{ $sede->id }}')">Cancelar</x-ui.button>
                            <x-ui.button type="submit">Guardar</x-ui.button>
                        </div>
                    </form>
                </x-ui.modal>
            @endpush
        @empty
            <div class="md:col-span-2">
                <x-ui.empty-state icono="building" titulo="Sin sedes registradas" descripcion="Crea tu primera sede operativa." />
            </div>
        @endforelse
    </div>
@endsection

@push('modales')
    <x-ui.modal id="nueva-sede" titulo="Nueva sede" subtitulo="Se creará automáticamente el almacén, área y punto de venta inicial">
        <form method="POST" action="{{ route('sedes.store') }}" class="space-y-4">
            @csrf
            <x-ui.input name="nombre" label="Nombre de la sede" placeholder="Ej. Sede Sur" required />
            <div class="grid gap-3 sm:grid-cols-2">
                <x-ui.input name="codigo" label="Código único" placeholder="SUR" maxlength="20" required />
                <x-ui.input name="zona_horaria" label="Zona horaria" value="America/Lima" required />
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nueva-sede')">Cancelar</x-ui.button>
                <x-ui.button type="submit">Crear sede</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
@endpush
