<nav aria-label="Secciones de socios" class="flex w-full flex-wrap items-center gap-2">
    @permiso('socios.registrar', 'socios.asignados')
        @funcion('socios')
            <a href="{{ route('socios.index') }}"
               @if (request()->routeIs('socios.*')) aria-current="page" @endif
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('socios.*'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('socios.*'),
               ])>
                Socios
            </a>
        @endfuncion
    @endpermiso

    @permiso('membresias.renovar', 'membresias.cobrar', 'socios.asignados')
        @funcion('membresias')
            <a href="{{ route('membresias.index') }}"
               @if (request()->routeIs('membresias.*')) aria-current="page" @endif
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('membresias.*'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('membresias.*'),
               ])>
                Membresías
            </a>
        @endfuncion
    @endpermiso

    @permiso('precios.cambiar')
        @funcion('membresias')
            <a href="{{ route('planes.index') }}"
               @if (request()->routeIs('planes.*')) aria-current="page" @endif
               @class([
                   'rounded-pill px-4 py-2 text-caption font-caption transition',
                   'bg-brand-primary text-on-brand-primary' => request()->routeIs('planes.*'),
                   'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('planes.*'),
               ])>
                Planes y reglas
            </a>
        @endfuncion
    @endpermiso
</nav>
