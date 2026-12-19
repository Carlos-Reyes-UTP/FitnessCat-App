<div class="flex w-full flex-wrap items-center gap-2">
    @permiso('precios.cambiar', 'inventario.ingresar')
        @funcion('ventas')
            <a href="{{ route('productos.index') }}"
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('productos.*'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('productos.*'),
               ])>
                Productos
            </a>
            <a href="{{ route('categorias.index') }}"
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('categorias.*'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('categorias.*'),
               ])>
                Categorías
            </a>
        @endfuncion
    @endpermiso

    @permiso('inventario.ver', 'inventario.ingresar')
        @funcion('inventario')
            <a href="{{ route('inventario.index') }}"
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('inventario.index'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('inventario.index'),
               ])>
                Existencias
            </a>
        @endfuncion

        @funcion('movimientos_detallados')
            <a href="{{ route('inventario.movimientos') }}"
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('inventario.movimientos'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('inventario.movimientos'),
               ])>
                Movimientos
            </a>
        @endfuncion
    @endpermiso

    @permiso('inventario.ingresar')
        @funcion('inventario')
            <a href="{{ route('inventario.movimientos.crear') }}"
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('inventario.movimientos.crear'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('inventario.movimientos.crear'),
               ])>
                Registrar movimiento
            </a>
        @endfuncion
    @endpermiso
    @permiso('inventario.ingresar', 'ingresos.ver')
        @funcion('inventario')
            <a href="{{ route('compras.index') }}" @class([
                'rounded-pill px-4 py-2 text-caption font-caption transition',
                'bg-brand-primary text-on-brand-primary' => request()->routeIs('compras.*'),
                'bg-surface-lowest text-subtext-color hover:bg-surface-container' => !request()->routeIs('compras.*'),
            ])>Compras y margen</a>
        @endfuncion
    @endpermiso
</div>
