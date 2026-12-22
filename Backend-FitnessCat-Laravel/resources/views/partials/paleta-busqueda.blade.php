<div
    x-data="paletaBusqueda(@js($destinos ?? []), @js($puedeBuscarSocios ?? false), @js(route('socios.buscar')))"
    @abrir-paleta.window="abrir()"
    @keydown.window.ctrl.k.prevent="alternar()"
    @keydown.window.meta.k.prevent="alternar()"
>
    <dialog x-ref="dialogo"
            closedby="any"
            @close="alCerrarNativo()"
            aria-label="Buscar en FitnessCat"
            class="fc-modal mt-[10vh] max-w-xl overflow-hidden rounded-modal border border-solid border-surface-high bg-surface-lowest p-0 text-default-font shadow-xl">
        <div class="flex flex-col">
            <div class="flex items-center gap-3 border-b border-solid border-surface-high px-5 py-3.5">
                <x-ui.icon name="search" class="shrink-0 text-[20px] text-subtext-color" />
                <input x-ref="campo"
                       x-model="consulta"
                       @input.debounce.250ms="buscar()"
                       @keydown.arrow-down.prevent="mover(1)"
                       @keydown.arrow-up.prevent="mover(-1)"
                       @keydown.enter.prevent="ir()"
                       type="text"
                       role="combobox"
                       aria-label="Buscar en FitnessCat"
                       aria-autocomplete="list"
                       aria-controls="paleta-lista"
                       :aria-expanded="abierto ? 'true' : 'false'"
                       :aria-activedescendant="lista.length ? 'paleta-opcion-' + indice : null"
                       placeholder="Buscar socio, caja, roles…"
                       autocomplete="off"
                       spellcheck="false"
                       class="w-full border-0 bg-transparent text-body-large font-body-large text-default-font outline-none focus:shadow-none placeholder:text-subtext-color">
                <button type="button"
                        @click="cerrar()"
                        aria-label="Cerrar búsqueda"
                        class="inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-pill bg-surface-low text-caption font-body-bold text-subtext-color transition hover:bg-surface-container hover:text-default-font">
                    ✕
                </button>
            </div>

            <div id="paleta-lista" role="listbox" aria-label="Resultados de búsqueda" class="max-h-80 overflow-y-auto p-2">
                <p x-show="cargando" role="status" class="px-3 py-2 text-caption font-caption text-subtext-color">Buscando socios…</p>

                <div x-show="socios.length > 0">
                    <p class="px-3 pb-1 pt-1.5 text-label-medium font-label-medium uppercase text-subtext-color">Socios</p>
                    <template x-for="(destino, i) in socios" :key="'s|' + destino.url">
                        <a :href="destino.url"
                           role="option"
                           :id="'paleta-opcion-' + i"
                           :aria-selected="indice === i ? 'true' : 'false'"
                           @click="cerrar()"
                           @focus="indice = i"
                           @mouseenter="indice = i"
                           :class="indice === i ? 'bg-surface-container' : 'hover:bg-surface-low'"
                           class="flex min-h-9 w-full items-center gap-3 rounded-2xl px-3 py-1.5 transition">
                            <span class="material-symbols-rounded text-[18px] text-subtext-color" aria-hidden="true" x-text="destino.glifo"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-body-bold font-body-bold text-default-font" x-text="destino.titulo"></span>
                                <span class="block truncate text-caption font-caption text-subtext-color" x-text="destino.grupo"></span>
                            </span>
                        </a>
                    </template>
                </div>

                <div x-show="vistas.length > 0">
                    <p class="px-3 pb-1 pt-2 text-label-medium font-label-medium uppercase text-subtext-color">Navegación</p>
                    <template x-for="(destino, i) in vistas" :key="'v|' + destino.url + '|' + destino.titulo">
                        <a :href="destino.url"
                           role="option"
                           :id="'paleta-opcion-' + (socios.length + i)"
                           :aria-selected="indice === (socios.length + i) ? 'true' : 'false'"
                           @click="cerrar()"
                           @focus="indice = socios.length + i"
                           @mouseenter="indice = socios.length + i"
                           :class="indice === (socios.length + i) ? 'bg-surface-container' : 'hover:bg-surface-low'"
                           class="flex min-h-9 w-full items-center gap-3 rounded-2xl px-3 py-1.5 transition">
                            <span class="material-symbols-rounded text-[18px] text-subtext-color" aria-hidden="true" x-text="destino.glifo"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-body-bold font-body-bold text-default-font" x-text="destino.titulo"></span>
                                <span class="block truncate text-caption font-caption text-subtext-color" x-text="destino.grupo"></span>
                            </span>
                        </a>
                    </template>
                </div>

                <p x-show="!cargando && lista.length === 0"
                   class="px-3 py-6 text-center text-caption font-caption text-subtext-color">
                    Sin resultados. Prueba con «caja», «roles» o el nombre de un socio.
                </p>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-solid border-surface-high px-5 py-2.5 text-caption font-caption text-subtext-color">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="inline-flex items-center gap-1.5">
                        <kbd class="rounded-md border border-solid border-surface-high bg-surface-low px-1.5 py-0.5 text-[10px] font-label-medium text-default-font">↑↓</kbd>
                        <span>Navegar</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <kbd class="rounded-md border border-solid border-surface-high bg-surface-low px-1.5 py-0.5 text-[10px] font-label-medium text-default-font">↵</kbd>
                        <span>Abrir</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <kbd class="rounded-md border border-solid border-surface-high bg-surface-low px-1.5 py-0.5 text-[10px] font-label-medium text-default-font">Esc</kbd>
                        <span>Cerrar</span>
                    </span>
                </div>
                @if ($puedeBuscarSocios ?? false)
                    <span>Socios por nombre o N°</span>
                @endif
            </div>
        </div>
    </dialog>
</div>
