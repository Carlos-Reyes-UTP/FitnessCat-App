<nav aria-label="Secciones de caja y cobros" class="flex w-full flex-wrap items-center gap-2">
    @permiso('caja.operar', 'ingresos.ver')
        @funcion('cierre_caja')
            <a href="{{ route('caja.index') }}"
               @if (request()->routeIs('caja.*')) aria-current="page" @endif
               @class([
                   'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
                   'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('caja.*'),
                   'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('caja.*'),
               ])>
                Caja y turnos
            </a>
        @endfuncion
    @endpermiso

    @permiso('membresias.cobrar', 'ventas.cobrar', 'ingresos.ver')
        @funcion('pagos')
            <a href="{{ route('pagos.index') }}"
               @if (request()->routeIs('pagos.*')) aria-current="page" @endif
               @class([
                   'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
                   'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('pagos.*'),
                   'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('pagos.*'),
               ])>
                Cobros y pagos
            </a>
        @endfuncion
    @endpermiso

    @permiso('ventas.crear', 'ventas.cobrar', 'ingresos.ver')
        @funcion('ventas')
            <a href="{{ route('ventas.index') }}"
               @if (request()->routeIs('ventas.*')) aria-current="page" @endif
               @class([
                   'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
                   'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('ventas.*'),
                   'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('ventas.*'),
               ])>
                Ventas
            </a>
        @endfuncion
    @endpermiso
</nav>
