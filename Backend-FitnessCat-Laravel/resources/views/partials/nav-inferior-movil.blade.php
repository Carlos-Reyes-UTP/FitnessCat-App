@if (count($tabs ?? []) >= 2)
    @php
        $algunSlotActivo = collect($tabs)->contains('activo', true);
    @endphp
    <nav id="nav-inferior-movil"
         aria-label="Navegación rápida móvil"
         class="hidden mobile:block fixed inset-x-0 bottom-0 z-40 rounded-t-card border-t border-surface-high/60 bg-surface-lowest/95 backdrop-blur-md dark:bg-background/95">
        <div class="mx-auto flex w-full max-w-md items-center justify-around gap-1 px-3 pt-2 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
            @foreach ($tabs as $tab)
                <a href="{{ $tab['url'] }}"
                   @if ($tab['activo']) aria-current="page" @else aria-label="{{ $tab['titulo'] }}" @endif
                   class="fc-bottom-nav-item inline-flex min-h-11 min-w-11 items-center justify-center rounded-pill {{ $tab['activo'] ? '' : 'text-subtext-color hover:text-default-font' }}">
                    @if ($tab['activo'])
                        <span class="fc-bottom-nav-pill inline-flex items-center gap-1.5 rounded-pill bg-surface-container px-3 py-1.5 text-caption font-medium text-brand-primary">
                            <x-ui.icon :name="$tab['icono']" class="text-[20px]" />
                            <span>{{ $tab['titulo'] }}</span>
                        </span>
                    @else
                        <x-ui.icon :name="$tab['icono']" class="text-[20px]" />
                    @endif
                </a>
            @endforeach

            <button type="button"
                    @click="$dispatch('abrir-menu-movil')"
                    :aria-expanded="menuAbierto ? 'true' : 'false'"
                    aria-controls="sidebar-drawer"
                    @if ($algunSlotActivo) aria-label="Más" @endif
                    class="fc-bottom-nav-item inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center rounded-pill {{ $algunSlotActivo ? 'text-subtext-color hover:text-default-font' : '' }}">
                @if (! $algunSlotActivo)
                    <span class="fc-bottom-nav-pill inline-flex items-center gap-1.5 rounded-pill bg-surface-container px-3 py-1.5 text-caption font-medium text-brand-primary">
                        <x-ui.icon name="menu" class="text-[20px]" />
                        <span>Más</span>
                    </span>
                @else
                    <x-ui.icon name="menu" class="text-[20px]" />
                @endif
            </button>
        </div>
    </nav>
@endif
