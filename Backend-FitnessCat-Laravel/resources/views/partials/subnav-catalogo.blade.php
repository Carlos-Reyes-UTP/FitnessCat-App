<nav aria-label="Secciones de inventario" class="fc-subnav inline-flex max-w-full flex-wrap items-center gap-1 rounded-pill bg-surface-low p-1">
    @permiso('precios.cambiar', 'inventario.ingresar')
        @funcion('ventas')
            <a href="{{ route('productos.index') }}"
               @if (request()->routeIs('productos.*')) aria-current="page" @endif
               class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
                Productos y stock
            </a>
        @endfuncion
    @endpermiso

    @permiso('inventario.ingresar', 'ingresos.ver')
        @funcion('inventario')
            <a href="{{ route('compras.index') }}"
               @if (request()->routeIs('compras.*')) aria-current="page" @endif
               class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
                Compras
            </a>
        @endfuncion
    @endpermiso

    @permiso('inventario.ver', 'inventario.ingresar')
        @funcion('movimientos_detallados')
            <a href="{{ route('inventario.movimientos') }}"
               @if (request()->routeIs('inventario.movimientos')) aria-current="page" @endif
               class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
                Movimientos
            </a>
        @endfuncion
    @endpermiso
</nav>
