@extends('layouts.guest')
@section('titulo', 'Seleccionar organización')
@section('ancho', 'max-w-lg')

@section('contenido')
    <div class="mb-5">
        <h1 class="text-title-large font-title-large text-default-font">Elige tu organización</h1>
        <p class="mt-1 text-body font-body text-subtext-color">Tu cuenta pertenece a más de un gimnasio. Selecciona con cuál deseas trabajar.</p>
    </div>

    <div class="space-y-3">
        @foreach ($personales as $p)
            <form method="POST" action="{{ route('organizaciones.guardar') }}">
                @csrf
                <input type="hidden" name="organizacion_id" value="{{ $p->organizacion_id }}">
                <button type="submit"
                        class="flex w-full items-center justify-between gap-4 rounded-card bg-surface-low p-4 text-left cursor-pointer transition hover:bg-surface-container">
                    <div>
                        <p class="text-body-bold font-body-bold text-default-font">{{ $p->organizacion->nombre }}</p>
                        <p class="mt-0.5 font-mono text-caption text-subtext-color">{{ $p->organizacion->identificador }}</p>
                        @if ($p->asignacionesRoles->isNotEmpty())
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($p->asignacionesRoles->pluck('rol.nombre')->filter()->unique() as $rol)
                                    <x-ui.badge tono="azul">{{ $rol }}</x-ui.badge>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <x-ui.icon name="arrow_right" class="text-subtext-color" />
                </button>
            </form>
        @endforeach
    </div>

    <form method="POST" action="{{ route('logout') }}" class="mt-6 border-t border-solid border-surface-high pt-4 text-center">
        @csrf
        <button type="submit" class="text-caption font-caption text-subtext-color hover:text-default-font">Cerrar sesión</button>
    </form>
@endsection
