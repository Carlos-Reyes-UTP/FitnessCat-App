<div class="flex w-full flex-wrap items-center gap-2">
    @permiso('roles.gestionar')
        @if (Route::has('organizacion.index'))
            <a href="{{ route('organizacion.index') }}"
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('organizacion.*'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('organizacion.*'),
               ])>
                Organización
            </a>
        @endif
    @endpermiso

    @permiso('ingresos.ver')
        @funcion('ventas')
            @if (Route::has('reportes.ventas'))
                <a href="{{ route('reportes.ventas') }}"
                   @class([
                       'rounded-pill px-4 py-2 text-caption font-caption transition',
                       'bg-brand-primary text-on-brand-primary' => request()->routeIs('reportes.*'),
                       'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('reportes.*'),
                   ])>
                    Reporte de ventas
                </a>
            @endif
        @endfuncion
    @endpermiso

    @if (config('fitnesscat.modalidad') === 'local')
        @permiso('suscripcion.gestionar')
            @if (Route::has('licencia.index'))
                <a href="{{ route('licencia.index') }}"
                   @class([
                       'rounded-pill px-4 py-2 text-caption font-caption transition',
                       'bg-brand-primary text-on-brand-primary' => request()->routeIs('licencia.*'),
                       'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('licencia.*'),
                   ])>
                    Estado de licencia
                </a>
            @endif
        @endpermiso
    @endif

    @if (config('fitnesscat.modalidad') === 'nube')
        @permiso('suscripcion.gestionar')
            @if (Route::has('suscripcion.index'))
                <a href="{{ route('suscripcion.index') }}"
                   @class([
                       'rounded-pill px-4 py-2 text-caption font-caption transition',
                       'bg-brand-primary text-on-brand-primary' => request()->routeIs('suscripcion.*'),
                       'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('suscripcion.*'),
                   ])>
                    Suscripción
                </a>
            @endif
        @endpermiso
    @endif
</div>
