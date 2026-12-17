@extends('layouts.guest')
@section('titulo', 'Sesión expirada')

@section('contenido')
    <div class="text-center">
        <span class="mx-auto mb-4 grid size-14 place-items-center rounded-pill bg-alert-bg text-alert-text">
            <x-ui.icon name="warning" class="text-[26px]" />
        </span>
        <p class="text-caption font-label-medium uppercase tracking-widest text-subtext-color">Error 419</p>
        <h1 class="mt-1 text-title-large font-title-large text-default-font">Tu sesión expiró</h1>
        <p class="mt-2 text-body font-body text-subtext-color">Por seguridad, el formulario caducó tras un tiempo de inactividad.</p>
        <div class="mt-6 flex justify-center">
            <x-ui.button :href="route('login')">Iniciar sesión</x-ui.button>
        </div>
    </div>
@endsection
