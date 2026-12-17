@extends('layouts.app')
@section('titulo', 'Productos')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial · Catálogo</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Productos</h1>
        </div>
        <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-producto')">Nuevo producto</x-ui.button>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-catalogo')

    <div class="w-full rounded-card bg-surface-lowest px-4 py-3">
        <form method="GET" action="{{ route('productos.index') }}" class="flex flex-wrap items-center gap-2">
            <input type="search" name="q" value="{{ $filtros['q'] }}" placeholder="Buscar por nombre o código..."
                   class="min-w-52 flex-1 rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-1.5 text-caption font-caption text-default-font outline-none">

            <select name="categoria_id" onchange="this.form.submit()"
                    class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                <option value="">Todas las categorías</option>
                @foreach ($categorias as $c)
                    <option value="{{ $c->id }}" @selected((int) $filtros['categoria_id'] === (int) $c->id)>{{ $c->nombre }}</option>
                @endforeach
            </select>

            <select name="estado" onchange="this.form.submit()"
                    class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                <option value="activos" @selected($filtros['estado'] === 'activos')>Activos</option>
                <option value="retirados" @selected($filtros['estado'] === 'retirados')>Retirados</option>
                <option value="todos" @selected($filtros['estado'] === 'todos')>Todos</option>
            </select>

            <button type="submit" class="rounded-pill bg-surface-container px-4 py-1.5 text-caption font-caption text-default-font cursor-pointer hover:bg-surface-high">
                Buscar
            </button>
        </form>
    </div>

    @if ($productos->isEmpty())
        <div class="w-full rounded-card bg-surface-lowest p-6">
            <x-ui.empty-state icono="box" titulo="Sin productos" descripcion="Agrega productos para vender en el punto de venta." />
        </div>
    @else
        <div class="grid w-full gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @foreach ($productos as $prod)
                <article @class(['card-enter flex flex-col justify-between gap-3 rounded-card bg-surface-lowest p-4', 'fc-list-deferred' => $loop->index >= 8])>
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <span class="font-mono text-[11px] text-subtext-color">{{ $prod->sku }}</span>
                            @if ($prod->retirado_en === null)
                                <x-ui.badge tono="verde">Activo</x-ui.badge>
                            @else
                                <x-ui.badge tono="gris">Retirado</x-ui.badge>
                            @endif
                        </div>
                        <h2 class="mt-1.5 truncate text-body-bold font-body-bold text-default-font">{{ $prod->nombre }}</h2>
                        <p class="text-caption font-caption text-subtext-color">{{ $prod->categoria?->nombre ?? 'Sin categoría' }}</p>
                    </div>

                    <div class="flex items-center justify-between border-t border-solid border-surface-high pt-3">
                        <span class="text-title-medium font-title-medium tabular-nums text-default-font">
                            {{ \App\Support\Dinero::formato((int) $prod->precio_centimos, $moneda) }}
                        </span>
                        <div class="flex items-center gap-1.5">
                            <button type="button" @click="$dispatch('abrir-modal', 'editar-prod-{{ $prod->id }}')"
                                    class="rounded-pill bg-surface-low px-3 py-1 text-caption font-caption text-default-font cursor-pointer hover:bg-surface-container">
                                Editar
                            </button>
                            <form method="POST" action="{{ route('productos.estado', $prod->id) }}">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="rounded-pill bg-surface-low px-3 py-1 text-caption font-caption text-subtext-color cursor-pointer hover:bg-surface-container">
                                    {{ $prod->retirado_en === null ? 'Retirar' : 'Activar' }}
                                </button>
                            </form>
                        </div>
                    </div>
                </article>

                @push('modales')
                    <x-ui.modal id="editar-prod-{{ $prod->id }}" titulo="Editar producto" subtitulo="{{ $prod->sku }}">
                        <form method="POST" action="{{ route('productos.update', $prod->id) }}" class="space-y-4">
                            @csrf
                            @method('PUT')
                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-ui.input name="sku" label="Código / SKU" :value="$prod->sku" required />
                                <x-ui.input name="precio" label="Precio ({{ $moneda }})" type="number" step="0.01" min="0"
                                            :value="number_format($prod->precio_centimos / 100, 2, '.', '')" required />
                            </div>
                            <x-ui.input name="nombre" label="Nombre del producto" :value="$prod->nombre" required />
                            <x-ui.select name="categoria_id" label="Categoría" :value="$prod->categoria_id" placeholder="Sin categoría">
                                @foreach ($categorias as $c)
                                    <option value="{{ $c->id }}" @selected((int) $prod->categoria_id === (int) $c->id)>{{ $c->nombre }}</option>
                                @endforeach
                            </x-ui.select>
                            <div class="flex justify-end gap-2 pt-2">
                                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-prod-{{ $prod->id }}')">Cancelar</x-ui.button>
                                <x-ui.button type="submit">Guardar</x-ui.button>
                            </div>
                        </form>
                    </x-ui.modal>
                @endpush
            @endforeach
        </div>

        @if ($productos->hasPages())
            <div class="w-full rounded-card bg-surface-lowest px-5 py-3">
                <x-ui.pagination :paginator="$productos" />
            </div>
        @endif
    @endif
@endsection

@push('modales')
    <x-ui.modal id="nuevo-producto" titulo="Nuevo producto" subtitulo="Agrégale precio y categoría para venderlo en caja">
        <form method="POST" action="{{ route('productos.store') }}" class="space-y-4">
            @csrf
            <div class="grid gap-3 sm:grid-cols-2">
                <x-ui.input name="sku" label="Código / SKU" placeholder="AG500" required />
                <x-ui.input name="precio" label="Precio ({{ $moneda }})" type="number" step="0.01" min="0" placeholder="3.50" required />
            </div>
            <x-ui.input name="nombre" label="Nombre del producto" placeholder="Agua mineral 500 ml" required />
            <x-ui.select name="categoria_id" label="Categoría" placeholder="Sin categoría">
                @foreach ($categorias as $c)
                    <option value="{{ $c->id }}">{{ $c->nombre }}</option>
                @endforeach
            </x-ui.select>
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-producto')">Cancelar</x-ui.button>
                <x-ui.button type="submit">Crear producto</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
@endpush
