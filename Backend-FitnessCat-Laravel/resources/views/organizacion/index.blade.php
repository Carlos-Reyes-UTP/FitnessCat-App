@extends('layouts.app')
@section('titulo', 'Mi gimnasio')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Configuración · Sedes e infraestructura</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Mi gimnasio</h1>
        </div>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-configuracion')

    <div class="grid w-full grid-cols-12 items-start gap-6 mobile:grid-cols-1">
        {{-- Datos del gimnasio --}}
        <div class="col-span-7 mobile:col-span-1">
            <x-ui.card titulo="Datos del gimnasio" subtitulo="Información general y moneda operativa">
                <form method="POST" action="{{ route('organizacion.update') }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <x-ui.input name="nombre" label="Nombre comercial" :value="$organizacion->nombre" required />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input name="identificador" label="Nombre corto" :value="$organizacion->identificador" hint="Sin espacios, usado para identificar tu gimnasio." required />
                        <x-ui.select name="moneda" label="Moneda" :value="$organizacion->moneda" :options="[
                            'PEN' => 'Soles (PEN)',
                            'USD' => 'Dólares (USD)',
                            'MXN' => 'Pesos mexicanos (MXN)',
                            'COP' => 'Pesos colombianos (COP)',
                            'ARS' => 'Pesos argentinos (ARS)',
                            'CLP' => 'Pesos chilenos (CLP)',
                        ]" required />
                    </div>
                    <x-ui.input name="ruta_logo" label="URL o ruta del logo (opcional)" :value="$organizacion->ruta_logo"
                                placeholder="https://.../logo.png o /images/logo.png" />
                    <div class="flex justify-end pt-2">
                        <x-ui.button type="submit">Guardar cambios</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        </div>

        {{-- Resumen de la licencia del sistema --}}
        <div class="col-span-5 mobile:col-span-1">
            <x-ui.card titulo="Licencia del sistema" subtitulo="Funciones habilitadas en tu instalación">
                <div class="flex items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3.5">
                    <div>
                        <p class="text-body-bold font-body-bold text-default-font">
                            {{ ! empty($plan['nivel']) ? 'Plan '.ucfirst($plan['nivel']) : 'Sin plan' }}
                        </p>
                        <p class="text-caption font-caption text-subtext-color">
                            Modalidad: {{ ucfirst($plan['modalidad'] ?? config('fitnesscat.modalidad')) }}
                            · {{ ! empty($plan['en_prueba']) ? 'Prueba activa' : (! empty($plan['nivel']) ? 'Plan vigente' : 'Sin plan asignado') }}
                        </p>
                    </div>
                    @if (! empty($plan['en_prueba']))
                        <x-ui.badge tono="azul">Prueba activa</x-ui.badge>
                    @else
                        <x-ui.badge tono="verde">{{ ucfirst($plan['nivel'] ?? '—') }}</x-ui.badge>
                    @endif
                </div>

                @if (! empty($plan['funciones']))
                    <div class="mt-4">
                        <p class="mb-2 text-label-medium font-label-medium uppercase text-subtext-color">Funciones incluidas</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($plan['funciones'] as $fn)
                                <x-ui.badge tono="azul">{{ \App\Support\Etiquetas::funcion($fn) }}</x-ui.badge>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="mt-5 flex flex-col gap-2 border-t border-solid border-surface-high pt-4">
                    @permiso('suscripcion.gestionar')
                        @if (config('fitnesscat.modalidad') === 'local' && Route::has('licencia.index'))
                            <x-ui.button variant="outlined" :href="route('licencia.index')" class="w-full">
                                Estado de licencia local
                            </x-ui.button>
                        @elseif (config('fitnesscat.modalidad') === 'nube' && Route::has('suscripcion.index'))
                            <x-ui.button variant="outlined" :href="route('suscripcion.index')" class="w-full">
                                Gestionar suscripción
                            </x-ui.button>
                        @endif
                    @endpermiso
                    <x-ui.button variant="ghost" :href="route('planes.saas')" class="w-full">
                        Ver planes comerciales
                    </x-ui.button>
                </div>
            </x-ui.card>
        </div>
    </div>
@endsection
