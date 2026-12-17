@extends('layouts.guest')
@section('titulo', 'Página no encontrada')

@section('contenido')
    <div class="text-center">
        <span class="mx-auto mb-4 grid size-14 place-items-center rounded-pill bg-surface-container text-default-font">
            <x-ui.icon name="search" class="text-[26px]" />
        </span>
        <p class="text-caption font-label-medium uppercase tracking-widest text-subtext-color">Error 404</p>
        <h1 class="mt-1 text-title-large font-title-large text-default-font">Página no encontrada</h1>
        <p class="mt-2 text-body font-body text-subtext-color">La ruta que intentas abrir no existe o fue movida.</p>
        <div class="mt-6 flex justify-center">
            <x-ui.button :href="url('/')">Volver al inicio</x-ui.button>
        </div>
    </div>
@endsection
