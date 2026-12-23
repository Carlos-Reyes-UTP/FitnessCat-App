<nav aria-label="Secciones de sedes e infraestructura" class="flex w-full flex-wrap items-center gap-2">
    @permiso('roles.gestionar')
        @if (Route::has('organizacion.index'))
            <a href="{{ route('organizacion.index') }}"
               @if (request()->routeIs('organizacion.*')) aria-current="page" @endif
               @class([
                   'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
                   'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('organizacion.*'),
                   'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('organizacion.*'),
               ])>
                Organización
            </a>
        @endif
    @endpermiso

    @permiso('roles.gestionar', 'personal.gestionar')
        <a href="{{ route('sedes.index') }}"
           @if (request()->routeIs('sedes.*')) aria-current="page" @endif
           @class([
               'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
               'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('sedes.*'),
               'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('sedes.*'),
           ])>
            Sedes
        </a>
    @endpermiso

    @permiso('personal.gestionar', 'roles.gestionar')
        @funcion('gestion_areas')
            <a href="{{ route('areas.index') }}"
               @if (request()->routeIs('areas.*')) aria-current="page" @endif
               @class([
                   'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
                   'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('areas.*'),
                   'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('areas.*'),
               ])>
                Áreas
            </a>
        @endfuncion
    @endpermiso

    @permiso('inventario.ver', 'inventario.ingresar')
        <a href="{{ route('almacenes.index') }}"
           @if (request()->routeIs('almacenes.*')) aria-current="page" @endif
           @class([
               'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
               'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('almacenes.*'),
               'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('almacenes.*'),
           ])>
            Almacenes
        </a>
    @endpermiso

    @permiso('personal.gestionar', 'roles.gestionar', 'precios.cambiar')
        <a href="{{ route('puntos-venta.index') }}"
           @if (request()->routeIs('puntos-venta.*')) aria-current="page" @endif
           @class([
               'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
               'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('puntos-venta.*'),
               'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('puntos-venta.*'),
           ])>
            Puntos de venta
        </a>
    @endpermiso
</nav>
