<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="min-h-dvh">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'POS') · {{ config('app.name') }}</title>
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
<body class="flex min-h-dvh flex-col bg-background font-body text-default-font antialiased lg:h-dvh lg:overflow-hidden">
    @include('partials.carga', ['variante' => 'pos'])
    @include('partials.saltar-contenido')
    <header class="flex h-14 shrink-0 items-center justify-between border-b border-solid border-surface-high bg-surface-lowest px-4">
        <div class="flex items-center gap-3">
            <nav aria-label="Navegación del punto de venta">
                <a href="{{ route('dashboard') }}" class="inline-flex h-9 items-center gap-1.5 rounded-pill bg-surface-low px-3.5 text-caption font-caption text-default-font hover:bg-surface-container">
                    <x-ui.icon name="arrow_left" class="text-[16px]" />
                    <span>Volver</span>
                </a>
            </nav>
            <h1 class="text-title-medium font-title-medium text-default-font">@yield('titulo_barra', 'Punto de Venta')</h1>
        </div>
        <div class="flex items-center gap-2">
            @yield('barra_derecha')
            <button type="button" x-data @click="$store.tema.alternar()"
                    :aria-pressed="$store.tema.esOscuroActual() ? 'true' : 'false'"
                    class="inline-flex size-9 items-center justify-center rounded-pill bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font"
                    title="Cambiar tema" aria-label="Cambiar tema">
                <span class="material-symbols-rounded text-[18px]" aria-hidden="true" x-text="$store.tema.esOscuroActual() ? 'light_mode' : 'dark_mode'">dark_mode</span>
            </button>
        </div>
    </header>
    <main id="contenido-principal" class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-5 lg:overflow-hidden">
        @if (! session('ultima_venta') || session('error') || (isset($errors) && $errors->any()))
            <x-ui.flash />
        @endif
        @yield('contenido')
    </main>
@stack('scripts')
<x-ui.toast />
</body>
</html>
