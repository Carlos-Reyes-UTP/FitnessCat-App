<div class="flex w-full flex-wrap items-center gap-2">
    @permiso('ventas.crear', 'ventas.cobrar', 'ingresos.ver')
        @funcion('ventas')
            <a href="{{ route('ventas.index') }}"
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('ventas.*'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('ventas.*'),
               ])>
                Ventas
            </a>
        @endfuncion
    @endpermiso

    @permiso('caja.operar', 'ingresos.ver')
        @funcion('cierre_caja')
            <a href="{{ route('caja.index') }}"
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('caja.*'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('caja.*'),
               ])>
                Caja y turnos
            </a>
        @endfuncion
    @endpermiso

    @permiso('membresias.cobrar', 'ventas.cobrar', 'ingresos.ver')
        @funcion('pagos')
            <a href="{{ route('pagos.index') }}"
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('pagos.*'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('pagos.*'),
               ])>
                Pagos
            </a>
            <a href="{{ route('devoluciones.index') }}"
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('devoluciones.*'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('devoluciones.*'),
               ])>
                Devoluciones
            </a>
        @endfuncion
    @endpermiso
</div>
