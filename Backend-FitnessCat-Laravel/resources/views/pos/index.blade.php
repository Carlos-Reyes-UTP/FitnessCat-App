@extends('layouts.pos')
@section('titulo', 'Punto de Venta')
@section('titulo_barra', $turnoActivo ? 'POS · '.$turnoActivo->puntoVenta?->nombre.' (Turno #'.$turnoActivo->id.')' : 'Punto de Venta')

@section('contenido')
@if (! $turnoActivo)
    <div class="mx-auto mt-12 max-w-md rounded-card bg-surface-lowest p-8 text-center">
        <span class="mx-auto mb-4 grid size-14 place-items-center rounded-pill bg-alert-bg text-alert-text">
            <x-ui.icon name="warning" class="text-[28px]" />
        </span>
        <h2 class="text-title-large font-title-large text-default-font">No hay turno de caja abierto</h2>
        <p class="mt-2 text-body font-body text-subtext-color">
            Para vender productos y registrar pagos debes abrir un turno de caja primero.
        </p>
        <div class="mt-6 flex justify-center gap-2">
            @if (Route::has('caja.index'))
                <x-ui.button :href="route('caja.index')">Ir a abrir caja</x-ui.button>
            @endif
            <x-ui.button variant="ghost" :href="route('dashboard')">Volver</x-ui.button>
        </div>
    </div>
@else
    <div x-data="posCatalogo(@js(['endpoint' => route('buscar.productos'), 'turno' => $turnoActivo->id]))" class="grid min-h-0 grid-cols-1 gap-4 lg:h-full lg:grid-cols-12">
        {{-- Catálogo táctil --}}
        <section aria-label="Catálogo de productos" class="flex min-h-0 flex-col gap-3.5 rounded-card bg-surface-lowest p-4 sm:p-5 lg:col-span-8">
            <div class="flex flex-col gap-2.5">
                <search>
                    <div class="relative flex items-center">
                        <x-ui.icon name="search" class="pointer-events-none absolute left-4 text-[18px] text-subtext-color" />
                        <input
                            type="search"
                            x-model="q"
                            @input="programar()"
                            @keydown.enter.prevent="if (!$event.isComposing) buscarCodigo()"
                            aria-label="Buscar producto o código"
                            placeholder="Buscar por nombre o escanear SKU..."
                            enterkeyhint="search"
                            autocorrect="off"
                            autocapitalize="none"
                            spellcheck="false"
                            class="w-full rounded-pill border border-solid border-surface-high bg-surface-low py-2.5 pl-11 pr-28 text-body font-body text-default-font outline-none transition placeholder:text-subtext-color"
                        >
                        <div class="absolute right-2.5 flex items-center gap-1.5">
                            <button
                                type="button"
                                x-cloak
                                x-show="q !== ''"
                                @click="q = ''; buscar(1)"
                                aria-label="Limpiar búsqueda"
                                class="inline-flex size-7 cursor-pointer items-center justify-center rounded-pill bg-surface-container text-subtext-color transition hover:bg-surface-high hover:text-default-font"
                            >
                                <x-ui.icon name="close" class="text-[16px]" />
                            </button>
                            <span class="hidden items-center rounded-pill bg-surface-lowest px-2.5 py-1 font-mono text-[11px] text-subtext-color sm:inline-flex">
                                Enter · SKU
                            </span>
                        </div>
                    </div>
                </search>

                <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5" role="group" aria-label="Filtrar por categoría">
                    <button
                        type="button"
                        @click="catId = ''; buscar()"
                        :class="catId === '' ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font'"
                        class="shrink-0 cursor-pointer rounded-pill px-3.5 py-1.5 text-caption font-body-bold transition active:scale-[0.98]"
                    >
                        Todos
                    </button>
                    @foreach ($categorias as $cat)
                        <button
                            type="button"
                            @click="catId = '{{ $cat->id }}'; buscar()"
                            :class="catId === '{{ $cat->id }}' ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font'"
                            class="shrink-0 cursor-pointer rounded-pill px-3.5 py-1.5 text-caption font-body-bold transition active:scale-[0.98]"
                        >
                            {{ $cat->nombre }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div x-cloak x-show="error" role="alert" class="flex items-center justify-between gap-2 rounded-2xl bg-error-bg px-4 py-2.5 text-caption text-error-text">
                <div class="flex items-center gap-2">
                    <x-ui.icon name="warning" class="shrink-0 text-[18px]" />
                    <span class="font-body-bold" x-text="error"></span>
                </div>
                <button type="button" @click="buscar()" class="cursor-pointer rounded-pill bg-surface-lowest px-3 py-1 text-caption font-body-bold text-error-text transition hover:opacity-90">
                    Reintentar
                </button>
            </div>

            {{-- Skeleton de carga --}}
            <div x-cloak x-show="cargando && productos.length === 0" class="grid min-h-0 flex-1 content-start grid-cols-[repeat(auto-fill,minmax(175px,1fr))] gap-3">
                @for ($i = 0; $i < 4; $i++)
                    <div class="flex min-h-[144px] animate-pulse flex-col justify-between rounded-2xl bg-surface-low p-4">
                        <div class="space-y-2">
                            <div class="h-3 w-16 rounded-pill bg-surface-high"></div>
                            <div class="h-4 w-3/4 rounded-pill bg-surface-high"></div>
                            <div class="h-3 w-1/2 rounded-pill bg-surface-high"></div>
                        </div>
                        <div class="flex items-center justify-between">
                            <div class="h-5 w-16 rounded-pill bg-surface-high"></div>
                            <div class="h-5 w-14 rounded-pill bg-surface-high"></div>
                        </div>
                    </div>
                @endfor
            </div>

            {{-- Estado vacío --}}
            <div x-cloak x-show="!cargando && !error && productos.length === 0" class="flex flex-1 flex-col items-center justify-center rounded-2xl bg-surface-low px-6 py-10 text-center">
                <span class="mb-2.5 grid size-11 place-items-center rounded-pill bg-surface-container text-subtext-color">
                    <x-ui.icon name="search" class="text-[22px]" />
                </span>
                <p class="text-body-bold font-body-bold text-default-font">No encontramos productos</p>
                <p class="mt-1 max-w-sm text-caption font-caption text-subtext-color">Prueba con otro nombre, SKU o selecciona otra categoría.</p>
                <button
                    type="button"
                    x-show="q !== '' || catId !== ''"
                    @click="limpiarBusqueda()"
                    class="mt-4 cursor-pointer rounded-pill bg-surface-lowest px-4 py-2 text-caption font-body-bold text-default-font transition hover:bg-surface-container"
                >
                    Ver todo el catálogo
                </button>
            </div>

            {{-- Grilla compacta alineada arriba --}}
            <div x-show="productos.length > 0" class="fc-scroll-area grid min-h-0 flex-1 content-start auto-rows-max grid-cols-[repeat(auto-fill,minmax(175px,1fr))] gap-3 pr-1">
                <template x-for="p in productos" :key="p.id">
                    <button
                        type="button"
                        @click="agregar(p)"
                        :disabled="p.stock <= 0 || cantidadEnCarrito(p.id) >= p.stock"
                        :class="cantidadEnCarrito(p.id) > 0 ? 'border-brand-primary bg-surface-container/60' : 'border-surface-high/80 bg-surface-low'"
                        class="group relative flex min-h-[144px] cursor-pointer flex-col justify-between gap-3 rounded-2xl border border-solid p-4 text-left transition hover:border-outline-variant hover:bg-surface-container active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-45"
                    >
                        <div class="w-full">
                            <div class="flex items-center justify-between gap-2">
                                <span class="truncate font-mono text-[11px] text-subtext-color" x-text="p.sku"></span>
                                <span
                                    x-cloak
                                    x-show="cantidadEnCarrito(p.id) > 0"
                                    class="shrink-0 rounded-pill bg-brand-primary px-2 py-0.5 text-[11px] font-body-bold tabular-nums text-on-brand-primary"
                                    x-text="'×' + cantidadEnCarrito(p.id)"
                                ></span>
                            </div>
                            <p class="mt-1.5 line-clamp-2 text-body-bold font-body-bold leading-snug text-default-font" x-text="p.nombre"></p>
                            <p class="mt-0.5 truncate text-caption text-subtext-color" x-text="p.categoria"></p>
                        </div>
                        <div class="flex w-full items-center justify-between gap-2">
                            <span class="text-title-medium font-title-medium tabular-nums text-default-font" x-text="fmt(p.precio)"></span>
                            <span
                                class="shrink-0 rounded-pill px-2 py-0.5 text-[11px] font-caption tabular-nums"
                                :class="p.stock <= 0 ? 'bg-error-bg text-error-text' : (p.stock <= 3 ? 'bg-alert-bg text-alert-text' : 'bg-success-bg text-success-text')"
                                x-text="p.stock <= 0 ? 'Agotado' : 'Stock: ' + p.stock"
                            ></span>
                        </div>
                    </button>
                </template>
            </div>

            {{-- Paginación al pie --}}
            <footer class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-solid border-surface-high pt-3">
                <p
                    role="status"
                    class="text-caption text-subtext-color"
                    x-text="cargando ? 'Actualizando catálogo...' : (productos.length + (productos.length === 1 ? ' producto' : ' productos') + ' en página ' + pagina)"
                ></p>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="buscar(pagina - 1)"
                        :disabled="cargando || pagina <= 1"
                        class="min-h-9 cursor-pointer rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        Anterior
                    </button>
                    <span class="px-1 text-caption tabular-nums text-subtext-color" x-text="'Página ' + pagina"></span>
                    <button
                        type="button"
                        @click="buscar(pagina + 1)"
                        :disabled="cargando || !hayMas"
                        class="min-h-9 cursor-pointer rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-40"
                    >
                        Siguiente
                    </button>
                </div>
            </footer>
        </section>

        {{-- Ticket / Cobro --}}
        <aside aria-label="Ticket de venta" class="flex min-h-0 flex-col rounded-card bg-surface-lowest p-5 lg:col-span-4">
            <form x-data="mediosPago" method="POST" action="{{ route('pos.vender') }}" class="flex min-h-0 flex-1 flex-col justify-between gap-4">
                @csrf
                <x-ui.idempotency />
                <input type="hidden" name="turno_caja_id" value="{{ $turnoActivo->id }}">

                <div class="flex min-h-0 flex-1 flex-col gap-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <h2 class="text-title-medium font-title-medium text-default-font">Ticket de venta</h2>
                            <span
                                x-cloak
                                x-show="unidadesTotal > 0"
                                class="rounded-pill bg-secondary-container px-2.5 py-0.5 text-caption font-body-bold tabular-nums text-on-secondary-container"
                                x-text="unidadesTotal + (unidadesTotal === 1 ? ' ud.' : ' uds.')"
                            ></span>
                        </div>
                        <button
                            type="button"
                            x-cloak
                            x-show="carrito.length > 0"
                            @click="vaciar()"
                            class="cursor-pointer rounded-pill px-2.5 py-1 text-caption font-body-bold text-error-text transition hover:bg-error-bg"
                        >
                            Vaciar
                        </button>
                    </div>

                    <x-ui.combobox name="socio_id" label="Cliente / Socio (opcional)" :endpoint="route('buscar.socios')" :selected="$socioSeleccionado ? ['id' => $socioSeleccionado->id, 'label' => $socioSeleccionado->nombre_completo] : null" />

                    <div class="fc-scroll-area min-h-0 flex-1 space-y-2 pr-1">
                        <template x-for="(item, idx) in carrito" :key="item.id">
                            <div class="flex items-center justify-between gap-2.5 rounded-2xl border border-solid border-surface-high/70 bg-surface-low px-3.5 py-2.5">
                                <input type="hidden" :name="`items[${idx}][producto_id]`" :value="item.id">
                                <input type="hidden" :name="`items[${idx}][cantidad]`" :value="item.cantidad">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-caption font-body-bold text-default-font" x-text="item.nombre"></p>
                                    <p class="text-[11px] tabular-nums text-subtext-color" x-text="fmt(item.precio) + ' c/u · ' + fmt(item.precio * item.cantidad)"></p>
                                </div>
                                <div class="flex shrink-0 items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="cambiar(item.id, -1)"
                                        aria-label="Restar una unidad"
                                        class="inline-flex size-8 cursor-pointer items-center justify-center rounded-pill bg-surface-lowest text-default-font transition hover:bg-surface-container active:scale-95"
                                    >−</button>
                                    <span class="w-6 text-center text-caption font-body-bold tabular-nums text-default-font" x-text="item.cantidad"></span>
                                    <button
                                        type="button"
                                        @click="cambiar(item.id, 1)"
                                        :disabled="item.cantidad >= item.stock"
                                        aria-label="Sumar una unidad"
                                        class="inline-flex size-8 cursor-pointer items-center justify-center rounded-pill bg-surface-lowest text-default-font transition hover:bg-surface-container active:scale-95 disabled:cursor-not-allowed disabled:opacity-40"
                                    >+</button>
                                    <button
                                        type="button"
                                        @click="quitar(item.id)"
                                        aria-label="Quitar del ticket"
                                        class="inline-flex size-8 cursor-pointer items-center justify-center rounded-pill text-subtext-color transition hover:bg-error-bg hover:text-error-text"
                                    >×</button>
                                </div>
                            </div>
                        </template>

                        <div x-show="carrito.length === 0" class="flex h-full min-h-[140px] flex-col items-center justify-center rounded-2xl bg-surface-low/70 px-5 py-6 text-center">
                            <span class="mb-2 grid size-10 place-items-center rounded-pill bg-surface-container text-subtext-color">
                                <x-ui.icon name="cart" class="text-[20px]" />
                            </span>
                            <p class="text-body-bold font-body-bold text-default-font">Ticket vacío</p>
                            <p class="mt-1 max-w-[220px] text-caption font-caption text-subtext-color">Toca un producto del catálogo o escanea su SKU.</p>
                        </div>
                    </div>
                </div>

                <div class="shrink-0 space-y-3 border-t border-solid border-surface-high pt-3.5">
                    @include('partials.medios-pago', ['importe' => 'total'])

                    <div class="flex items-baseline justify-between rounded-2xl bg-surface-low px-4 py-3">
                        <span class="text-body-bold font-body-bold text-default-font">Total a cobrar</span>
                        <span class="text-headline-small font-headline-small tabular-nums text-default-font" x-text="fmt(total)"></span>
                    </div>

                    <x-ui.button type="submit" class="w-full py-3 active:scale-[0.98]" ::disabled="carrito.length === 0 || !!aviso(total)">
                        <span x-text="total > 0 ? 'Registrar y cobrar · ' + fmt(total) : 'Registrar y cobrar venta'">Registrar y cobrar venta</span>
                    </x-ui.button>
                </div>
            </form>
        </aside>
    </div>
@endif
@endsection
