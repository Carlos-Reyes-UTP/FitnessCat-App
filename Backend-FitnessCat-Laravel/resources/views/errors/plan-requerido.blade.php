@extends('layouts.guest')
@section('titulo', 'Mejora tu plan')
@section('marca_href', request()->hasSession() && auth()->check() && Route::has('dashboard') ? route('dashboard') : route('login'))

@section('contenido')
    <div class="text-center">
        <span class="mx-auto mb-4 grid size-14 place-items-center rounded-pill bg-secondary-container text-on-secondary-container">
            <x-ui.icon name="star" class="text-[26px]" />
        </span>
        <p class="text-caption font-label-medium uppercase tracking-widest text-subtext-color">Función no incluida</p>
        <h1 class="mt-1 text-title-large font-title-large text-default-font">Mejora tu licencia para usar esta herramienta</h1>
        <p class="mt-2 text-body font-body text-subtext-color">
            {{ $mensaje ?? 'Tu plan comercial actual no incluye esta funcionalidad.' }}
        </p>
        @if (! empty($funcion))
            <p class="mt-3 inline-block rounded-pill bg-surface-low px-3 py-1 text-caption text-subtext-color">
                Función requerida: {{ \App\Support\Etiquetas::funcion($funcion) }}
            </p>
        @endif
        <p class="mt-4 text-caption font-caption text-subtext-color">
            @if (config('fitnesscat.modalidad') === 'local')
                Instalación local: solicita una clave de licencia superior al proveedor para desbloquear esta función.
            @else
                Modalidad nube: puedes comparar los planes disponibles y actualizar tu suscripción.
            @endif
        </p>
        @php
            $esLocal = config('fitnesscat.modalidad') === 'local';
            $personalActual = request()->attributes->get('personal_actual');
            $puedeGestionarLicencia = $personalActual === null || $personalActual->tieneAlgunPermiso(['suscripcion.gestionar']);
            $mostrarCtaLicenciaLocal = $esLocal && $puedeGestionarLicencia && Route::has('licencia.index');
            $mostrarCtaPlanesNube = ! $esLocal && Route::has('planes.saas');
        @endphp
        <div class="mt-6 flex flex-wrap justify-center gap-2">
            @if ($mostrarCtaLicenciaLocal)
                <x-ui.button :href="route('licencia.index')">Gestionar licencia</x-ui.button>
            @elseif ($mostrarCtaPlanesNube)
                <x-ui.button :href="route('planes.saas')">Ver licencias disponibles</x-ui.button>
            @endif
            <x-ui.button :variant="($mostrarCtaLicenciaLocal || $mostrarCtaPlanesNube) ? 'outlined' : 'primary'" :href="route('dashboard')">Volver al Dashboard</x-ui.button>
        </div>
    </div>
@endsection
