@extends('layouts.guest')
@section('titulo', 'Error interno')

@section('contenido')
    <div class="text-center">
        <span class="mx-auto mb-4 grid size-14 place-items-center rounded-pill bg-error-bg text-error-text">
            <x-ui.icon name="error" class="text-[26px]" />
        </span>
        <p class="text-caption font-label-medium uppercase tracking-widest text-subtext-color">Error 500</p>
        <h1 class="mt-1 text-title-large font-title-large text-default-font">Ocurrió un problema inesperado</h1>
        <p class="mt-2 text-body font-body text-subtext-color">No pudimos completar esta operación. Si persiste, contacta al administrador.</p>
        <div class="mt-6 flex justify-center">
            <x-ui.button :href="url('/')">Ir al inicio</x-ui.button>
        </div>
    </div>
@endsection
