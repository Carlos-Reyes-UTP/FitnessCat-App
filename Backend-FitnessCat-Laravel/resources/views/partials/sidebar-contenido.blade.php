@php
    $enDrawer = $enDrawer ?? false;
    $usuario = $usuario ?? auth()->user();
    $local = config('fitnesscat.modalidad') === 'local';
    $estadoLicencia = request()->attributes->get('estado_licencia');
@endphp

<nav @if (! $enDrawer) id="sidebar-nav-principal" @endif aria-label="Navegación principal" class="flex w-full flex-col items-start gap-3">
    @foreach ($menu as $grupo)
        <div class="flex w-full flex-col items-start gap-0.5">
            <span class="w-full px-3 py-0.5 text-label-medium font-label-medium uppercase text-subtext-color">
                {{ $grupo['grupo'] }}
            </span>
            @foreach ($grupo['items'] as $item)
                <a href="{{ $item['url'] }}"
                   @if ($item['activo']) aria-current="page" @endif
                   @if ($enDrawer) @click="$dispatch('cerrar-menu-movil')" @endif
                   @class([
                       'flex w-full items-center gap-2.5 rounded-pill px-3 py-2 transition',
                       'bg-surface-highest text-body-bold font-body-bold text-default-font' => $item['activo'],
                       'text-body font-body text-subtext-color hover:bg-surface-container' => ! $item['activo'],
                   ])>
                    <x-ui.icon :name="$item['icono']" class="text-[16px]" />
                    <span class="truncate">{{ $item['titulo'] }}</span>
                </a>
            @endforeach
        </div>
    @endforeach
</nav>

<div class="mt-auto flex w-full flex-col items-start gap-0.5 pt-2">
    @if (is_array($estadoLicencia) && ! empty($estadoLicencia['aviso_vencimiento_proximo']) && empty($estadoLicencia['modo_solo_lectura']) && ($estadoLicencia['estado'] ?? '') !== 'gracia')
        @permiso('suscripcion.gestionar')
            @if (Route::has($local ? 'licencia.index' : 'suscripcion.index'))
                <a href="{{ route($local ? 'licencia.index' : 'suscripcion.index') }}"
                   @if ($enDrawer) @click="$dispatch('cerrar-menu-movil')" @endif
                   class="mb-1 flex w-full items-center justify-between gap-2 rounded-pill bg-alert-bg px-3 py-1.5 text-caption font-body-bold text-alert-text transition hover:opacity-90">
                    <span class="truncate">Licencia</span>
                    <span class="shrink-0 tabular-nums">{{ $estadoLicencia['dias_restantes'] ?? 0 }}d</span>
                </a>
            @endif
        @endpermiso
    @endif

    @if (request()->routeIs('dashboard'))
        <button type="button"
                @click="vistaDashboard = (vistaDashboard === 'admin' ? 'recepcion' : 'admin'); $dispatch('cambiar-vista-dashboard', vistaDashboard); @if ($enDrawer) $dispatch('cerrar-menu-movil'); @endif"
                class="flex w-full cursor-pointer items-center gap-2.5 rounded-pill px-3 py-2 text-left text-body font-body text-subtext-color transition hover:bg-surface-container active:scale-[0.98] motion-reduce:transition-none">
            <x-ui.icon name="user" class="text-[16px]" />
            <span x-text="vistaDashboard === 'admin' ? 'Vista Recepcionista' : 'Vista Administrador'">{{ ($vistaInicial ?? 'admin') === 'admin' ? 'Vista Recepcionista' : 'Vista Administrador' }}</span>
        </button>
    @endif

    <button type="button" x-data @click="$store.tema.alternar()"
            :aria-pressed="$store.tema.esOscuroActual() ? 'true' : 'false'"
            class="flex w-full cursor-pointer items-center gap-2.5 rounded-pill px-3 py-2 text-left text-body font-body text-subtext-color transition hover:bg-surface-container active:scale-[0.98] motion-reduce:transition-none">
        <span class="material-symbols-rounded text-[16px]" aria-hidden="true" x-text="$store.tema.esOscuroActual() ? 'light_mode' : 'dark_mode'">dark_mode</span>
        <span x-text="$store.tema.esOscuroActual() ? 'Tema claro' : 'Tema oscuro'">Cambiar tema</span>
    </button>

    @if (Route::has('organizaciones.seleccionar') && $usuario?->personalActivo()->count() > 1)
        <a href="{{ route('organizaciones.seleccionar') }}"
           class="flex w-full items-center gap-2.5 rounded-pill px-3 py-2 text-body font-body text-subtext-color transition hover:bg-surface-container">
            <x-ui.icon name="swap" class="text-[16px]" />
            <span>Cambiar organización</span>
        </a>
    @endif

    @if (Route::has('perfil'))
        <a href="{{ route('perfil') }}"
           @if ($enDrawer) @click="$dispatch('cerrar-menu-movil')" @endif
           @class([
               'flex w-full items-center gap-2.5 rounded-pill px-3 py-2 transition',
               'bg-surface-highest text-body-bold font-body-bold text-default-font' => request()->routeIs('perfil'),
               'text-body font-body text-subtext-color hover:bg-surface-container' => ! request()->routeIs('perfil'),
           ])>
            <x-ui.icon name="shield" class="text-[16px]" />
            <span>Mi perfil</span>
        </a>
    @endif

    <form method="POST" action="{{ route('logout') }}" class="w-full">
        @csrf
        <button type="submit"
                class="flex w-full items-center gap-2.5 rounded-pill px-3 py-2 text-left text-body font-body text-error-text transition hover:bg-surface-container">
            <x-ui.icon name="logout" class="text-[16px]" />
            <span>Cerrar sesión</span>
        </button>
    </form>
</div>
