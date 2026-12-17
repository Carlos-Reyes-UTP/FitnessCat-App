<div
    x-data="paletaBusqueda(@js($destinos ?? []), @js($puedeBuscarSocios ?? false), @js(route('socios.buscar')))"
    @abrir-paleta.window="abrir()"
    @keydown.window.ctrl.k.prevent="alternar()"
    @keydown.window.meta.k.prevent="alternar()"
    @keydown.escape.window="cerrar()"
>
    <div x-show="abierto" x-cloak
         class="fixed inset-0 z-[100] flex items-start justify-center bg-surface-container/70 px-4 py-8 backdrop-blur-xs"
         role="dialog" aria-modal="true" aria-label="Buscar en FitnessCat">
        <div class="fixed inset-0" @click="cerrar()"></div>

        <div class="relative z-10 flex w-full max-w-xl flex-col overflow-hidden rounded-modal bg-surface-lowest shadow-xl"
             @keydown.arrow-down.prevent="mover(1)"
             @keydown.arrow-up.prevent="mover(-1)"
             @keydown.enter.prevent="ir()">
            <div class="flex items-center gap-3 border-b border-solid border-surface-high px-5 py-4">
                <x-ui.icon name="search" class="text-[20px] text-subtext-color" />
                <input x-ref="campo" x-model="consulta" @input.debounce.250ms="buscar()" type="text"
                       placeholder="Buscar socio, caja, roles…" autocomplete="off" spellcheck="false"
                       class="w-full bg-transparent text-body-large font-body-large text-default-font outline-none placeholder:text-subtext-color">
                <kbd class="rounded-md bg-surface-low px-1.5 py-0.5 text-[10px] font-label-medium text-subtext-color">Esc</kbd>
            </div>

            <div class="max-h-80 overflow-y-auto p-2">
                <template x-if="cargando">
                    <p class="px-3 py-2 text-caption font-caption text-subtext-color">Buscando socios…</p>
                </template>

                <template x-for="(destino, posicion) in lista" :key="destino.url + '|' + destino.titulo">
                    <a :href="destino.url" @click="cerrar()" @mouseenter="indice = posicion"
                       :class="indice === posicion ? 'bg-surface-container' : ''"
                       class="flex w-full items-center gap-3 rounded-2xl px-3 py-2.5 transition">
                        <span class="material-symbols-rounded text-[18px] text-subtext-color" aria-hidden="true" x-text="destino.glifo"></span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-body-bold font-body-bold text-default-font" x-text="destino.titulo"></span>
                            <span class="block truncate text-caption font-caption text-subtext-color" x-text="destino.grupo"></span>
                        </span>
                    </a>
                </template>

                <p x-show="! cargando && lista.length === 0"
                   class="px-3 py-6 text-center text-caption font-caption text-subtext-color">
                    Sin resultados. Prueba con «caja», «roles» o el nombre de un socio.
                </p>
            </div>

            <div class="flex items-center justify-between gap-3 border-t border-solid border-surface-high px-5 py-2.5 text-caption font-caption text-subtext-color">
                <span>↑ ↓ para navegar · ↵ para abrir</span>
                @if ($puedeBuscarSocios ?? false)
                    <span>Socios por nombre o N°</span>
                @endif
            </div>
        </div>
    </div>
</div>
