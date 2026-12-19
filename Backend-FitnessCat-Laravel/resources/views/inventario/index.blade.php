@extends('layouts.app')
@section('titulo', 'Existencias')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial · Catálogo e inventario</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Existencias</h1>
        </div>
        @permiso('inventario.ingresar')
            @if ($almacenesIngreso->isNotEmpty())
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.button variant="outlined" @click="$dispatch('abrir-modal', 'nuevo-movimiento-rapido')">
                        Movimiento rápido
                    </x-ui.button>
                    <x-ui.button :href="route('inventario.movimientos.crear')">
                        Registrar movimiento
                    </x-ui.button>
                </div>
            @endif
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-catalogo')

    <div class="grid w-full gap-4 sm:grid-cols-2 @funcion('bajo_inventario') lg:grid-cols-3 @endfuncion">
        <x-ui.stat titulo="Registros de stock" :valor="$resumen['total_registros']" />
        <x-ui.stat titulo="Unidades disponibles" :valor="$resumen['unidades_totales']" />
        @funcion('bajo_inventario')
            <x-ui.stat titulo="Productos bajo mínimo"
                       :valor="$resumen['bajo_minimo']"
                       :detalle="$resumen['bajo_minimo'] > 0 ? 'Requiere reposición' : 'Stock saludable'"
                       :detalleTono="$resumen['bajo_minimo'] > 0 ? 'ambar' : 'verde'" />
        @endfuncion
    </div>

    @php
        $hayFiltros = $filtros['q'] !== ''
            || $filtros['almacen_id'] !== ''
            || $filtros['categoria_id'] !== ''
            || ! empty($filtros['bajo_minimo'])
            || $filtros['sede_id'] !== '';
    @endphp

    <x-ui.table label="Existencias" :headers="['Producto', 'Categoría', 'Almacén', 'Stock', 'Estado / Mínimo', 'Vencimiento', 'Acciones']">
        <x-slot:filtros>
            <form method="GET" action="{{ route('inventario.index') }}" class="flex flex-wrap items-center gap-2">
                @if ($filtros['sede_id'] !== '')
                    <input type="hidden" name="sede_id" value="{{ $filtros['sede_id'] }}">
                @endif

                <input type="search"
                       name="q"
                       value="{{ $filtros['q'] }}"
                       placeholder="Buscar por producto o SKU..."
                       aria-label="Buscar por producto o SKU"
                       class="min-w-52 flex-1 rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">

                <select name="almacen_id"
                        onchange="this.form.submit()"
                        aria-label="Filtrar por almacén"
                        class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">
                    <option value="">Todos los almacenes</option>
                    @foreach ($almacenes as $almacen)
                        <option value="{{ $almacen->id }}" @selected((int) $filtros['almacen_id'] === (int) $almacen->id)>
                            {{ $almacen->sede?->nombre }} · {{ $almacen->nombre }}
                        </option>
                    @endforeach
                </select>

                <select name="categoria_id"
                        onchange="this.form.submit()"
                        aria-label="Filtrar por categoría"
                        class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">
                    <option value="">Todas las categorías</option>
                    @foreach ($categorias as $categoria)
                        <option value="{{ $categoria->id }}" @selected((int) $filtros['categoria_id'] === (int) $categoria->id)>
                            {{ $categoria->nombre }}
                        </option>
                    @endforeach
                </select>

                @funcion('bajo_inventario')
                    <select name="bajo_minimo"
                            onchange="this.form.submit()"
                            aria-label="Filtrar por nivel de stock"
                            class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">
                        <option value="" @selected(empty($filtros['bajo_minimo']))>Todo el stock</option>
                        <option value="1" @selected(! empty($filtros['bajo_minimo']))>Solo bajo stock</option>
                    </select>
                @endfuncion

                <button type="submit"
                        class="rounded-pill bg-surface-container px-4 py-1.5 text-caption font-caption text-default-font cursor-pointer transition hover:bg-surface-high">
                    Filtrar
                </button>

                @if ($hayFiltros)
                    <a href="{{ route('inventario.index') }}"
                       class="rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-subtext-color transition hover:bg-surface-container hover:text-default-font">
                        Limpiar
                    </a>
                @endif
            </form>
        </x-slot:filtros>

        @forelse ($existencias as $ex)
            <tr @class(['fc-list-deferred' => $loop->index >= 10])>
                <td class="px-6 py-4">
                    <span class="block text-body-bold font-body-bold text-default-font">{{ $ex->producto?->nombre ?? 'Producto' }}</span>
                    @if ($ex->producto?->sku)
                        <span class="block font-mono text-caption text-subtext-color">{{ $ex->producto->sku }}</span>
                    @endif
                </td>

                <td class="px-6 py-4 text-caption font-caption text-subtext-color">
                    {{ $ex->producto?->categoria?->nombre ?? 'Sin categoría' }}
                </td>

                <td class="px-6 py-4">
                    <span class="block text-body font-body text-default-font">{{ $ex->almacen?->nombre ?? '—' }}</span>
                    @if ($ex->sede?->nombre)
                        <span class="block text-caption font-caption text-subtext-color">{{ $ex->sede->nombre }}</span>
                    @endif
                </td>

                <td class="px-6 py-4">
                    <span class="text-body-bold font-body-bold tabular-nums text-default-font">{{ $ex->cantidad }}</span>
                </td>

                <td class="px-6 py-4">
                    @funcion('bajo_inventario')
                        <div class="flex flex-col items-start gap-1">
                            @if ((int) $ex->cantidad <= (int) $ex->minimo)
                                <x-ui.badge tono="ambar">Bajo stock</x-ui.badge>
                            @else
                                <x-ui.badge tono="verde">Óptimo</x-ui.badge>
                            @endif
                            <span class="text-caption font-caption tabular-nums text-subtext-color">Mín. {{ $ex->minimo }}</span>
                        </div>
                    @else
                        <x-ui.badge tono="gris">Disponible</x-ui.badge>
                    @endfuncion
                </td>

                <td class="px-6 py-4 font-mono text-caption text-subtext-color whitespace-nowrap">
                    {{ $ex->fecha_vencimiento ? $ex->fecha_vencimiento->format('d/m/Y') : '—' }}
                </td>

                <td class="px-6 py-4">
                    <div class="flex flex-wrap items-center gap-1.5">
                        @permiso('inventario.ingresar')
                            <a href="{{ route('inventario.movimientos.crear', ['producto_id' => $ex->producto_id, 'almacen_id' => $ex->almacen_id]) }}"
                               class="rounded-pill bg-surface-low px-3 py-1 text-caption font-caption text-default-font transition hover:bg-surface-container">
                                Ajustar / Ingresar
                            </a>
                        @endpermiso

                        @funcion('movimientos_detallados')
                            <a href="{{ route('inventario.movimientos', ['producto_id' => $ex->producto_id, 'almacen_id' => $ex->almacen_id]) }}"
                               class="rounded-pill bg-surface-low px-3 py-1 text-caption font-caption text-subtext-color transition hover:bg-surface-container hover:text-default-font">
                                Movimientos
                            </a>
                        @endfuncion
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="7" class="p-6">
                    <x-ui.empty-state icono="box"
                                      titulo="Sin existencias registradas"
                                      descripcion="No hay registros de stock con los filtros seleccionados. Registra un ingreso o apertura para empezar." />
                </td>
            </tr>
        @endforelse

        @if ($existencias->hasPages())
            <x-slot:pie>
                <x-ui.pagination :paginator="$existencias" />
            </x-slot:pie>
        @endif
    </x-ui.table>
@endsection

@permiso('inventario.ingresar')
    @if ($almacenesIngreso->isNotEmpty())
        @push('modales')
            <x-ui.modal id="nuevo-movimiento-rapido"
                        titulo="Movimiento rápido"
                        subtitulo="Registra un ingreso, apertura, merma o ajuste directamente"
                        maxWidth="max-w-[480px]">
                <form method="POST"
                      action="{{ route('inventario.movimientos.store') }}"
                      x-data="{ tipo: @js(old('tipo', 'ingreso')), sentido: @js(old('sentido', 'entrada')) }"
                      class="space-y-4">
                    @csrf
                    <x-ui.idempotency />

                    <x-ui.select id="rapido-tipo" name="tipo" label="Tipo de movimiento" x-model="tipo" required>
                        <option value="ingreso">Ingreso de mercadería (+)</option>
                        <option value="apertura">Apertura de inventario (+)</option>
                        <option value="merma">Merma (−)</option>
                        <option value="consumo">Consumo interno (−)</option>
                        <option value="cortesia">Cortesía (−)</option>
                        <option value="vencimiento">Vencimiento (−)</option>
                        <option value="dano">Daño (−)</option>
                        <option value="perdida">Pérdida (−)</option>
                        <option value="ajuste">Ajuste de inventario (+/−)</option>
                    </x-ui.select>

                    <x-ui.select id="rapido-almacen_id" name="almacen_id" label="Almacén" required>
                        @foreach ($almacenesIngreso as $almacen)
                            <option value="{{ $almacen->id }}" @selected((string) old('almacen_id', $filtros['almacen_id'] ?: $almacenesIngreso->first()?->id) === (string) $almacen->id)>
                                {{ $almacen->sede?->nombre }} · {{ $almacen->nombre }}
                            </option>
                        @endforeach
                    </x-ui.select>

                    <x-ui.combobox id="rapido-producto_id" name="producto_id" label="Producto" :endpoint="route('buscar.productos')" warehouse-field="almacen_id" :selected="$productoSeleccionado ? ['id' => $productoSeleccionado->id, 'label' => $productoSeleccionado->nombre] : null" required />

                    <div x-show="tipo === 'ajuste'" x-cloak>
                        <x-ui.select id="rapido-sentido"
                                     name="sentido"
                                     label="Sentido del ajuste"
                                     x-model="sentido"
                                     ::disabled="tipo !== 'ajuste'">
                            <option value="entrada">+ Sumar al stock</option>
                            <option value="salida">− Restar del stock</option>
                        </x-ui.select>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-ui.input id="rapido-cantidad"
                                    name="cantidad"
                                    label="Cantidad"
                                    type="number"
                                    min="1"
                                    step="1"
                                    :value="old('cantidad', 1)"
                                    required />
                        <x-ui.input id="rapido-minimo"
                                    name="minimo"
                                    label="Stock mínimo (opcional)"
                                    type="number"
                                    min="0"
                                    step="1"
                                    :value="old('minimo')"
                                    hint="Vacío conserva el actual." />
                    </div>

                    <x-ui.textarea id="rapido-nota"
                                   name="nota"
                                   label="Nota (obligatoria en ajustes)"
                                   rows="2"
                                   placeholder="Ej. Reposición de proveedor o motivo del ajuste"
                                   ::required="tipo === 'ajuste'" />

                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-movimiento-rapido')">
                            Cancelar
                        </x-ui.button>
                        <x-ui.button type="submit">Guardar movimiento</x-ui.button>
                    </div>
                </form>
            </x-ui.modal>
        @endpush
    @endif
@endpermiso
