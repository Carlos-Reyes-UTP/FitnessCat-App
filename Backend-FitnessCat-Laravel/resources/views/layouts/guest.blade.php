<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo', 'Acceso') · {{ config('app.name') }}</title>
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
<body class="min-h-full bg-background font-body text-default-font antialiased">
    @include('partials.carga', ['variante' => 'guest'])
    @hasSection('fullbleed')
        @yield('fullbleed')
    @else
        <div class="relative flex min-h-screen flex-col items-center justify-center p-4 sm:p-6">
            <button type="button" x-data @click="$store.tema.alternar()"
                    class="fixed right-4 top-4 inline-flex size-10 items-center justify-center rounded-pill bg-surface-low text-subtext-color transition hover:bg-surface-container hover:text-default-font"
                    title="Cambiar tema" aria-label="Cambiar tema">
                <x-ui.icon name="moon" class="text-[18px]" />
            </button>

            <div class="w-full @yield('ancho', 'max-w-md')">
                <div class="mb-6 text-center">
                    <a href="{{ route('login') }}" class="text-title-large font-title-large text-default-font">
                        FitnessCat
                    </a>
                </div>
                <div class="card-enter rounded-card bg-surface-lowest p-7 sm:p-8">
                    <x-ui.flash />
                    @yield('contenido')
                </div>
                <p class="mt-6 text-center text-caption font-caption text-subtext-color">
                    FitnessCat v{{ config('fitnesscat.version') }} · {{ config('fitnesscat.modalidad') }}
                </p>
            </div>
        </div>
    @endif
@stack('scripts')
<x-ui.toast />
</body>
</html>
