<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'Panel') · {{ config('app.name') }}</title>
    <script>
        (function () {
            if (localStorage.getItem('fitnesscat-theme') === 'dark') {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="h-full bg-background font-body text-default-font antialiased">
@include('partials.carga', ['variante' => 'app'])
@php
    $vistaInicial = isset($resumen['vista_defecto']) ? $resumen['vista_defecto'] : 'admin';
@endphp
<div class="flex min-h-screen w-full gap-2 bg-background items-stretch mobile:flex-col"
     x-data="{ menuAbierto: false, vistaDashboard: @js($vistaInicial) }">

    <aside class="flex max-h-[calc(100vh-1.5rem)] w-64 flex-none flex-col items-start justify-between overflow-y-auto rounded-card bg-surface-low px-3 py-4 m-3 mobile:max-h-none mobile:w-full mobile:flex-none mobile:overflow-visible mobile:m-0">
        @include('partials.sidebar')
    </aside>

    <main class="flex flex-col items-start gap-6 bg-background px-8 py-8 grow min-w-0 mobile:px-4 mobile:py-4">
        <div class="w-full">
            <x-ui.flash />
            @php
                $estadoLicencia = request()->attributes->get('estado_licencia');
            @endphp
            @if (is_array($estadoLicencia) && ! empty($estadoLicencia['modo_solo_lectura']))
                <div class="flex w-full flex-wrap items-center justify-between gap-3 rounded-card bg-error-bg px-5 py-3.5 text-error-text" role="alert">
                    <div class="flex items-start gap-3">
                        <x-ui.icon name="warning" class="mt-0.5 flex-none text-[20px]" />
                        <div>
                            <p class="text-body-bold font-body-bold">Licencia local vencida · Modo solo lectura</p>
                            <p class="text-caption font-caption">Puedes consultar datos y reportes, pero los cambios están deshabilitados hasta renovar la licencia.</p>
                        </div>
                    </div>
                    @permiso('suscripcion.gestionar')
                        @if (Route::has('licencia.index'))
                            <a href="{{ route('licencia.index') }}"
                               class="rounded-pill bg-surface-lowest px-4 py-1.5 text-caption font-body-bold text-error-text transition hover:opacity-90">
                                Cargar licencia
                            </a>
                        @endif
                    @endpermiso
                </div>
            @elseif (is_array($estadoLicencia) && ! empty($estadoLicencia['aviso_vencimiento_proximo']))
                <div class="flex w-full flex-wrap items-center justify-between gap-3 rounded-card bg-alert-bg px-5 py-3.5 text-alert-text" role="status">
                    <div class="flex items-start gap-3">
                        <x-ui.icon name="warning" class="mt-0.5 flex-none text-[20px]" />
                        <div>
                            <p class="text-body-bold font-body-bold">Tu licencia local vence pronto</p>
                            <p class="text-caption font-caption">Quedan {{ $estadoLicencia['dias_restantes'] ?? 0 }} días (vence el {{ $estadoLicencia['expira_en'] ?? '—' }}).</p>
                        </div>
                    </div>
                    @permiso('suscripcion.gestionar')
                        @if (Route::has('licencia.index'))
                            <a href="{{ route('licencia.index') }}"
                               class="rounded-pill bg-surface-lowest px-4 py-1.5 text-caption font-body-bold text-alert-text transition hover:opacity-90">
                                Renovar licencia
                            </a>
                        @endif
                    @endpermiso
                </div>
            @endif
        </div>
        @hasSection('encabezado')
            @yield('encabezado')
        @endif
        @yield('contenido')

        <footer class="mt-auto w-full pt-4 text-caption font-caption text-subtext-color">
            FitnessCat v{{ config('fitnesscat.version') }} · modalidad {{ config('fitnesscat.modalidad') }}
        </footer>
    </main>
</div>

@stack('modales')
@stack('scripts')
@include('partials.paleta-busqueda')
<x-ui.toast />
</body>
</html>
