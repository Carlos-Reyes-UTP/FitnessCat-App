@extends('layouts.app')
@section('titulo', 'Áreas')

@section('encabezado')
    <header class="flex w-full flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Configuración · Sedes e infraestructura</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Áreas por sede</h1>
        </div>
        <x-ui.button @click="$dispatch('abrir-modal', 'nueva-area')">Nueva área</x-ui.button>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-configuracion')

    @php
        $origenModal = old('_origen_modal');
        $areaIdOld = (int) old('_area_id');
        $modalReabrir = ($errors->any() && $origenModal) ? $origenModal : null;
        $busqueda = $filtros['q'] ?? '';
        $sedeSeleccionadaFiltro = (string) ($filtros['sede_id'] ?? $sedeFiltro ?? '');
        $hayFiltros = $busqueda !== '' || $sedeSeleccionadaFiltro !== '';

        $areasCatalogo = $areas->mapWithKeys(static fn ($a): array => [
            $a->id => [
                'id' => $a->id,
                'nombre' => $a->nombre,
                'ubicacion' => (string) ($a->ubicacion ?? ''),
                'sede' => $a->sede?->nombre ?? '',
                'url_update' => route('areas.update', $a->id),
            ],
        ])->all();
        $sedeInicialNueva = $origenModal === 'nueva-area'
            ? (string) old('sede_id', '')
            : ($sedeSeleccionadaFiltro !== '' ? $sedeSeleccionadaFiltro : (string) $sedes->first()?->id);
    @endphp

    <div class="w-full space-y-4"
         x-data="{
             abrirEditar(id) {
                 this.$dispatch('cargar-editar-area', { id });
                 this.$dispatch('abrir-modal', 'editar-area');
             }
         }"
         @if ($modalReabrir === 'nueva-area')
             x-init="$nextTick(() => $dispatch('abrir-modal', 'nueva-area'))"
         @elseif ($modalReabrir === 'editar-area' && $areaIdOld > 0)
             x-init="$nextTick(() => { $dispatch('cargar-editar-area', { id: {{ $areaIdOld }}, usarOld: true }); $dispatch('abrir-modal', 'editar-area'); })"
         @endif>

        <search class="block w-full">
            <form method="GET" action="{{ route('areas.index') }}" class="flex w-full flex-wrap items-center gap-2 rounded-card bg-surface-lowest px-4 py-3.5">
                <input type="search"
                       name="q"
                       value="{{ $busqueda }}"
                       aria-label="Buscar área por nombre o ubicación"
                       placeholder="Buscar por nombre o ubicación..."
                       class="min-w-52 flex-1 rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-2 text-caption font-caption text-default-font transition focus:border-brand-primary">

                @if ($sedes->count() > 1)
                    <select name="sede_id"
                            aria-label="Filtrar por sede"
                            class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-2 text-caption font-caption text-default-font">
                        <option value="">Todas las sedes</option>
                        @foreach ($sedes as $s)
                            <option value="{{ $s->id }}" @selected((int) $sedeSeleccionadaFiltro === (int) $s->id)>{{ $s->nombre }}</option>
                        @endforeach
                    </select>
                @endif

                <x-ui.button type="submit" variant="secondary" class="px-4 py-2 text-caption font-caption" data-loading-text="Filtrando...">Filtrar</x-ui.button>

                @if ($hayFiltros)
                    <a href="{{ route('areas.index') }}" class="rounded-pill px-3 py-2 text-caption font-caption text-subtext-color transition hover:bg-surface-low hover:text-default-font">Limpiar filtros</a>
                @endif

                <span class="ml-auto text-caption text-subtext-color tabular-nums">{{ $areas->count() }} {{ $areas->count() === 1 ? 'área' : 'áreas' }}</span>
            </form>
        </search>

        <div class="w-full overflow-hidden rounded-card bg-surface-lowest">
            <div tabindex="0" role="region" aria-labelledby="tabla-areas-titulo" class="fc-table-responsive">
                <table class="w-full text-left text-caption">
                    <caption id="tabla-areas-titulo" class="sr-only">Listado de áreas por sede</caption>
                    <thead class="border-b border-solid border-surface-high bg-surface-lowest text-label-medium font-label-medium uppercase text-subtext-color">
                        <tr>
                            <th scope="col" class="px-4 py-3">Área</th>
                            <th scope="col" class="px-4 py-3">Sede</th>
                            <th scope="col" class="px-4 py-3">Ubicación</th>
                            <th scope="col" class="px-4 py-3">Puntos de venta</th>
                            <th scope="col" class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-high/60">
                        @forelse ($areas as $area)
                            @php $pvCount = (int) $area->puntos_venta_count; @endphp
                            <tr class="transition hover:bg-surface-low/60">
                                <th scope="row" data-primary class="px-4 py-3 font-normal text-left">
                                    <span class="text-body-bold font-body-bold text-default-font">{{ $area->nombre }}</span>
                                </th>
                                <td data-label="Sede" class="px-4 py-3 text-default-font">
                                    {{ $area->sede?->nombre ?? 'Sin sede' }}
                                </td>
                                <td data-label="Ubicación" class="px-4 py-3 {{ $area->ubicacion ? 'text-default-font' : 'text-subtext-color' }}">
                                    {{ $area->ubicacion ?: 'Sin especificar' }}
                                </td>
                                <td data-label="Puntos de venta" class="px-4 py-3 tabular-nums {{ $pvCount > 0 ? 'text-default-font' : 'text-subtext-color' }}">
                                    {{ $pvCount === 0 ? 'Sin vincular' : ($pvCount === 1 ? '1 punto' : "{$pvCount} puntos") }}
                                </td>
                                <td data-label="Acciones" class="px-4 py-3 text-right">
                                    <button type="button"
                                            @click="abrirEditar({{ $area->id }})"
                                            class="cursor-pointer rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98]">
                                        Editar
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-6">
                                    <x-ui.empty-state icono="location"
                                                      titulo="{{ $hayFiltros ? 'Sin áreas coincidentes' : 'Sin áreas registradas' }}"
                                                      descripcion="{{ $hayFiltros ? 'Prueba con otro filtro de sede o búsqueda.' : 'Agrega áreas como Piscina, Cafetería o Sala de máquinas.' }}" />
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
    <x-ui.modal id="nueva-area" titulo="Nueva área" subtitulo="Organiza espacios operativos dentro de una sede">
        <form method="POST" action="{{ route('areas.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="_origen_modal" value="nueva-area">
            <x-ui.select id="nueva-area-sede" name="sede_id" label="Sede" :value="$sedeInicialNueva" required>
                @foreach ($sedes as $s)
                    <option value="{{ $s->id }}" @selected((string) $sedeInicialNueva === (string) $s->id)>{{ $s->nombre }} ({{ $s->codigo }})</option>
                @endforeach
            </x-ui.select>
            <x-ui.input id="nueva-area-nombre"
                        name="nombre"
                        label="Nombre del área"
                        placeholder="Ej. Cafetería"
                        :value="$origenModal === 'nueva-area' ? old('nombre', '') : ''"
                        required />
            <x-ui.input id="nueva-area-ubicacion"
                        name="ubicacion"
                        label="Ubicación (opcional)"
                        placeholder="Ej. Piso 1"
                        :value="$origenModal === 'nueva-area' ? old('ubicacion', '') : ''" />
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nueva-area')">Cancelar</x-ui.button>
                <x-ui.button type="submit" data-loading-text="Creando...">Crear área</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal id="editar-area" titulo="Editar área" subtitulo="Actualiza los datos del espacio operativo">
        <form method="POST"
              :action="area ? area.url_update : '#'"
              class="space-y-4"
              x-data="{
                  catalogo: @js($areasCatalogo),
                  area: null,
                  nombre: '',
                  ubicacion: '',
                  cargar({ id, usarOld = false }) {
                      const encontrada = this.catalogo[id];
                      if (!encontrada) return;
                      this.area = encontrada;
                      this.nombre = usarOld ? @js($origenModal === 'editar-area' ? (string) old('nombre', '') : '') : encontrada.nombre;
                      this.ubicacion = usarOld ? @js($origenModal === 'editar-area' ? (string) old('ubicacion', '') : '') : encontrada.ubicacion;
                  }
              }"
              x-on:cargar-editar-area.window="cargar($event.detail)">
            @csrf
            @method('PUT')
            <input type="hidden" name="_origen_modal" value="editar-area">
            <input type="hidden" name="_area_id" :value="area?.id ?? ''">
            <p class="rounded-2xl bg-surface-low px-4 py-2 text-caption text-subtext-color" x-show="area">
                Sede: <strong class="text-default-font" x-text="area?.sede"></strong>
            </p>
            <x-ui.input id="editar-area-nombre" name="nombre" label="Nombre del área" x-model="nombre" required />
            <x-ui.input id="editar-area-ubicacion" name="ubicacion" label="Ubicación (opcional)" placeholder="Ej. Piso 2" x-model="ubicacion" />
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-area')">Cancelar</x-ui.button>
                <x-ui.button type="submit" ::disabled="!area" data-loading-text="Guardando...">Guardar</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
@endpush
