<nav aria-label="Secciones de sedes e infraestructura" class="fc-subnav inline-flex max-w-full flex-wrap items-center gap-1 rounded-pill bg-surface-low p-1">
    @permiso('roles.gestionar')
        @if (Route::has('organizacion.index'))
            <a href="{{ route('organizacion.index') }}"
               @if (request()->routeIs('organizacion.*')) aria-current="page" @endif
               class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
                Organización
            </a>
        @endif
    @endpermiso

    @permiso('roles.gestionar', 'personal.gestionar')
        <a href="{{ route('sedes.index') }}"
           @if (request()->routeIs('sedes.*')) aria-current="page" @endif
           class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
            Sedes
        </a>
    @endpermiso

    @permiso('personal.gestionar', 'roles.gestionar')
        @funcion('gestion_areas')
            <a href="{{ route('areas.index') }}"
               @if (request()->routeIs('areas.*')) aria-current="page" @endif
               class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
                Áreas
            </a>
        @endfuncion
    @endpermiso

    @permiso('inventario.ver', 'inventario.ingresar')
        <a href="{{ route('almacenes.index') }}"
           @if (request()->routeIs('almacenes.*')) aria-current="page" @endif
           class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
            Almacenes
        </a>
    @endpermiso

    @permiso('personal.gestionar', 'roles.gestionar', 'precios.cambiar')
        <a href="{{ route('puntos-venta.index') }}"
           @if (request()->routeIs('puntos-venta.*')) aria-current="page" @endif
           class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
            Puntos de venta
        </a>
    @endpermiso
</nav>
