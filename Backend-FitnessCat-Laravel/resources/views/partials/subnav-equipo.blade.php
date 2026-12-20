<div class="flex w-full flex-wrap items-center gap-2">
    @permiso('personal.gestionar', 'roles.gestionar')
        <a href="{{ route('personal.index') }}"
           @class([
               'rounded-pill px-4 py-2 text-caption font-caption transition',
               'bg-brand-primary text-on-brand-primary' => request()->routeIs('personal.*'),
               'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('personal.*'),
           ])>
            Personal
        </a>
    @endpermiso

    @permiso('personal.gestionar')
        <a href="{{ route('horarios.index') }}"
           @class([
               'rounded-pill px-4 py-2 text-caption font-caption transition',
               'bg-brand-primary text-on-brand-primary' => request()->routeIs('horarios.*'),
               'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('horarios.*'),
           ])>
            Horarios
        </a>
    @endpermiso

    @permiso('roles.gestionar')
        <a href="{{ route('roles.index') }}"
           @class([
               'rounded-pill px-4 py-2 text-caption font-caption transition',
               'bg-brand-primary text-on-brand-primary' => request()->routeIs('roles.*'),
               'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('roles.*'),
           ])>
            Roles y permisos
        </a>
    @endpermiso

    @permiso('roles.gestionar', 'personal.gestionar')
        <a href="{{ route('sedes.index') }}"
           @class([
               'rounded-pill px-4 py-2 text-caption font-caption transition',
               'bg-brand-primary text-on-brand-primary' => request()->routeIs('sedes.*'),
               'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('sedes.*'),
           ])>
            Sedes
        </a>
    @endpermiso

    @permiso('personal.gestionar', 'roles.gestionar')
        @funcion('gestion_areas')
            <a href="{{ route('areas.index') }}"
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('areas.*'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('areas.*'),
               ])>
                Áreas
            </a>
        @endfuncion
    @endpermiso

    @permiso('personal.gestionar', 'roles.gestionar', 'precios.cambiar')
        <a href="{{ route('puntos-venta.index') }}"
           @class([
               'rounded-pill px-4 py-2 text-caption font-caption transition',
               'bg-brand-primary text-on-brand-primary' => request()->routeIs('puntos-venta.*'),
               'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('puntos-venta.*'),
           ])>
            Puntos de venta
        </a>
    @endpermiso

    @permiso('inventario.ver', 'inventario.ingresar')
        <a href="{{ route('almacenes.index') }}"
           @class([
               'rounded-pill px-4 py-2 text-caption font-caption transition',
               'bg-brand-primary text-on-brand-primary' => request()->routeIs('almacenes.*'),
               'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('almacenes.*'),
           ])>
            Almacenes
        </a>
    @endpermiso
</div>
