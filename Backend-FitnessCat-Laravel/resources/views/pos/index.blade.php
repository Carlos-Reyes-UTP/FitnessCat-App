@extends('layouts.pos')
@section('titulo', 'Punto de Venta')
@section('titulo_barra', $turnoActivo ? 'POS · '.$turnoActivo->puntoVenta?->nombre.' (Turno #'.$turnoActivo->id.')' : 'Punto de Venta')

@section('contenido')
@if (! $turnoActivo)
    <div class="mx-auto mt-12 max-w-md rounded-card bg-surface-lowest p-8 text-center">
        <span class="mx-auto mb-4 grid size-14 place-items-center rounded-pill bg-alert-bg text-alert-text">
            <x-ui.icon name="warning" class="text-[28px]" />
        </span>
        <h1 class="text-title-large font-title-large text-default-font">No hay turno de caja abierto</h1>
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
    <div x-data="posCatalogo(@js(['endpoint' => route('buscar.productos'), 'turno' => $turnoActivo->id]))" class="grid h-full grid-cols-12 gap-4 mobile:grid-cols-1">
        {{-- Catálogo táctil --}}
        <div class="col-span-8 flex flex-col gap-3 rounded-card bg-surface-lowest p-4 mobile:col-span-1">
            <div class="flex flex-wrap items-center gap-2">
                <input type="search" x-model="q" @input="programar()" @keydown.enter.prevent="if (!$event.isComposing) buscarCodigo()" aria-label="Buscar producto o código" placeholder="Buscar producto o código..."
                       class="min-w-48 flex-1 rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-2 text-body font-body text-default-font outline-none focus:border-brand-primary">

                <button type="button" @click="catId = ''; buscar()"
                        :class="catId === '' ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-low text-subtext-color'"
                        class="rounded-pill px-3.5 py-2 text-caption font-caption cursor-pointer">
                    Todos
                </button>
                @foreach ($categorias as $cat)
                    <button type="button" @click="catId = '{{ $cat->id }}'; buscar()"
                            :class="catId === '{{ $cat->id }}' ? 'bg-brand-primary text-on-brand-primary' : 'bg-surface-low text-subtext-color'"
                            class="rounded-pill px-3.5 py-2 text-caption font-caption cursor-pointer">
                        {{ $cat->nombre }}
                    </button>
                @endforeach
            </div>

            <p role="status" class="text-caption text-subtext-color" x-text="cargando ? 'Buscando…' : (error || (!productos.length ? 'Sin resultados' : ''))"></p>
            <div class="flex items-center gap-2">
                <button type="button" @click="buscar(pagina - 1)" :disabled="cargando || pagina <= 1" class="rounded-pill bg-surface-low px-3 py-2 disabled:opacity-50">Anterior</button>
                <span class="text-caption" x-text="'Página ' + pagina"></span>
                <button type="button" @click="buscar(pagina + 1)" :disabled="cargando || !hayMas" class="rounded-pill bg-surface-low px-3 py-2 disabled:opacity-50">Siguiente</button>
                <button type="button" x-show="error" @click="buscar()" class="rounded-pill bg-surface-low px-3 py-2">Reintentar</button>
            </div>

            <div class="grid flex-1 grid-cols-2 gap-3 overflow-y-auto sm:grid-cols-3 lg:grid-cols-4">
                <template x-for="p in productos" :key="p.id">
                    <button type="button" @click="agregar(p)" :disabled="p.stock <= 0"
                            class="flex flex-col justify-between rounded-card bg-surface-low p-4 text-left transition cursor-pointer hover:bg-surface-container disabled:opacity-45 disabled:cursor-not-allowed">
                        <div>
                            <span class="font-mono text-[11px] text-subtext-color" x-text="p.sku"></span>
                            <p class="mt-1 text-body-bold font-body-bold text-default-font" x-text="p.nombre"></p>
                            <p class="text-[11px] text-subtext-color" x-text="p.categoria"></p>
                        </div>
                        <div class="mt-3 flex items-center justify-between">
                            <span class="text-title-medium font-title-medium tabular-nums text-default-font" x-text="fmt(p.precio)"></span>
                            <span class="rounded-pill px-2 py-0.5 text-[11px]"
                                  :class="p.stock > 0 ? 'bg-success-bg text-success-text' : 'bg-error-bg text-error-text'"
                                  x-text="'Stock: ' + p.stock"></span>
                        </div>
                    </button>
                </template>
            </div>
        </div>

        {{-- Ticket / Cobro --}}
        <div class="col-span-4 flex flex-col justify-between rounded-card bg-surface-lowest p-5 mobile:col-span-1">
            <form method="POST" action="{{ route('pos.vender') }}" class="flex h-full flex-col justify-between gap-4">
                @csrf
                <x-ui.idempotency />
                <input type="hidden" name="turno_caja_id" value="{{ $turnoActivo->id }}">

                <div class="space-y-3">
                    <h2 class="text-title-medium font-title-medium text-default-font">Ticket de venta</h2>

                    <x-ui.combobox name="socio_id" label="Cliente / Socio (opcional)" :endpoint="route('buscar.socios')" :selected="$socioSeleccionado ? ['id' => $socioSeleccionado->id, 'label' => $socioSeleccionado->nombre_completo] : null" />

                    <div class="max-h-64 space-y-2 overflow-y-auto pt-1">
                        <template x-for="(item, idx) in carrito" :key="item.id">
                            <div class="flex items-center justify-between gap-2 rounded-2xl bg-surface-low px-3.5 py-2.5">
                                <input type="hidden" :name="`items[${idx}][producto_id]`" :value="item.id">
                                <input type="hidden" :name="`items[${idx}][cantidad]`" :value="item.cantidad">
                                <div class="min-w-0">
                                    <p class="truncate text-caption font-body-bold text-default-font" x-text="item.nombre"></p>
                                    <p class="text-[11px] tabular-nums text-subtext-color" x-text="fmt(item.precio) + ' c/u'"></p>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button type="button" @click="cambiar(item.id, -1)" class="size-7 rounded-pill bg-surface-lowest text-default-font cursor-pointer">−</button>
                                    <span class="w-6 text-center text-caption tabular-nums" x-text="item.cantidad"></span>
                                    <button type="button" @click="cambiar(item.id, 1)" class="size-7 rounded-pill bg-surface-lowest text-default-font cursor-pointer">+</button>
                                </div>
                            </div>
                        </template>
                        <p x-show="carrito.length === 0" class="py-8 text-center text-caption font-caption text-subtext-color">
                            Toca un producto del catálogo para agregarlo.
                        </p>
                    </div>
                </div>

                <div class="space-y-3 border-t border-solid border-surface-high pt-3">
                    <x-ui.select name="metodo" label="Método de pago" value="Efectivo" :options="[
                        'Efectivo' => 'Efectivo',
                        'Tarjeta' => 'Tarjeta',
                        'Yape / Plin' => 'Yape / Plin',
                        'Transferencia' => 'Transferencia',
                    ]" required />

                    <div class="flex items-center justify-between">
                        <span class="text-body-bold font-body-bold text-default-font">Total a cobrar</span>
                        <span class="text-headline-small font-headline-small tabular-nums text-default-font" x-text="fmt(total)"></span>
                    </div>

                    <x-ui.button type="submit" class="w-full py-3" ::disabled="carrito.length === 0">
                        Registrar y cobrar venta
                    </x-ui.button>
                </div>
            </form>
        </div>
    </div>
@endif
@endsection
