@permiso('personal.gestionar', 'roles.gestionar')
    <nav aria-label="Secciones de equipo" class="fc-subnav inline-flex max-w-full flex-wrap items-center gap-1 rounded-pill bg-surface-low p-1">
        <a href="{{ route('asistencia.index') }}"
           @if (request()->routeIs('asistencia.*')) aria-current="page" @endif
           class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
            Asistencia
        </a>

        @permiso('personal.gestionar')
            <a href="{{ route('horarios.index') }}"
               @if (request()->routeIs('horarios.*')) aria-current="page" @endif
               class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
                Horarios
            </a>
        @endpermiso

        @permiso('personal.gestionar', 'roles.gestionar')
            <a href="{{ route('personal.index') }}"
               @if (request()->routeIs('personal.*')) aria-current="page" @endif
               class="rounded-pill px-3 py-2 text-caption text-subtext-color hover:text-default-font active:scale-[0.98]">
                Personal
            </a>
        @endpermiso
    </nav>
@endpermiso
