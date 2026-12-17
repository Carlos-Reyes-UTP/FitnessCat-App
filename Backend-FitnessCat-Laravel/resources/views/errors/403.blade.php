@extends('layouts.guest')
@section('titulo', 'Acceso denegado')

@section('contenido')
    <div class="text-center">
        <span class="mx-auto mb-4 grid size-14 place-items-center rounded-pill bg-error-bg text-error-text">
            <x-ui.icon name="shield" class="text-[26px]" />
        </span>
        <p class="text-caption font-label-medium uppercase tracking-widest text-subtext-color">Error 403</p>
        <h1 class="mt-1 text-title-large font-title-large text-default-font">No tienes permisos suficientes</h1>
        <p class="mt-2 text-body font-body text-subtext-color">
            {{ $exception->getMessage() ?: 'Tu rol actual no tiene acceso a esta sección.' }}
        </p>
        <div class="mt-6 flex justify-center">
            <x-ui.button :href="route('dashboard')">Ir al Dashboard</x-ui.button>
        </div>
    </div>
@endsection
