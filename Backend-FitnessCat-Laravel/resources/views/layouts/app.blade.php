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
</body>
</html>
