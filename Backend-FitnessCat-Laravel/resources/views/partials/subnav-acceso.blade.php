<nav aria-label="Secciones de control de acceso" class="flex w-full flex-wrap items-center gap-2">
    <a href="{{ route('acceso.index') }}"
       @if (request()->routeIs('acceso.index')) aria-current="page" @endif
       @class([
           'rounded-pill px-4 py-2 text-caption font-caption transition',
           'bg-brand-primary text-on-brand-primary' => request()->routeIs('acceso.index'),
           'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('acceso.index'),
       ])>
        Recepción QR
    </a>
    <a href="{{ route('accesos.index') }}"
       @if (request()->routeIs('accesos.index')) aria-current="page" @endif
       @class([
           'rounded-pill px-4 py-2 text-caption font-caption transition',
           'bg-brand-primary text-on-brand-primary' => request()->routeIs('accesos.index'),
           'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('accesos.index'),
       ])>
        Historial de accesos
    </a>
</nav>
