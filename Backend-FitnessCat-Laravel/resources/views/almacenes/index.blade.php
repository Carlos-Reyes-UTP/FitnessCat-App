@extends('layouts.app')
@section('titulo', 'Almacenes')

@section('encabezado')
    <header class="flex w-full flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Configuración · Sedes e infraestructura</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Almacenes</h1>
        </div>
        @permiso('inventario.ingresar')
            @if ($puedeMultiplesAlmacenes)
                <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-almacen')">Nuevo almacén</x-ui.button>
            @endif
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-configuracion')

    @php
        $origenModal = old('_origen_modal');
        $almacenIdOld = (int) old('_almacen_id');
        $modalReabrir = ($errors->any() && $origenModal) ? $origenModal : null;

        $busqueda = $filtros['q'] ?? '';
        $sedeFiltro = (string) ($filtros['sede_id'] ?? '');
        $hayFiltros = $busqueda !== '' || $sedeFiltro !== '';
        $mostrarBuscador = $sedes->count() > 1 || $almacenes->count() > 4 || $hayFiltros;

        $almacenesCatalogo = $almacenes->mapWithKeys(static fn ($al): array => [
            $al->id => [
                'id' => (int) $al->id,
                'nombre' => $al->nombre,
                'sede' => $al->sede?->nombre ?? '',
                'url_update' => route('almacenes.update', $al->id),
            ],
        ])->all();
        $sedeInicialNuevo = $origenModal === 'nuevo-almacen'
            ? (string) old('sede_id', '')
            : ($sedeFiltro !== '' ? $sedeFiltro : (string) $sedes->first()?->id);
    @endphp

    @permiso('inventario.ingresar')
        @if (! $puedeMultiplesAlmacenes)
            <div class="flex w-full flex-wrap items-center justify-between gap-4 rounded-card bg-alert-bg px-5 py-4 text-alert-text" role="status">
                <div>
                    <p class="text-body-bold font-body-bold">Almacén único activo</p>
                    <p class="text-caption font-caption">Agregar más almacenes requiere licencia Plus o Profesional.</p>
                </div>
                <x-ui.button :href="route('planes.saas')" variant="outlined">Ver licencias</x-ui.button>
            </div>
        @endif
    @endpermiso

    <div class="w-full space-y-4"
         x-data="{
             abrirEditar(id) {
                 this.$dispatch('cargar-editar-almacen', { id });
                 this.$dispatch('abrir-modal', 'editar-almacen');
             }
         }"
         @if ($modalReabrir === 'nuevo-almacen')
             x-init="$nextTick(() => $dispatch('abrir-modal', 'nuevo-almacen'))"
         @elseif ($modalReabrir === 'editar-almacen' && $almacenIdOld > 0)
             x-init="$nextTick(() => { $dispatch('cargar-editar-almacen', { id: {{ $almacenIdOld }}, usarOld: true }); $dispatch('abrir-modal', 'editar-almacen'); })"
         @endif>

        @if ($mostrarBuscador)
            <search class="block w-full">
                <form method="GET" action="{{ route('almacenes.index') }}" class="flex w-full flex-wrap items-center gap-2 rounded-card bg-surface-lowest px-4 py-3.5">
                    <input type="search"
                           name="q"
                           value="{{ $busqueda }}"
                           aria-label="Buscar almacén por nombre"
                           placeholder="Buscar por nombre..."
                           class="min-w-52 flex-1 rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-2 text-caption font-caption text-default-font transition focus:border-brand-primary">

                    @if ($sedes->count() > 1)
                        <select name="sede_id"
                                aria-label="Filtrar por sede"
                                class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-2 text-caption font-caption text-default-font">
                            <option value="">Todas las sedes</option>
                            @foreach ($sedes as $s)
                                <option value="{{ $s->id }}" @selected((int) $sedeFiltro === (int) $s->id)>{{ $s->nombre }}</option>
                            @endforeach
                        </select>
                    @endif

                    <x-ui.button type="submit" variant="secondary" class="px-4 py-2 text-caption font-caption" data-loading-text="Filtrando...">Filtrar</x-ui.button>

                    @if ($hayFiltros)
                        <a href="{{ route('almacenes.index') }}" class="rounded-pill px-3 py-2 text-caption font-caption text-subtext-color transition hover:bg-surface-low hover:text-default-font">Limpiar filtros</a>
                    @endif

                    <span class="ml-auto text-caption text-subtext-color tabular-nums">{{ $almacenes->count() }} {{ $almacenes->count() === 1 ? 'almacén' : 'almacenes' }}</span>
                </form>
            </search>
        @endif

        <div class="w-full overflow-hidden rounded-card bg-surface-lowest">
            <div tabindex="0" role="region" aria-labelledby="tabla-almacenes-titulo" class="fc-table-responsive">
                <table class="w-full text-left text-caption">
                    <caption id="tabla-almacenes-titulo" class="sr-only">Listado de almacenes</caption>
                    <thead class="border-b border-solid border-surface-high bg-surface-lowest text-label-medium font-label-medium uppercase text-subtext-color">
                        <tr>
                            <th scope="col" class="px-4 py-3">Almacén</th>
                            <th scope="col" class="px-4 py-3">Sede</th>
                            <th scope="col" class="px-4 py-3">Tipo</th>
                            <th scope="col" class="px-4 py-3">Puntos de venta</th>
                            <th scope="col" class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-high/60">
                        @forelse ($almacenes as $al)
                            @php $pvCount = (int) $al->puntos_venta_count; @endphp
                            <tr class="transition hover:bg-surface-low/60">
                                <th scope="row" data-primary class="px-4 py-3 font-normal text-left">
                                    <span class="text-body-bold font-body-bold text-default-font">{{ $al->nombre }}</span>
                                </th>
                                <td data-label="Sede" class="px-4 py-3 text-default-font">
                                    {{ $al->sede?->nombre ?? 'Sin sede' }}
                                </td>
                                <td data-label="Tipo" class="px-4 py-3">
                                    @if ($al->es_principal)
                                        <x-ui.badge tono="azul">Principal</x-ui.badge>
                                    @else
                                        <x-ui.badge tono="gris">Secundario</x-ui.badge>
                                    @endif
                                </td>
                                <td data-label="Puntos de venta" class="px-4 py-3 tabular-nums {{ $pvCount > 0 ? 'text-default-font' : 'text-subtext-color' }}">
                                    {{ $pvCount === 0 ? 'Sin vincular' : ($pvCount === 1 ? '1 punto' : "{$pvCount} puntos") }}
                                </td>
                                <td data-label="Acciones" class="px-4 py-3 text-right">
                                    @permiso('inventario.ingresar')
                                        <button type="button"
                                                @click="abrirEditar({{ $al->id }})"
                                                class="cursor-pointer rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98]">
                                            Editar
                                        </button>
                                    @endpermiso
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-6">
                                    <x-ui.empty-state icono="box"
                                                      titulo="{{ $hayFiltros ? 'Sin almacenes coincidentes' : 'Sin almacenes' }}"
                                                      descripcion="{{ $hayFiltros ? 'Prueba con otro filtro de sede o búsqueda.' : 'No se encontraron almacenes en tus sedes.' }}" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('modales')
    @permiso('inventario.ingresar')
        @if ($puedeMultiplesAlmacenes)
            <x-ui.modal id="nuevo-almacen" titulo="Nuevo almacén" subtitulo="Agrega un almacén adicional a una sede">
                <form method="POST" action="{{ route('almacenes.store') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="_origen_modal" value="nuevo-almacen">
                    <x-ui.select id="nuevo-almacen-sede" name="sede_id" label="Sede" :value="$sedeInicialNuevo" required>
                        @foreach ($sedes as $s)
                            <option value="{{ $s->id }}" @selected((string) $sedeInicialNuevo === (string) $s->id)>{{ $s->nombre }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.input id="nuevo-almacen-nombre"
                                name="nombre"
                                label="Nombre del almacén"
                                placeholder="Ej. Almacén Cafetería"
                                :value="$origenModal === 'nuevo-almacen' ? old('nombre', '') : ''"
                                required />
                    <div class="flex justify-end gap-2 pt-2">
                        <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-almacen')">Cancelar</x-ui.button>
                        <x-ui.button type="submit" data-loading-text="Creando...">Crear almacén</x-ui.button>
                    </div>
                </form>
            </x-ui.modal>
        @endif

        <x-ui.modal id="editar-almacen" titulo="Editar almacén" subtitulo="Actualiza el nombre del almacén">
            <form method="POST"
                  :action="almacen ? almacen.url_update : '#'"
                  class="space-y-4"
                  x-data="{
                      catalogo: @js($almacenesCatalogo),
                      almacen: null,
                      nombre: '',
                      cargar({ id, usarOld = false }) {
                          const encontrado = this.catalogo[id];
                          if (!encontrado) return;
                          this.almacen = encontrado;
                          this.nombre = usarOld ? @js($origenModal === 'editar-almacen' ? (string) old('nombre', '') : '') : encontrado.nombre;
                      }
                  }"
                  x-on:cargar-editar-almacen.window="cargar($event.detail)">
                @csrf
                @method('PUT')
                <input type="hidden" name="_origen_modal" value="editar-almacen">
                <input type="hidden" name="_almacen_id" :value="almacen?.id ?? ''">
                <p class="rounded-2xl bg-surface-low px-4 py-2 text-caption text-subtext-color" x-show="almacen">
                    Sede: <strong class="text-default-font" x-text="almacen?.sede"></strong>
                </p>
                <x-ui.input id="editar-almacen-nombre" name="nombre" label="Nombre del almacén" x-model="nombre" required />
                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-almacen')">Cancelar</x-ui.button>
                    <x-ui.button type="submit" ::disabled="!almacen" data-loading-text="Guardando...">Guardar</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endpermiso
@endpush
