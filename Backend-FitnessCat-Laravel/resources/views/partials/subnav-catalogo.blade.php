<nav aria-label="Secciones de inventario" class="flex w-full flex-wrap items-center gap-2">
    @permiso('precios.cambiar', 'inventario.ingresar')
        @funcion('ventas')
            <a href="{{ route('productos.index') }}"
               @if (request()->routeIs('productos.*')) aria-current="page" @endif
               @class([
                   'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
                   'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('productos.*'),
                   'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('productos.*'),
               ])>
                Productos y stock
            </a>
        @endfuncion
    @endpermiso

    @permiso('inventario.ingresar', 'ingresos.ver')
        @funcion('inventario')
            <a href="{{ route('compras.index') }}"
               @if (request()->routeIs('compras.*')) aria-current="page" @endif
               @class([
                   'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
                   'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('compras.*'),
                   'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('compras.*'),
               ])>
                Compras
            </a>
        @endfuncion
    @endpermiso

    @permiso('inventario.ver', 'inventario.ingresar')
        @funcion('movimientos_detallados')
            <a href="{{ route('inventario.movimientos') }}"
               @if (request()->routeIs('inventario.movimientos')) aria-current="page" @endif
               @class([
                   'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
                   'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('inventario.movimientos'),
                   'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('inventario.movimientos'),
               ])>
                Movimientos
            </a>
        @endfuncion
    @endpermiso
</nav>
