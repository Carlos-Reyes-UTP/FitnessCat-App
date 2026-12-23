@php
    $personal = request()->attributes->get('personal_actual');
    $organizacion = $personal?->organizacion;
    $usuario = auth()->user();
    $local = config('fitnesscat.modalidad') === 'local';
    $estadoLicencia = request()->attributes->get('estado_licencia');
@endphp

<div class="flex w-full flex-col items-start gap-4">
    <div class="flex w-full items-center justify-between px-2 mobile:px-0">
        <div class="min-w-0">
            <a href="{{ route('dashboard') }}" class="block truncate text-title-medium font-title-medium text-default-font">
                FitnessCat
            </a>
            @if ($organizacion)
                <span class="block truncate text-caption font-caption text-subtext-color">{{ $organizacion->nombre }}</span>
            @endif
        </div>
        <div class="hidden mobile:flex items-center gap-1.5">
            @if (is_array($estadoLicencia) && ! empty($estadoLicencia['aviso_vencimiento_proximo']) && empty($estadoLicencia['modo_solo_lectura']) && ($estadoLicencia['estado'] ?? '') !== 'gracia')
                @permiso('suscripcion.gestionar')
                    @if (Route::has($local ? 'licencia.index' : 'suscripcion.index'))
                        <a href="{{ route($local ? 'licencia.index' : 'suscripcion.index') }}"
                           class="inline-flex items-center gap-1 rounded-pill bg-alert-bg px-2.5 py-1 text-caption font-body-bold tabular-nums text-alert-text transition hover:opacity-90">
                            <span>Licencia</span>
                            <span>{{ $estadoLicencia['dias_restantes'] ?? 0 }}d</span>
                        </a>
                    @endif
                @endpermiso
            @endif
            <button type="button" @click="$dispatch('abrir-paleta')"
                    class="inline-flex size-10 items-center justify-center rounded-pill bg-surface-lowest text-subtext-color transition hover:bg-surface-container hover:text-default-font active:scale-[0.98] motion-reduce:transition-none"
                    aria-label="Buscar en FitnessCat">
                <x-ui.icon name="search" class="text-[18px]" />
            </button>
            @if (! ($mostrarNavInferior ?? false))
                <button type="button" @click="$dispatch('abrir-menu-movil')"
                        :aria-expanded="menuAbierto ? 'true' : 'false'"
                        aria-controls="sidebar-drawer"
                        class="inline-flex size-10 items-center justify-center rounded-pill text-subtext-color transition hover:bg-surface-container hover:text-default-font"
                        aria-label="Alternar menú">
                    <x-ui.icon name="menu" />
                </button>
            @endif
        </div>
    </div>

    <button type="button" @click="$dispatch('abrir-paleta')"
            class="flex w-full items-center gap-2.5 rounded-pill bg-surface-lowest px-3 py-2 text-left text-body font-body text-subtext-color transition hover:bg-surface-container active:scale-[0.98] motion-reduce:transition-none mobile:hidden"
            aria-label="Buscar en FitnessCat (Ctrl + K)">
        <x-ui.icon name="search" class="text-[16px]" />
        <span class="flex-1 truncate">Buscar…</span>
        <kbd class="rounded-md bg-surface-low px-1.5 py-0.5 text-[10px] font-label-medium text-subtext-color mobile:hidden">Ctrl K</kbd>
    </button>

    <div class="flex w-full flex-col items-start gap-4 mobile:hidden">
        @include('partials.sidebar-contenido', ['enDrawer' => false, 'usuario' => $usuario])
    </div>
</div>
