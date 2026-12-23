@extends('layouts.app')
@section('titulo', 'Compras y margen')

@section('encabezado')
    <header class="flex w-full items-center justify-between gap-3 mobile:flex-col mobile:items-start">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial · Inventario</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Compras y margen</h1>
        </div>
        @if ($puedeComprar)
            <x-ui.button variant="outlined" @click="$dispatch('abrir-drawer-proveedores')">
                Proveedores ({{ $proveedores->count() }})
            </x-ui.button>
        @endif
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-catalogo')
    @include('partials.filtro-sede-mes')

    @php
        $dinero = fn ($valor) => $valor === null ? 'Sin costo' : \App\Support\Dinero::formato(round($valor));
        $pendientes = $costos->filter(fn ($c) => $c->cantidad > 0 && is_null($c->costo_promedio_centimos))
            ->map(fn ($c) => $c->almacen_id.'-'.$c->producto_id)->values();
        $lista = $productos->pluck('nombre', 'id');
        $lugares = $almacenes->pluck('nombre', 'id');
    @endphp

    @if ($puedeComprar)
        @if ($almacenes->isNotEmpty() && $productos->isNotEmpty())
            <form method="post" action="{{ route('compras.store') }}"
                  class="w-full min-w-0 space-y-4 rounded-card bg-surface-lowest p-5 dark:border dark:border-solid dark:border-surface-high"
                  x-data="{
                      almacen: @js((string) old('almacen_id', $almacenes->first()->id)),
                      previos: @js($pendientes),
                      filas: @js(old('items', [['producto_id' => '', 'cantidad' => 1, 'costo' => '', 'inicial' => '']]))
                  }">
                @csrf
                <input type="hidden" name="sede_id" value="{{ $sede }}">
                <input type="hidden" name="clave_solicitud" value="{{ old('clave_solicitud', (string) Str::uuid()) }}">
                <h2 class="text-title-medium font-title-medium text-default-font">Registrar compra de hoy</h2>

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="min-w-0">
                        <label for="compra-almacen" class="mb-1.5 block text-caption font-body-bold text-default-font">Almacén</label>
                        <select id="compra-almacen" name="almacen_id" x-model="almacen"
                                class="fc-select rounded-control w-full min-w-0 px-3.5 py-2.5 text-body font-body text-default-font outline-none" required>
                            @foreach ($almacenes as $a)
                                <option value="{{ $a->id }}">{{ $a->nombre }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0">
                        <label for="compra-proveedor" class="mb-1.5 block text-caption font-body-bold text-default-font">Proveedor</label>
                        <select id="compra-proveedor" name="proveedor_id"
                                class="fc-select rounded-control w-full min-w-0 px-3.5 py-2.5 text-body font-body text-default-font outline-none">
                            <option value="">Sin proveedor</option>
                            @foreach ($proveedores->where('activo', true) as $p)
                                <option value="{{ $p->id }}" @selected(old('proveedor_id') == $p->id)>{{ $p->nombre }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="min-w-0 sm:col-span-2 lg:col-span-1">
                        <x-ui.input name="referencia" label="Referencia opcional" maxlength="100" />
                    </div>
                </div>

                <div class="space-y-3">
                    <template x-for="(fila, i) in filas" :key="i">
                        <div class="grid grid-cols-1 items-end gap-3 rounded-2xl border border-solid border-surface-high bg-surface-low p-3.5 sm:grid-cols-12">
                            <div class="min-w-0 sm:col-span-5">
                                <label class="mb-1 block text-caption font-caption text-subtext-color">Producto</label>
                                <select class="fc-select rounded-control w-full min-w-0 max-w-full px-3 py-2 text-body font-body text-default-font outline-none"
                                        x-model="fila.producto_id"
                                        :name="'items[' + i + '][producto_id]'"
                                        required>
                                    <option value="">Seleccionar</option>
                                    @foreach ($productos as $p)
                                        <option value="{{ $p->id }}">{{ $p->nombre }} · {{ $p->sku }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="min-w-0 sm:col-span-2">
                                <label class="mb-1 block text-caption font-caption text-subtext-color">Unidades</label>
                                <input class="block w-full min-w-0 rounded-control border border-solid border-surface-high bg-surface-lowest px-3 py-2 text-body font-body tabular-nums text-default-font outline-none focus:border-brand-primary"
                                       type="number" min="1" required x-model="fila.cantidad" :name="'items[' + i + '][cantidad]'">
                            </div>

                            <div class="min-w-0 sm:col-span-3">
                                <label class="mb-1 block text-caption font-caption text-subtext-color">Costo unitario (S/)</label>
                                <input class="block w-full min-w-0 rounded-control border border-solid border-surface-high bg-surface-lowest px-3 py-2 text-body font-body tabular-nums text-default-font outline-none focus:border-brand-primary"
                                       type="number" min="0.01" step="0.01" required x-model="fila.costo" :name="'items[' + i + '][costo]'">
                            </div>

                            <div class="flex items-center justify-end sm:col-span-2">
                                <button type="button"
                                        class="cursor-pointer rounded-pill px-3 py-1.5 text-caption font-caption text-error-text transition hover:bg-error-bg"
                                        x-show="filas.length > 1"
                                        @click="filas.splice(i, 1)">
                                    Quitar
                                </button>
                            </div>

                            <template x-if="previos.includes(almacen + '-' + fila.producto_id)">
                                <div class="min-w-0 sm:col-span-12">
                                    <label class="mb-1 block text-caption font-caption text-alert-text">Costo unitario del stock previo (S/)</label>
                                    <input class="block w-full max-w-xs rounded-control border border-solid border-surface-high bg-surface-lowest px-3 py-2 text-body font-body tabular-nums text-default-font outline-none focus:border-brand-primary"
                                           type="number" min="0" step="0.01" required x-model="fila.inicial" :name="'items[' + i + '][inicial]'">
                                </div>
                            </template>
                        </div>
                    </template>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <button type="button"
                            class="cursor-pointer rounded-pill bg-surface-low px-4 py-2 text-caption font-body-bold text-brand-primary transition hover:bg-surface-container"
                            x-show="filas.length < 100"
                            @click="filas.push({ producto_id: '', cantidad: 1, costo: '', inicial: '' })">
                        + Otro producto
                    </button>

                    <div class="flex flex-wrap items-center gap-4">
                        <span class="text-body-bold font-body-bold tabular-nums text-default-font"
                              x-text="'Total S/ ' + (filas.reduce((s, f) => s + Math.round((Number(f.costo) || 0) * 100) * (Number(f.cantidad) || 0), 0) / 100).toFixed(2)"></span>
                        <x-ui.button type="submit">Registrar e ingresar stock</x-ui.button>
                    </div>
                </div>
            </form>
        @else
            <div class="w-full rounded-card bg-surface-lowest p-5 text-body text-subtext-color dark:border dark:border-solid dark:border-surface-high">
                Crea un almacén y al menos un producto para registrar compras.
            </div>
        @endif

        {{-- Drawer de Proveedores --}}
        <div x-data="{
                 drawerAbierto: false,
                 abrir() {
                     const dlg = this.$refs.drawerProveedores;
                     if (!dlg) return;
                     delete dlg.dataset.closing;
                     this.drawerAbierto = true;
                     if (!dlg.open) dlg.showModal();
                 },
                 cerrar() {
                     const dlg = this.$refs.drawerProveedores;
                     if (!dlg || !dlg.open || dlg.dataset.closing) return;
                     dlg.dataset.closing = '1';
                     const finalizar = () => {
                         delete dlg.dataset.closing;
                         this.drawerAbierto = false;
                         if (dlg.open) dlg.close();
                     };
                     if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                         finalizar();
                         return;
                     }
                     dlg.addEventListener('transitionend', (e) => {
                         if (e.target === dlg) finalizar();
                     }, { once: true });
                     setTimeout(finalizar, 320);
                 }
             }"
             @abrir-drawer-proveedores.window="abrir()"
             @keydown.escape.window="if (drawerAbierto) cerrar()">
            <dialog x-ref="drawerProveedores"
                    aria-labelledby="drawer-proveedores-titulo"
                    @click="if ($event.target === $refs.drawerProveedores) cerrar()"
                    @cancel.prevent="cerrar()"
                    @close="drawerAbierto = false"
                    class="fc-drawer w-full max-w-lg flex-col overflow-hidden border-l border-solid border-surface-high bg-surface-lowest p-0 text-default-font shadow-[-16px_0_48px_-24px_rgba(0,0,0,0.35)]">
                <div class="flex shrink-0 items-center justify-between gap-3 border-b border-solid border-surface-high px-6 py-4">
                    <div>
                        <h2 id="drawer-proveedores-titulo" class="text-title-large font-title-large text-default-font">
                            Proveedores de la sede ({{ $proveedores->count() }})
                        </h2>
                        <p class="mt-0.5 text-caption font-caption text-subtext-color">Administra tus proveedores sin salir de Compras.</p>
                    </div>
                    <button type="button" @click="cerrar()" autofocus aria-label="Cerrar"
                            class="flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-lg text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                        <x-ui.icon name="close" class="text-[20px]" />
                    </button>
                </div>

                <div class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto px-6 py-5">
                    @include('inventario.proveedor', ['proveedor' => null])
                    @foreach ($proveedores as $proveedor)
                        @include('inventario.proveedor')
                    @endforeach
                </div>
            </dialog>
        </div>
    @endif

    <details class="w-full min-w-0 rounded-card bg-surface-lowest p-5 dark:border dark:border-solid dark:border-surface-high">
        <summary class="cursor-pointer text-body-bold font-body-bold text-default-font">Stock actual y costo promedio por unidad</summary>
        <div class="mt-3 space-y-2 text-caption font-caption text-subtext-color">
            @forelse ($costos as $c)
                <p class="break-words">{{ $lugares[$c->almacen_id] ?? 'Almacén' }} · <strong class="text-default-font">{{ $lista[$c->producto_id] ?? 'Producto retirado' }}</strong> · {{ $c->cantidad }} unidades · {{ $dinero($c->costo_promedio_centimos) }}</p>
            @empty
                <p>Sin existencias registradas en esta sede.</p>
            @endforelse
        </div>
    </details>

    @if ($puedeVer)
        <section class="w-full min-w-0 space-y-3">
            <div class="px-1">
                <h2 class="text-title-medium font-title-medium text-default-font">Margen bruto del mes</h2>
                <p class="text-caption font-caption text-subtext-color">Incluye ventas por cobrar y descuenta devoluciones proporcionales. Si falta un costo histórico, se omite el margen de ese producto.</p>
            </div>

            <x-ui.table responsive :headers="['Producto', 'Unidades', 'Venta neta', 'Costo', 'Ganancia bruta', 'Margen']" label="Margen bruto del mes">
                @forelse ($rentabilidad as $r)
                    <tr>
                        <td data-label="Producto" class="px-5 py-3 text-body-bold font-body-bold text-default-font">{{ $r->nombre }}</td>
                        <td data-label="Unidades" class="px-5 py-3 tabular-nums">{{ $r->unidades }}</td>
                        <td data-label="Venta neta" class="px-5 py-3 tabular-nums">{{ $dinero($r->venta_centimos) }}</td>
                        <td data-label="Costo" class="px-5 py-3 tabular-nums">{{ $dinero($r->costo_centimos) }}</td>
                        <td data-label="Ganancia bruta" class="px-5 py-3 tabular-nums">{{ $dinero($r->ganancia_centimos) }}</td>
                        <td data-label="Margen" class="px-5 py-3 tabular-nums">{{ $r->margen === null ? '—' : $r->margen.'%' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-5 py-4 text-caption font-caption text-subtext-color">Sin ventas en este mes.</td>
                    </tr>
                @endforelse
            </x-ui.table>
        </section>
    @endif

    <section class="w-full min-w-0 space-y-3 rounded-card bg-surface-lowest p-5 dark:border dark:border-solid dark:border-surface-high">
        <h2 class="text-title-medium font-title-medium text-default-font">Compras del mes</h2>
        @forelse ($historial as $c)
            <details class="border-b border-solid border-surface-high py-2.5 last:border-b-0">
                <summary class="cursor-pointer break-words text-caption font-body-bold text-default-font">
                    #{{ $c->id }} · {{ \Illuminate\Support\Carbon::parse($c->registrado_en, 'UTC')->timezone('America/Lima')->format('d/m H:i') }} · {{ $lugares[$c->almacen_id] ?? 'Almacén' }} · {{ $proveedores->firstWhere('id', $c->proveedor_id)?->nombre ?? 'Sin proveedor' }} @if ($c->referencia) · {{ $c->referencia }} @endif · {{ $dinero($c->total_centimos) }}
                </summary>
                <div class="mt-2 space-y-1 pl-4 text-caption font-caption text-subtext-color">
                    @foreach ($lineas[$c->id] ?? [] as $item)
                        <p>{{ $item->nombre }} · {{ $item->cantidad }} × {{ $dinero($item->costo_unitario_centimos) }}</p>
                    @endforeach
                </div>
            </details>
        @empty
            <p class="text-caption font-caption text-subtext-color">Sin compras registradas en el mes.</p>
        @endforelse
        {{ $historial->links() }}
    </section>
@endsection
