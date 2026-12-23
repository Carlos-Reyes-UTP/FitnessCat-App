<nav aria-label="Secciones de control de acceso" class="fc-subnav inline-flex max-w-full flex-wrap items-center gap-1 rounded-pill bg-surface-low p-1">
    <a href="{{ route('acceso.index') }}"
       @if (request()->routeIs('acceso.index')) aria-current="page" @endif
       class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
        Recepción QR
    </a>
    <a href="{{ route('accesos.index') }}"
       @if (request()->routeIs('accesos.index')) aria-current="page" @endif
       class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
        Historial de accesos
    </a>
</nav>
