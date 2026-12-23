<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full mobile:overflow-x-hidden">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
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
<body class="min-h-full bg-background font-body text-default-font antialiased mobile:overflow-x-hidden">
@include('partials.carga', ['variante' => 'app'])
@include('partials.saltar-contenido')
@php
    $vistaInicial = isset($resumen['vista_defecto']) ? $resumen['vista_defecto'] : 'admin';
    $personalNav = request()->attributes->get('personal_actual');
    $menuNav = app(\App\Support\Menu::class);

    $definicionSlotsMovil = [
        [
            ['ruta' => 'dashboard', 'titulo' => 'Inicio', 'icono' => 'home', 'permisos' => [], 'funcion' => null, 'activas' => ['dashboard']],
            ['ruta' => 'asistencia.index', 'titulo' => 'Asistencia', 'icono' => 'schedule', 'permisos' => [], 'funcion' => null, 'activas' => ['asistencia.*', 'horarios.*']],
        ],
        [
            ['ruta' => 'acceso.index', 'titulo' => 'Acceso', 'icono' => 'qr', 'permisos' => ['accesos.registrar'], 'funcion' => 'acceso', 'activas' => ['acceso.*', 'accesos.*']],
            ['ruta' => 'reportes.ventas', 'titulo' => 'Reportes', 'icono' => 'chart', 'permisos' => ['ingresos.ver'], 'funcion' => 'ventas', 'activas' => ['reportes.*']],
            ['ruta' => 'socios.index', 'titulo' => 'Socios', 'icono' => 'users', 'permisos' => ['socios.registrar', 'socios.asignados'], 'funcion' => 'socios', 'activas' => ['socios.*', 'membresias.*', 'planes.*']],
        ],
        [
            ['ruta' => 'pagos.index', 'titulo' => 'Cobros', 'icono' => 'cash', 'permisos' => ['membresias.cobrar', 'ventas.cobrar', 'ingresos.ver'], 'funcion' => 'pagos', 'activas' => ['pagos.*', 'caja.*', 'ventas.*', 'devoluciones.*']],
            ['ruta' => 'pos.index', 'titulo' => 'POS', 'icono' => 'cart', 'permisos' => ['ventas.crear'], 'funcion' => 'ventas', 'activas' => ['pos.*']],
            ['ruta' => 'productos.index', 'titulo' => 'Productos', 'icono' => 'box', 'permisos' => ['precios.cambiar', 'inventario.ingresar'], 'funcion' => 'ventas', 'activas' => ['productos.*', 'categorias.*', 'inventario.*', 'compras.*']],
        ],
    ];

    $navMovilTabs = [];
    $rutasMovilUsadas = [];

    if ($personalNav !== null) {
        foreach ($definicionSlotsMovil as $candidatos) {
            foreach ($candidatos as $candidato) {
                if (in_array($candidato['ruta'], $rutasMovilUsadas, true)) {
                    continue;
                }
                if (! \Illuminate\Support\Facades\Route::has($candidato['ruta'])) {
                    continue;
                }
                if ($candidato['permisos'] !== [] && ! $personalNav->tieneAlgunPermiso($candidato['permisos'])) {
                    continue;
                }
                if ($candidato['funcion'] !== null && ! $menuNav->tieneFuncion($candidato['funcion'])) {
                    continue;
                }

                $activo = false;
                foreach ($candidato['activas'] as $patron) {
                    if (request()->routeIs($patron)) {
                        $activo = true;
                        break;
                    }
                }

                $rutasMovilUsadas[] = $candidato['ruta'];
                $navMovilTabs[] = [
                    'ruta' => $candidato['ruta'],
                    'titulo' => $candidato['titulo'],
                    'icono' => $candidato['icono'],
                    'url' => route($candidato['ruta']),
                    'activo' => $activo,
                ];
                break;
            }
        }
    }

    $mostrarNavInferior = count($navMovilTabs) >= 2;
@endphp
<div class="flex min-h-screen w-full gap-2 bg-background items-stretch mobile:flex-col mobile:overflow-x-clip"
     x-data="{ menuAbierto: false, vistaDashboard: @js($vistaInicial) }">

    <aside class="sticky top-3 self-start flex h-[calc(100dvh-1.5rem)] max-h-[calc(100dvh-1.5rem)] w-56 lg:w-64 flex-none flex-col items-start justify-between overflow-y-auto overscroll-contain rounded-card bg-surface-low px-3 py-4 m-3 mobile:static mobile:self-auto mobile:h-auto mobile:max-h-none mobile:w-full mobile:flex-none mobile:overflow-visible mobile:m-0 mobile:rounded-none mobile:px-4 mobile:py-2.5">
        @include('partials.sidebar', ['mostrarNavInferior' => $mostrarNavInferior])
    </aside>

    <dialog id="sidebar-drawer"
            closedby="any"
            aria-label="Menú de navegación"
            @abrir-menu-movil.window="menuAbierto = true; if (!$el.open) { $el.removeAttribute('data-closing'); $el.showModal(); }"
            @cerrar-menu-movil.window="window.closeTopLayer($el)"
            @cancel.prevent="window.closeTopLayer($el)"
            @close="menuAbierto = false"
            class="fc-drawer fc-drawer-left w-[min(20rem,84vw)] flex-col overflow-hidden bg-surface-low p-0 text-default-font shadow-2xl">
        <div class="flex shrink-0 items-center justify-between gap-3 px-4 py-3">
            <span class="text-title-medium font-title-medium text-default-font">FitnessCat</span>
            <button type="button"
                    @click="window.closeTopLayer($el.closest('dialog'))"
                    autofocus
                    aria-label="Cerrar menú"
                    class="flex size-9 shrink-0 cursor-pointer items-center justify-center rounded-pill bg-surface-lowest text-body-bold text-default-font hover:bg-surface-container">
                ✕
            </button>
        </div>
        <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-3 py-4">
            @include('partials.sidebar-contenido', ['enDrawer' => true])
        </div>
    </dialog>

    <main id="contenido-principal" class="flex flex-col items-start gap-6 bg-background px-5 py-6 lg:px-8 lg:py-8 grow min-w-0 mobile:px-4 mobile:pt-4 {{ $mostrarNavInferior ? 'mobile:pb-24' : 'mobile:pb-4' }}">
        <div class="w-full not-has-[>:not([hidden])]:hidden">
            <x-ui.flash />
            @php
                $local = config('fitnesscat.modalidad') === 'local';
                $estadoLicencia = request()->attributes->get('estado_licencia');
            @endphp
            @can('administrar-plataforma')
                <a class="text-brand-primary font-body-bold" href="{{ route('plataforma.index') }}">Administración comercial</a>
            @endcan
            @if (($estadoLicencia['estado'] ?? '') === 'gracia')
                <div class="mb-4 flex w-full flex-wrap items-center gap-3 rounded-card bg-alert-bg px-5 py-3.5 text-alert-text" role="alert">
                    <x-ui.icon name="warning" class="flex-none text-[20px]" />
                    <p class="text-body-bold font-body-bold">Tu periodo de servicio terminó. Renueva durante los días de gracia para evitar el modo de solo lectura.</p>
                </div>
            @endif
            @if (is_array($estadoLicencia) && ! empty($estadoLicencia['modo_solo_lectura']))
                <div class="flex w-full flex-wrap items-center justify-between gap-3 rounded-card bg-error-bg px-5 py-3.5 text-error-text" role="alert">
                    <div class="flex items-start gap-3">
                        <x-ui.icon name="warning" class="mt-0.5 flex-none text-[20px]" />
                        <div>
                            @if ($estadoLicencia['estado'] === 'suspendida')
                                <p class="text-body-bold font-body-bold">Suscripción suspendida</p>
                                <p class="text-caption font-caption">Consulta tu contrato y contacta con administración para recuperar el acceso.</p>
                            @else
                                <p class="text-body-bold font-body-bold">{{ $local ? 'Licencia local sin vigencia' : 'Suscripción sin vigencia' }} · Modo solo lectura</p>
                                <p class="text-caption font-caption">Puedes consultar datos y reportes, pero los cambios están deshabilitados hasta renovar la licencia.</p>
                            @endif
                        </div>
                    </div>
                    @permiso('suscripcion.gestionar')
                        @if (Route::has('licencia.index'))
                            <a href="{{ route($local ? 'licencia.index' : 'suscripcion.index') }}"
                               class="rounded-pill bg-surface-lowest px-4 py-1.5 text-caption font-body-bold text-error-text transition hover:opacity-90">
                                {{ $local ? 'Cargar licencia' : 'Ver suscripción' }}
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
    </main>

    @if ($mostrarNavInferior)
        @include('partials.nav-inferior-movil', ['tabs' => $navMovilTabs])
    @endif
</div>

@stack('modales')
@stack('scripts')
@include('partials.paleta-busqueda')
<x-ui.toast />
</body>
</html>
