@extends('layouts.app')
@section('titulo', 'Puntos de venta')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Equipo y Sedes</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Puntos de venta</h1>
        </div>
        <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-pv')">Nuevo punto de venta</x-ui.button>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-equipo')

    <x-ui.table :headers="['Nombre', 'Sede / Área', 'Almacén', 'Habilitado para', 'Estado', 'Acciones']">
        @forelse ($puntosVenta as $pv)
            <tr>
                <td class="px-6 py-4 text-body-bold font-body-bold text-default-font">{{ $pv->nombre }}</td>
                <td class="px-6 py-4 text-caption font-caption text-subtext-color">
                    {{ $pv->sede?->nombre }} · {{ $pv->area?->nombre ?? '—' }}
                </td>
                <td class="px-6 py-4 text-caption font-caption text-subtext-color">{{ $pv->almacen?->nombre ?? '—' }}</td>
                <td class="px-6 py-4">
                    <div class="flex flex-wrap gap-1.5">
                        @if ($pv->vende_membresias)
                            <x-ui.badge tono="azul">Membresías</x-ui.badge>
                        @endif
                        @if ($pv->vende_productos)
                            <x-ui.badge tono="gris">Productos</x-ui.badge>
                        @endif
                    </div>
                </td>
                <td class="px-6 py-4">
                    @if ($pv->activo)
                        <x-ui.badge tono="verde">Activo</x-ui.badge>
                    @else
                        <x-ui.badge tono="rojo">Inactivo</x-ui.badge>
                    @endif
                </td>
                <td class="px-6 py-4">
                    <form method="POST" action="{{ route('puntos-venta.estado', $pv->id) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="rounded-pill bg-surface-low px-3.5 py-1 text-caption font-caption text-default-font hover:bg-surface-container">
                            {{ $pv->activo ? 'Desactivar' : 'Activar' }}
                        </button>
                    </form>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="p-6">
                    <x-ui.empty-state icono="cart" titulo="Sin puntos de venta" descripcion="Crea un punto de venta para operar caja y ventas." />
                </td>
            </tr>
        @endforelse
    </x-ui.table>
@endsection

@push('modales')
    <x-ui.modal id="nuevo-pv" titulo="Nuevo punto de venta" subtitulo="Vincula sede, área y almacén de despacho">
        <form method="POST" action="{{ route('puntos-venta.store') }}" class="space-y-4" x-data="{ vendeProductos: true }">
            @csrf
            <x-ui.input name="nombre" label="Nombre" placeholder="Ej. Cafetería Piso 1" required />

            <x-ui.select name="sede_id" label="Sede" required>
                @foreach ($sedes as $s)
                    <option value="{{ $s->id }}">{{ $s->nombre }}</option>
                @endforeach
            </x-ui.select>

            <x-ui.select name="area_id" label="Área" required>
                @foreach ($sedes as $s)
                    @foreach ($s->areas as $a)
                        <option value="{{ $a->id }}">{{ $s->codigo }} · {{ $a->nombre }}</option>
                    @endforeach
                @endforeach
            </x-ui.select>

            <div class="grid gap-3 sm:grid-cols-2">
                <x-ui.switch name="vende_membresias" label="Vende membresías" :checked="true" />
                <label class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3.5">
                    <span class="text-body-bold font-body-bold text-default-font">Vende productos</span>
                    <input type="checkbox" name="vende_productos" value="1" x-model="vendeProductos" class="size-5 accent-brand-primary">
                </label>
            </div>

            <div x-show="vendeProductos">
                <x-ui.select name="almacen_id" label="Almacén de despacho">
                    @foreach ($sedes as $s)
                        @foreach ($s->almacenes as $al)
                            <option value="{{ $al->id }}">{{ $s->codigo }} · {{ $al->nombre }}</option>
                        @endforeach
                    @endforeach
                </x-ui.select>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-pv')">Cancelar</x-ui.button>
                <x-ui.button type="submit">Crear punto de venta</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
@endpush
