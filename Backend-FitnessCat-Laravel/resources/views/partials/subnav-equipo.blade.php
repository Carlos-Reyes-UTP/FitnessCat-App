@permiso('personal.gestionar', 'roles.gestionar')
    <nav aria-label="Secciones de equipo" class="flex w-full flex-wrap items-center gap-2">
        <a href="{{ route('asistencia.index') }}"
           @if (request()->routeIs('asistencia.*')) aria-current="page" @endif
           @class([
               'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
               'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('asistencia.*'),
               'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('asistencia.*'),
           ])>
            Asistencia
        </a>

        @permiso('personal.gestionar')
            <a href="{{ route('horarios.index') }}"
               @if (request()->routeIs('horarios.*')) aria-current="page" @endif
               @class([
                   'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
                   'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('horarios.*'),
                   'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('horarios.*'),
               ])>
                Horarios
            </a>
        @endpermiso

        @permiso('personal.gestionar', 'roles.gestionar')
            <a href="{{ route('personal.index') }}"
               @if (request()->routeIs('personal.*')) aria-current="page" @endif
               @class([
                   'rounded-pill px-4 py-2 text-caption transition active:scale-[0.98]',
                   'bg-brand-primary font-body-bold text-on-brand-primary' => request()->routeIs('personal.*'),
                   'bg-surface-lowest font-caption text-subtext-color hover:bg-surface-container hover:text-default-font' => ! request()->routeIs('personal.*'),
               ])>
                Personal
            </a>
        @endpermiso
    </nav>
@endpermiso
