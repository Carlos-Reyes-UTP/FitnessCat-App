@extends('layouts.app')
@section('titulo', 'Categorías')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial · Catálogo</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Categorías</h1>
        </div>
        <x-ui.button @click="$dispatch('abrir-modal', 'nueva-categoria')">Nueva categoría</x-ui.button>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-catalogo')

    <div class="grid w-full gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($categorias as $cat)
            <article class="card-enter flex items-center justify-between gap-3 rounded-card bg-surface-lowest px-5 py-4">
                <div class="min-w-0">
                    <h2 class="truncate text-body-bold font-body-bold text-default-font">{{ $cat->nombre }}</h2>
                    <p class="text-caption font-caption text-subtext-color">{{ $cat->productos_count }} productos</p>
                </div>
                <button type="button" @click="$dispatch('abrir-modal', 'editar-cat-{{ $cat->id }}')"
                        class="rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font cursor-pointer hover:bg-surface-container">
                    Editar
                </button>
            </article>

            @push('modales')
                <x-ui.modal id="editar-cat-{{ $cat->id }}" titulo="Editar categoría">
                    <form method="POST" action="{{ route('categorias.update', $cat->id) }}" class="space-y-4">
                        @csrf
                        @method('PUT')
                        <x-ui.input name="nombre" label="Nombre" :value="$cat->nombre" required />
                        <div class="flex justify-end gap-2 pt-2">
                            <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-cat-{{ $cat->id }}')">Cancelar</x-ui.button>
                            <x-ui.button type="submit">Guardar</x-ui.button>
                        </div>
                    </form>
                </x-ui.modal>
            @endpush
        @empty
            <div class="sm:col-span-2 lg:col-span-3">
                <x-ui.empty-state icono="box" titulo="Sin categorías" descripcion="Crea categorías como Bebidas, Suplementos o Accesorios." />
            </div>
        @endforelse
    </div>
@endsection

@push('modales')
    <x-ui.modal id="nueva-categoria" titulo="Nueva categoría" subtitulo="Organiza los productos de tu tienda">
        <form method="POST" action="{{ route('categorias.store') }}" class="space-y-4">
            @csrf
            <x-ui.input name="nombre" label="Nombre de la categoría" placeholder="Ej. Bebidas" required />
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nueva-categoria')">Cancelar</x-ui.button>
                <x-ui.button type="submit">Crear categoría</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
@endpush
