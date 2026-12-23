@extends('layouts.app')
@section('titulo', 'Productos y stock')

@section('encabezado')
    <header class="flex w-full items-center justify-between gap-3 mobile:flex-col mobile:items-start">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial · Inventario</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Productos y stock</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($incluyeInventario && $almacenes->count() > 1)
                <x-ui.button variant="ghost" :href="route('inventario.index')">Por almacén</x-ui.button>
            @endif
            <x-ui.button variant="outlined" @click="$dispatch('abrir-drawer-categorias')">
                Categorías ({{ $categorias->count() }})
            </x-ui.button>
            <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-producto')">Nuevo producto</x-ui.button>
        </div>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-catalogo')

    @php
        $estadosPills = [
            'activos' => ['label' => 'Activos', 'count' => $conteos['activos'] ?? 0],
        ];
        if ($incluyeInventario) {
            $estadosPills['bajo'] = ['label' => 'Bajo', 'count' => $conteos['bajo'] ?? 0];
            $estadosPills['agotado'] = ['label' => 'Agotados', 'count' => $conteos['agotado'] ?? 0];
        }
        $estadosPills['retirados'] = ['label' => 'Retirados', 'count' => $conteos['retirados'] ?? 0];
        $estadosPills['todos'] = ['label' => 'Todos', 'count' => null];
    @endphp

    <div class="flex w-full flex-col gap-3 rounded-card bg-surface-lowest px-4 py-3.5 dark:border dark:border-solid dark:border-surface-high">
        <div class="flex flex-wrap items-center gap-2">
            @foreach ($estadosPills as $claveEstado => $metaEstado)
                <a href="{{ route('productos.index', array_merge($filtros, ['estado' => $claveEstado])) }}"
                   @if ($filtros['estado'] === $claveEstado) aria-current="page" @endif
                   @class([
                       'inline-flex items-center gap-1.5 rounded-pill px-3.5 py-1.5 text-caption font-caption transition',
                       'bg-brand-primary text-on-brand-primary' => $filtros['estado'] === $claveEstado,
                       'bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font' => $filtros['estado'] !== $claveEstado,
                   ])>
                    <span>{{ $metaEstado['label'] }}</span>
                    @if ($metaEstado['count'] !== null)
                        <span @class([
                            'rounded-pill px-1.5 py-0.5 text-[11px] font-caption tabular-nums leading-none',
                            'bg-on-brand-primary/20 text-on-brand-primary' => $filtros['estado'] === $claveEstado,
                            'bg-surface-container text-subtext-color' => $filtros['estado'] !== $claveEstado,
                        ])>{{ $metaEstado['count'] }}</span>
                    @endif
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('productos.index') }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="estado" value="{{ $filtros['estado'] }}">
            <input type="search" name="q" value="{{ $filtros['q'] }}" placeholder="Buscar por nombre o SKU..."
                   aria-label="Buscar por nombre o SKU"
                   class="min-w-0 flex-1 rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">

            <select name="categoria_id" onchange="this.form.submit()" aria-label="Filtrar por categoría"
                    class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">
                <option value="">Todas las categorías</option>
                @foreach ($categorias as $c)
                    <option value="{{ $c->id }}" @selected((int) $filtros['categoria_id'] === (int) $c->id)>{{ $c->nombre }}</option>
                @endforeach
            </select>

            @if ($filtros['q'] !== '' || ! empty($filtros['categoria_id']) || $filtros['estado'] !== 'activos')
                <a href="{{ route('productos.index') }}"
                   class="rounded-pill px-3 py-1.5 text-caption font-caption text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                    Limpiar ×
                </a>
            @endif
        </form>
    </div>

    @if ($productos->isEmpty())
        <div class="w-full rounded-card bg-surface-lowest p-6 dark:border dark:border-solid dark:border-surface-high">
            <x-ui.empty-state icono="box" titulo="Sin productos en esta vista" descripcion="Cambia el filtro o agrega un producto para vender en el punto de venta." />
        </div>
    @else
        @php
            $headersTabla = $incluyeInventario
                ? ['Producto / SKU', 'Categoría', 'Precio', 'Stock', 'Acciones']
                : ['Producto / SKU', 'Categoría', 'Precio', 'Acciones'];
        @endphp

        <x-ui.table responsive :headers="$headersTabla" label="Productos y stock">
            @foreach ($productos as $prod)
                @php
                    $stockTotal = (int) ($prod->stock_total ?? 0);
                    $minimoTotal = (int) ($prod->minimo_total ?? 0);
                    $precioFmt = \App\Support\Dinero::formato((int) $prod->precio_centimos, $moneda);
                    $precioInput = number_format($prod->precio_centimos / 100, 2, '.', '');
                @endphp
                <tr @class(['transition hover:bg-surface-low/60', 'fc-list-deferred' => $loop->index >= 10])>
                    <td data-label="Producto" class="px-5 py-3.5">
                        <div class="flex min-w-0 flex-col items-start gap-0.5 sm:items-start">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-body-bold font-body-bold text-default-font">{{ $prod->nombre }}</span>
                                @if ($prod->retirado_en !== null)
                                    <x-ui.badge tono="gris">Retirado</x-ui.badge>
                                @endif
                            </div>
                            <span class="font-mono text-[11px] text-subtext-color">{{ $prod->sku }}</span>
                        </div>
                    </td>

                    <td data-label="Categoría" class="px-5 py-3.5 text-caption font-caption text-subtext-color">
                        {{ $prod->categoria?->nombre ?? 'Sin categoría' }}
                    </td>

                    <td data-label="Precio" class="px-5 py-3.5 text-body-bold font-body-bold tabular-nums text-default-font">
                        {{ $precioFmt }}
                    </td>

                    @if ($incluyeInventario)
                        <td data-label="Stock" class="px-5 py-3.5">
                            <div class="inline-flex items-center gap-2">
                                <span class="text-body font-body tabular-nums text-default-font">{{ $stockTotal }} unid.</span>
                                @if ($stockTotal <= 0)
                                    <x-ui.badge tono="rojo">Agotado</x-ui.badge>
                                @elseif ($minimoTotal > 0 && $stockTotal <= $minimoTotal)
                                    <x-ui.badge tono="ambar">Bajo</x-ui.badge>
                                @else
                                    <x-ui.badge tono="verde">OK</x-ui.badge>
                                @endif
                            </div>
                        </td>
                    @endif

                    <td data-label="Acciones" class="px-5 py-3.5">
                        <div class="flex flex-wrap items-center justify-end gap-1.5 sm:justify-start">
                            @if ($puedeIngresarStock && $prod->retirado_en === null)
                                <button type="button"
                                        @click="$dispatch('abrir-stock-rapido', {
                                            producto_id: {{ $prod->id }},
                                            nombre: @js($prod->nombre),
                                            sku: @js($prod->sku),
                                            tipo: 'ingreso'
                                        }); $dispatch('abrir-modal', 'movimiento-rapido')"
                                        class="inline-flex min-h-8 cursor-pointer items-center rounded-pill bg-brand-primary px-3 py-1 text-caption font-body-bold text-on-brand-primary transition hover:opacity-90">
                                    + Stock
                                </button>
                                <button type="button"
                                        @click="$dispatch('abrir-stock-rapido', {
                                            producto_id: {{ $prod->id }},
                                            nombre: @js($prod->nombre),
                                            sku: @js($prod->sku),
                                            tipo: 'ajuste'
                                        }); $dispatch('abrir-modal', 'movimiento-rapido')"
                                        class="inline-flex min-h-8 cursor-pointer items-center rounded-pill bg-surface-container px-3 py-1 text-caption font-caption text-default-font transition hover:bg-surface-high">
                                    Ajustar
                                </button>
                            @endif

                            <button type="button"
                                    @click="$dispatch('abrir-editar-producto', {
                                        id: {{ $prod->id }},
                                        sku: @js($prod->sku),
                                        nombre: @js($prod->nombre),
                                        categoria_id: @js((string) ($prod->categoria_id ?? '')),
                                        precio: @js($precioInput),
                                        url: @js(route('productos.update', $prod->id))
                                    }); $dispatch('abrir-modal', 'editar-producto')"
                                    class="inline-flex min-h-8 cursor-pointer items-center rounded-pill bg-surface-low px-3 py-1 text-caption font-caption text-default-font transition hover:bg-surface-container">
                                Editar
                            </button>

                            <form method="POST" action="{{ route('productos.estado', $prod->id) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" data-submit-lock
                                        class="inline-flex min-h-8 cursor-pointer items-center rounded-pill bg-surface-low px-3 py-1 text-caption font-caption text-subtext-color transition hover:bg-surface-container hover:text-default-font">
                                    {{ $prod->retirado_en === null ? 'Retirar' : 'Activar' }}
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            @endforeach

            @if ($productos->hasPages())
                <x-slot:pie>
                    <x-ui.pagination :paginator="$productos" />
                </x-slot:pie>
            @endif
        </x-ui.table>
    @endif

    {{-- Drawer de Categorías --}}
    <div x-data="{
             drawerAbierto: false,
             abrir() {
                 const dlg = this.$refs.drawerCategorias;
                 if (!dlg) return;
                 delete dlg.dataset.closing;
                 this.drawerAbierto = true;
                 if (!dlg.open) dlg.showModal();
             },
             cerrar() {
                 const dlg = this.$refs.drawerCategorias;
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
         @abrir-drawer-categorias.window="abrir()"
         @keydown.escape.window="if (drawerAbierto) cerrar()">
        <dialog x-ref="drawerCategorias"
                aria-labelledby="drawer-categorias-titulo"
                @click="if ($event.target === $refs.drawerCategorias) cerrar()"
                @cancel.prevent="cerrar()"
                @close="drawerAbierto = false"
                class="fc-drawer w-full max-w-md flex-col overflow-hidden border-l border-solid border-surface-high bg-surface-lowest p-0 text-default-font shadow-[-16px_0_48px_-24px_rgba(0,0,0,0.35)]">
            <div class="flex shrink-0 items-center justify-between gap-3 border-b border-solid border-surface-high px-6 py-4">
                <div>
                    <h2 id="drawer-categorias-titulo" class="text-title-large font-title-large text-default-font">
                        Categorías ({{ $categorias->count() }})
                    </h2>
                    <p class="mt-0.5 text-caption font-caption text-subtext-color">Agrupa productos para filtrar en catálogo y POS.</p>
                </div>
                <button type="button" @click="cerrar()" autofocus aria-label="Cerrar"
                        class="flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-lg text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                    <x-ui.icon name="close" class="text-[20px]" />
                </button>
            </div>

            <div class="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-6 py-5">
                <form method="POST" action="{{ route('categorias.store') }}" class="flex items-end gap-2 rounded-2xl border border-solid border-surface-high bg-surface-low p-3.5">
                    @csrf
                    <div class="min-w-0 flex-1">
                        <label for="drawer-nueva-categoria" class="mb-1 block text-caption font-body-bold text-default-font">Nueva categoría</label>
                        <input id="drawer-nueva-categoria"
                               type="text"
                               name="nombre"
                               maxlength="120"
                               required
                               placeholder="Ej. Suplementos, Bebidas..."
                               class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3 py-2 text-body font-body text-default-font outline-none focus:border-brand-primary">
                    </div>
                    <x-ui.button type="submit">Agregar</x-ui.button>
                </form>

                @if ($categorias->isEmpty())
                    <p class="text-caption font-caption text-subtext-color">Aún no hay categorías registradas.</p>
                @else
                    <ul class="divide-y divide-surface-high rounded-2xl border border-solid border-surface-high bg-surface-lowest">
                        @foreach ($categorias as $c)
                            <li class="p-3.5">
                                <form method="POST" action="{{ route('categorias.update', $c->id) }}" class="flex items-center gap-2">
                                    @csrf
                                    @method('PUT')
                                    <input type="text"
                                           name="nombre"
                                           value="{{ $c->nombre }}"
                                           maxlength="120"
                                           required
                                           aria-label="Nombre de categoría {{ $c->nombre }}"
                                           class="min-w-0 flex-1 rounded-control border border-solid border-surface-high bg-surface-low px-3 py-1.5 text-caption font-body text-default-font outline-none focus:border-brand-primary">
                                    <span class="shrink-0 rounded-pill bg-surface-container px-2 py-0.5 text-[11px] font-caption tabular-nums text-subtext-color">
                                        {{ $c->productos_count }}
                                    </span>
                                    <button type="submit" data-submit-lock
                                            class="shrink-0 cursor-pointer rounded-pill bg-surface-container px-3 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-high">
                                        Guardar
                                    </button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </dialog>
    </div>
@endsection

@push('modales')
    <x-ui.modal id="nuevo-producto" titulo="Nuevo producto" subtitulo="Agrégale precio, categoría y stock inicial opcional">
        <form method="POST" action="{{ route('productos.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="clave_solicitud" value="{{ old('clave_solicitud', (string) \Illuminate\Support\Str::uuid()) }}">

            <div class="grid gap-3 sm:grid-cols-2">
                <x-ui.input id="nuevo-prod-sku" name="sku" label="Código / SKU" placeholder="AG500" required />
                <x-ui.input id="nuevo-prod-precio" name="precio" label="Precio ({{ $moneda }})" type="number" step="0.01" min="0" placeholder="3.50" required />
            </div>
            <x-ui.input id="nuevo-prod-nombre" name="nombre" label="Nombre del producto" placeholder="Agua mineral 500 ml" required />
            <x-ui.select id="nuevo-prod-categoria" name="categoria_id" label="Categoría" placeholder="Sin categoría">
                @foreach ($categorias as $c)
                    <option value="{{ $c->id }}" @selected((string) old('categoria_id') === (string) $c->id)>{{ $c->nombre }}</option>
                @endforeach
            </x-ui.select>

            @if ($puedeIngresarStock)
                <div class="space-y-3 rounded-2xl border border-solid border-surface-high bg-surface-low p-3.5">
                    <div>
                        <p class="text-body-bold font-body-bold text-default-font">Stock inicial (opcional)</p>
                        <p class="text-[11px] text-subtext-color">Registra unidades iniciales en el mismo paso sin ir a Movimientos.</p>
                    </div>

                    @if ($almacenesIngreso->count() === 1)
                        @php $unicoAlmacen = $almacenesIngreso->first(); @endphp
                        <input type="hidden" name="almacen_id" value="{{ $unicoAlmacen->id }}">
                        <p class="text-caption font-caption text-subtext-color">
                            Almacén: <strong class="text-default-font">{{ $unicoAlmacen->nombre }}</strong> ({{ $unicoAlmacen->sede?->nombre }})
                        </p>
                    @else
                        <div>
                            <label for="nuevo-prod-almacen" class="mb-1 block text-caption font-caption text-subtext-color">Almacén</label>
                            <select id="nuevo-prod-almacen" name="almacen_id"
                                    class="fc-select rounded-control w-full px-3.5 py-2.5 text-body font-body text-default-font outline-none">
                                @foreach ($almacenesIngreso as $alm)
                                    <option value="{{ $alm->id }}" @selected((string) old('almacen_id') === (string) $alm->id)>
                                        {{ $alm->sede?->nombre }} · {{ $alm->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label for="nuevo-prod-stock" class="mb-1 block text-caption font-caption text-subtext-color">Cantidad</label>
                            <input id="nuevo-prod-stock"
                                   type="number"
                                   name="stock_inicial"
                                   min="0"
                                   value="{{ old('stock_inicial') }}"
                                   placeholder="0"
                                   class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3 py-2 text-body font-body tabular-nums text-default-font outline-none focus:border-brand-primary">
                        </div>
                        <div>
                            <label for="nuevo-prod-costo" class="mb-1 block text-caption font-caption text-subtext-color">Costo unitario ({{ $moneda }})</label>
                            <input id="nuevo-prod-costo"
                                   type="number"
                                   name="costo_unitario"
                                   step="0.01"
                                   min="0"
                                   value="{{ old('costo_unitario') }}"
                                   placeholder="0.00"
                                   class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3 py-2 text-body font-body tabular-nums text-default-font outline-none focus:border-brand-primary">
                        </div>
                        <div>
                            <label for="nuevo-prod-minimo" class="mb-1 block text-caption font-caption text-subtext-color">Stock mínimo</label>
                            <input id="nuevo-prod-minimo"
                                   type="number"
                                   name="minimo"
                                   min="0"
                                   value="{{ old('minimo') }}"
                                   placeholder="0"
                                   class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3 py-2 text-body font-body tabular-nums text-default-font outline-none focus:border-brand-primary">
                        </div>
                    </div>
                </div>
            @endif

            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-producto')">Cancelar</x-ui.button>
                <x-ui.button type="submit">Crear producto</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal id="editar-producto" titulo="Editar producto">
        <form x-data="{
                  actionUrl: '',
                  sku: '',
                  nombre: '',
                  categoriaId: '',
                  precio: ''
              }"
              @abrir-editar-producto.window="
                  actionUrl = $event.detail.url || '';
                  sku = $event.detail.sku || '';
                  nombre = $event.detail.nombre || '';
                  categoriaId = $event.detail.categoria_id || '';
                  precio = $event.detail.precio || '';
              "
              method="POST"
              :action="actionUrl"
              class="space-y-4">
            @csrf
            @method('PUT')
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="editar-prod-sku" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Código / SKU</label>
                    <input id="editar-prod-sku" name="sku" type="text" x-model="sku" required
                           class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3.5 py-2.5 text-body font-body text-default-font outline-none focus:border-brand-primary">
                </div>
                <div>
                    <label for="editar-prod-precio" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Precio ({{ $moneda }})</label>
                    <input id="editar-prod-precio" name="precio" type="number" step="0.01" min="0" x-model="precio" required
                           class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3.5 py-2.5 text-body font-body tabular-nums text-default-font outline-none focus:border-brand-primary">
                </div>
            </div>
            <div>
                <label for="editar-prod-nombre" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Nombre del producto</label>
                <input id="editar-prod-nombre" name="nombre" type="text" x-model="nombre" required
                       class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3.5 py-2.5 text-body font-body text-default-font outline-none focus:border-brand-primary">
            </div>
            <div>
                <label for="editar-prod-categoria" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Categoría</label>
                <select id="editar-prod-categoria" name="categoria_id" x-model="categoriaId"
                        class="fc-select rounded-control w-full px-3.5 py-2.5 text-body font-body text-default-font outline-none">
                    <option value="">Sin categoría</option>
                    @foreach ($categorias as $c)
                        <option value="{{ $c->id }}">{{ $c->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-producto')">Cancelar</x-ui.button>
                <x-ui.button type="submit">Guardar</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    @if ($puedeIngresarStock)
        <x-ui.modal id="movimiento-rapido" titulo="Actualizar stock">
            <form x-data="{
                      productoId: '',
                      nombre: '',
                      sku: '',
                      tipo: 'ingreso',
                      sentido: 'entrada',
                      cantidad: '1',
                      minimo: '',
                      nota: '',
                      claveSolicitud: '',
                      nuevaClave() {
                          return (window.crypto && typeof window.crypto.randomUUID === 'function')
                              ? window.crypto.randomUUID()
                              : String(Date.now()) + '-' + Math.random().toString(16).slice(2);
                      }
                  }"
                  @abrir-stock-rapido.window="
                      productoId = String($event.detail.producto_id || '');
                      nombre = $event.detail.nombre || '';
                      sku = $event.detail.sku || '';
                      tipo = $event.detail.tipo || 'ingreso';
                      sentido = 'entrada';
                      cantidad = '1';
                      minimo = '';
                      nota = '';
                      claveSolicitud = nuevaClave();
                  "
                  method="POST"
                  action="{{ route('inventario.movimientos.store') }}"
                  class="space-y-4">
                @csrf
                <input type="hidden" name="volver" value="productos">
                <input type="hidden" name="clave_solicitud" :value="claveSolicitud">
                <input type="hidden" name="producto_id" :value="productoId">
                <input type="hidden" name="tipo" :value="tipo">

                <div class="rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-2.5">
                    <p class="text-body-bold font-body-bold text-default-font" x-text="nombre"></p>
                    <p class="font-mono text-[11px] text-subtext-color" x-text="sku"></p>
                </div>

                @if ($almacenesIngreso->count() === 1)
                    @php $unicoAlm = $almacenesIngreso->first(); @endphp
                    <input type="hidden" name="almacen_id" value="{{ $unicoAlm->id }}">
                @else
                    <div>
                        <label for="mov-rapido-almacen" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Almacén</label>
                        <select id="mov-rapido-almacen" name="almacen_id" required
                                class="fc-select rounded-control w-full px-3.5 py-2.5 text-body font-body text-default-font outline-none">
                            @foreach ($almacenesIngreso as $alm)
                                <option value="{{ $alm->id }}">{{ $alm->sede?->nombre }} · {{ $alm->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div x-show="tipo === 'ajuste'" x-cloak>
                    <label for="mov-rapido-sentido" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Sentido del ajuste</label>
                    <select id="mov-rapido-sentido" name="sentido" x-model="sentido"
                            class="fc-select rounded-control w-full px-3.5 py-2.5 text-body font-body text-default-font outline-none">
                        <option value="entrada">Sumar al stock (+)</option>
                        <option value="salida">Restar del stock (-)</option>
                    </select>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="mov-rapido-cantidad" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Cantidad</label>
                        <input id="mov-rapido-cantidad" name="cantidad" type="number" min="1" x-model="cantidad" required
                               class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3.5 py-2.5 text-body font-body tabular-nums text-default-font outline-none focus:border-brand-primary">
                    </div>
                    <div>
                        <label for="mov-rapido-minimo" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Stock mínimo (opcional)</label>
                        <input id="mov-rapido-minimo" name="minimo" type="number" min="0" x-model="minimo" placeholder="Mantener"
                               class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3.5 py-2.5 text-body font-body tabular-nums text-default-font outline-none focus:border-brand-primary">
                    </div>
                </div>

                <div>
                    <label for="mov-rapido-nota" class="mb-1.5 block text-body-bold font-body-bold text-default-font">
                        Nota <span x-text="tipo === 'ajuste' ? '(obligatoria)' : '(opcional)'" class="text-caption font-caption text-subtext-color"></span>
                    </label>
                    <input id="mov-rapido-nota" name="nota" type="text" maxlength="500" x-model="nota"
                           :required="tipo === 'ajuste'"
                           placeholder="Ej. Reposición proveedor o conteo físico"
                           class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3.5 py-2.5 text-body font-body text-default-font outline-none focus:border-brand-primary">
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'movimiento-rapido')">Cancelar</x-ui.button>
                    <x-ui.button type="submit" x-text="tipo === 'ajuste' ? 'Registrar ajuste' : 'Agregar stock'">Guardar</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
@endpush
