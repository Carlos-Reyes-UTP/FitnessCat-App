<nav aria-label="Secciones de caja y cobros" class="fc-subnav inline-flex max-w-full flex-wrap items-center gap-1 rounded-pill bg-surface-low p-1">
    @permiso('caja.operar', 'ingresos.ver')
        @funcion('cierre_caja')
            <a href="{{ route('caja.index') }}"
               @if (request()->routeIs('caja.*')) aria-current="page" @endif
               class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
                Caja y turnos
            </a>
        @endfuncion
    @endpermiso

    @permiso('membresias.cobrar', 'ventas.cobrar', 'ingresos.ver')
        @funcion('pagos')
            <a href="{{ route('pagos.index') }}"
               @if (request()->routeIs('pagos.*')) aria-current="page" @endif
               class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
                Cobros y pagos
            </a>
        @endfuncion
    @endpermiso

    @permiso('ventas.crear', 'ventas.cobrar', 'ingresos.ver')
        @funcion('ventas')
            <a href="{{ route('ventas.index') }}"
               @if (request()->routeIs('ventas.*')) aria-current="page" @endif
               class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
                Ventas
            </a>
        @endfuncion
    @endpermiso
</nav>
