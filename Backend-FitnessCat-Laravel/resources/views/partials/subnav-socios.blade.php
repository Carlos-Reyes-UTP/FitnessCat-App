<nav aria-label="Secciones de socios" class="fc-subnav inline-flex max-w-full flex-wrap items-center gap-1 rounded-pill bg-surface-low p-1">
    @permiso('socios.registrar', 'socios.asignados')
        @funcion('socios')
            <a href="{{ route('socios.index') }}"
               @if (request()->routeIs('socios.*')) aria-current="page" @endif
               class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
                Socios
            </a>
        @endfuncion
    @endpermiso

    @permiso('membresias.renovar', 'membresias.cobrar', 'socios.asignados')
        @funcion('membresias')
            <a href="{{ route('membresias.index') }}"
               @if (request()->routeIs('membresias.*')) aria-current="page" @endif
               class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
                Membresías
            </a>
        @endfuncion
    @endpermiso

    @permiso('precios.cambiar')
        @funcion('membresias')
            <a href="{{ route('planes.index') }}"
               @if (request()->routeIs('planes.*')) aria-current="page" @endif
               class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
                Planes y reglas
            </a>
        @endfuncion
    @endpermiso
</nav>
