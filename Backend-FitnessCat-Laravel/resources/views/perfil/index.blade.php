@extends('layouts.app')
@section('titulo', 'Mi perfil')

@section('encabezado')
    <div class="flex flex-col items-start gap-0.5">
        <x-ui.breadcrumbs :items="[['label' => 'Dashboard', 'url' => route('dashboard')], ['label' => 'Mi perfil']]" />
        <h1 class="text-headline-small font-headline-small text-default-font">Mi perfil y seguridad</h1>
        <p class="text-caption font-caption text-subtext-color">Administra tus datos personales, roles asignados y contraseña de acceso.</p>
    </div>
@endsection

@section('contenido')
    <div class="grid w-full gap-6 lg:grid-cols-3">
        <x-ui.card titulo="Acceso en esta organización">
            <div class="flex items-center gap-3.5">
                <span class="grid size-12 place-items-center rounded-pill bg-brand-primary text-title-medium font-title-medium text-on-brand-primary">
                    {{ strtoupper(mb_substr($usuario->nombre, 0, 1)) }}
                </span>
                <div>
                    <p class="text-body-bold font-body-bold text-default-font">{{ $usuario->nombre }}</p>
                    <p class="text-caption font-caption text-subtext-color">{{ $usuario->correo }}</p>
                </div>
            </div>

            <div class="mt-5 space-y-4 border-t border-solid border-surface-high pt-4">
                <div>
                    <p class="mb-1.5 text-caption font-caption text-subtext-color">Roles asignados</p>
                    <div class="flex flex-wrap gap-1.5">
                        @forelse ($personal?->asignacionesRoles->pluck('rol.nombre')->filter()->unique() ?? [] as $rol)
                            <x-ui.badge tono="azul">{{ $rol }}</x-ui.badge>
                        @empty
                            <span class="text-caption font-caption text-subtext-color">Sin roles asignados</span>
                        @endforelse
                    </div>
                </div>

                <div>
                    <p class="mb-1.5 text-caption font-caption text-subtext-color">Sedes autorizadas</p>
                    @if ($personal?->organizacion?->sedes?->count() <= 1 && $personal?->organizacion?->sedes?->first())
                        <x-ui.badge>{{ $personal->organizacion->sedes->first()->nombre }}</x-ui.badge>
                    @elseif ($personal?->tieneAccesoATodasLasSedes())
                        <x-ui.badge tono="verde">Todas las sedes de la organización</x-ui.badge>
                    @else
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($personal?->sedes ?? [] as $sede)
                                <x-ui.badge>{{ $sede->nombre }}</x-ui.badge>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </x-ui.card>

        <div class="space-y-6 lg:col-span-2">
            <x-ui.card titulo="Datos personales">
                <form method="POST" action="{{ route('perfil.actualizar') }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input name="nombre" label="Nombre completo" :value="$usuario->nombre" required />
                        <x-ui.input name="correo" label="Correo electrónico" type="email" :value="$usuario->correo" required />
                    </div>
                    <div class="flex justify-end">
                        <x-ui.button type="submit">Guardar cambios</x-ui.button>
                    </div>
                </form>
            </x-ui.card>

            <x-ui.card titulo="Cambiar contraseña" subtitulo="Usa al menos 8 caracteres combinando mayúsculas, minúsculas, números y símbolos.">
                <form method="POST" action="{{ route('perfil.contrasena') }}" class="space-y-4">
                    @csrf
                    <x-ui.input name="contrasena_actual" label="Contraseña actual" type="password" required />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input name="contrasena_nueva" label="Nueva contraseña" type="password" required />
                        <x-ui.input name="contrasena_nueva_confirmation" label="Confirmar nueva contraseña" type="password" required />
                    </div>
                    <div class="flex justify-end">
                        <x-ui.button type="submit" variant="tonal">Actualizar contraseña</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        </div>
    </div>
@endsection
