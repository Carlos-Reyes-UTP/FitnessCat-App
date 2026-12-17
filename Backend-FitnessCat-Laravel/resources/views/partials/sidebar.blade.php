@php
    $personal = request()->attributes->get('personal_actual');
    $organizacion = $personal?->organizacion;
    $usuario = auth()->user();
@endphp

<div class="flex w-full flex-col items-start gap-4">
    <div class="flex w-full items-center justify-between px-2">
        <div class="min-w-0">
            <a href="{{ route('dashboard') }}" class="block truncate text-title-medium font-title-medium text-default-font">
                FitnessCat
            </a>
            @if ($organizacion)
                <span class="block truncate text-caption font-caption text-subtext-color">{{ $organizacion->nombre }}</span>
            @endif
        </div>
        <button type="button" @click="menuAbierto = !menuAbierto"
                class="hidden mobile:inline-flex items-center justify-center rounded-pill p-1.5 text-subtext-color hover:bg-surface-container"
                aria-label="Alternar menú">
            <x-ui.icon name="menu" />
        </button>
    </div>

    <button type="button" @click="$dispatch('abrir-paleta')"
            class="flex w-full items-center gap-2.5 rounded-pill bg-surface-lowest px-3 py-2 text-left text-body font-body text-subtext-color transition hover:bg-surface-container mobile:hidden"
            :class="{ 'mobile:!flex': menuAbierto }"
            aria-label="Buscar en FitnessCat (Ctrl + K)">
        <x-ui.icon name="search" class="text-[16px]" />
        <span class="flex-1 truncate">Buscar…</span>
        <kbd class="rounded-md bg-surface-low px-1.5 py-0.5 text-[10px] font-label-medium text-subtext-color">Ctrl K</kbd>
    </button>

    <div class="flex w-full flex-col items-start gap-3 mobile:hidden" :class="{ 'mobile:!flex': menuAbierto }">
        @foreach ($menu as $grupo)
            <div class="flex w-full flex-col items-start gap-0.5">
                <span class="w-full px-3 py-0.5 text-label-medium font-label-medium uppercase text-subtext-color">
                    {{ $grupo['grupo'] }}
                </span>
                @foreach ($grupo['items'] as $item)
                    <a href="{{ $item['url'] }}"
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
    </div>
</div>

<div class="mt-4 flex w-full flex-col items-start gap-0.5 border-t border-solid border-surface-high pt-2 mobile:hidden"
     :class="{ 'mobile:!flex': menuAbierto }">
    @if (request()->routeIs('dashboard'))
        <button type="button"
                @click="vistaDashboard = (vistaDashboard === 'admin' ? 'recepcion' : 'admin'); $dispatch('cambiar-vista-dashboard', vistaDashboard)"
                class="flex w-full items-center gap-2.5 rounded-pill px-3 py-2 text-left text-body font-body text-subtext-color transition hover:bg-surface-container">
            <x-ui.icon name="user" class="text-[16px]" />
            <span x-text="vistaDashboard === 'admin' ? 'Vista Recepcionista' : 'Vista Administrador'">{{ ($vistaInicial ?? 'admin') === 'admin' ? 'Vista Recepcionista' : 'Vista Administrador' }}</span>
        </button>
    @endif

    <button type="button" x-data @click="$store.tema.alternar()"
            class="flex w-full items-center gap-2.5 rounded-pill px-3 py-2 text-left text-body font-body text-subtext-color transition hover:bg-surface-container">
        <x-ui.icon name="moon" class="text-[16px]" />
        <span>Cambiar tema</span>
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
