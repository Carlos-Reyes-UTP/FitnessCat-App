@extends('layouts.app')
@section('titulo', 'Sedes')

@section('encabezado')
    <header class="flex w-full flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Configuración · Sedes e infraestructura</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Sedes</h1>
        </div>
        @permiso('roles.gestionar')
            @if ($sedes->isEmpty() || $puedeMultiplesSedes)
                <x-ui.button @click="$dispatch('abrir-modal', 'nueva-sede')">Nueva sede</x-ui.button>
            @endif
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-configuracion')

    @php
        $origenModal = old('_origen_modal');
        $sedeIdOld = (int) old('_sede_id');
        $modalReabrir = ($errors->any() && $origenModal) ? $origenModal : null;
        $busqueda = $filtros['q'] ?? '';
        $mostrarBuscador = $sedes->count() > 4 || $busqueda !== '';
        $sedesCatalogo = $sedes->mapWithKeys(static fn ($s): array => [
            $s->id => [
                'id' => $s->id,
                'nombre' => $s->nombre,
                'codigo' => $s->codigo,
                'zona_horaria' => $s->zona_horaria,
                'url_update' => route('sedes.update', $s->id),
            ],
        ])->all();
        $zonasHorarias = [
            'America/Lima',
            'America/Bogota',
            'America/Mexico_City',
            'America/Santiago',
            'America/Argentina/Buenos_Aires',
            'America/Guayaquil',
            'America/La_Paz',
            'America/Caracas',
            'America/Montevideo',
            'America/Asuncion',
            'America/Panama',
            'America/Costa_Rica',
            'Europe/Madrid',
            'UTC',
        ];
    @endphp

    @permiso('roles.gestionar')
        @if (! $puedeMultiplesSedes && $sedes->isNotEmpty())
            <div class="flex w-full flex-wrap items-center justify-between gap-4 rounded-card bg-alert-bg px-5 py-4 text-alert-text" role="status">
                <div>
                    <p class="text-body-bold font-body-bold">Plan de una sola sede</p>
                    <p class="text-caption font-caption">Agregar más sedes requiere licencia Profesional.</p>
                </div>
                <x-ui.button :href="route('planes.saas')" variant="outlined">Ver licencias</x-ui.button>
            </div>
        @endif
    @endpermiso

    <div class="w-full space-y-4"
         x-data="{
             abrirEditar(id) {
                 this.$dispatch('cargar-editar-sede', { id });
                 this.$dispatch('abrir-modal', 'editar-sede');
             }
         }"
         @if ($modalReabrir === 'nueva-sede')
             x-init="$nextTick(() => $dispatch('abrir-modal', 'nueva-sede'))"
         @elseif ($modalReabrir === 'editar-sede' && $sedeIdOld > 0)
             x-init="$nextTick(() => { $dispatch('cargar-editar-sede', { id: {{ $sedeIdOld }}, usarOld: true }); $dispatch('abrir-modal', 'editar-sede'); })"
         @endif>

        @if ($mostrarBuscador)
            <search class="block w-full">
                <form method="GET" action="{{ route('sedes.index') }}" class="flex w-full flex-wrap items-center gap-2 rounded-card bg-surface-lowest px-4 py-3.5">
                    <input type="search"
                           name="q"
                           value="{{ $busqueda }}"
                           aria-label="Buscar sede por nombre, código o zona horaria"
                           placeholder="Buscar por nombre, código o zona horaria..."
                           class="min-w-52 flex-1 rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-2 text-caption font-caption text-default-font transition focus:border-brand-primary">
                    <x-ui.button type="submit" variant="secondary" class="px-4 py-2 text-caption font-caption" data-loading-text="Filtrando...">Filtrar</x-ui.button>
                    @if ($busqueda !== '')
                        <a href="{{ route('sedes.index') }}" class="rounded-pill px-3 py-2 text-caption font-caption text-subtext-color transition hover:bg-surface-low hover:text-default-font">Limpiar filtros</a>
                    @endif
                    <span class="ml-auto text-caption text-subtext-color tabular-nums">{{ $sedes->count() }} {{ $sedes->count() === 1 ? 'sede' : 'sedes' }}</span>
                </form>
            </search>
        @endif

        <div class="w-full overflow-hidden rounded-card bg-surface-lowest">
            <div tabindex="0" role="region" aria-labelledby="tabla-sedes-titulo" class="fc-table-responsive">
                <table class="w-full text-left text-caption">
                    <caption id="tabla-sedes-titulo" class="sr-only">Listado de sedes</caption>
                    <thead class="border-b border-solid border-surface-high bg-surface-lowest text-label-medium font-label-medium uppercase text-subtext-color">
                        <tr>
                            <th scope="col" class="px-4 py-3">Sede</th>
                            <th scope="col" class="px-4 py-3">Zona horaria</th>
                            <th scope="col" class="px-4 py-3">Estructura</th>
                            <th scope="col" class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-high/60">
                        @forelse ($sedes as $sede)
                            @php
                                $editable = in_array($sede->id, $sedesEditables, true);
                                $areasCount = (int) $sede->areas_count;
                                $pvCount = (int) $sede->puntos_venta_count;
                                $almCount = (int) $sede->almacenes_count;
                            @endphp
                            <tr class="transition hover:bg-surface-low/60">
                                <th scope="row" data-primary class="px-4 py-3 font-normal text-left">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-body-bold font-body-bold text-default-font">{{ $sede->nombre }}</span>
                                        <x-ui.badge tono="azul">{{ $sede->codigo }}</x-ui.badge>
                                    </div>
                                </th>
                                <td data-label="Zona horaria" class="px-4 py-3 font-mono text-caption text-subtext-color">
                                    {{ $sede->zona_horaria }}
                                </td>
                                <td data-label="Estructura" class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-2 sm:justify-start">
                                        @if ($incluyeAreas)
                                            <a href="{{ route('areas.index', ['sede_id' => $sede->id]) }}"
                                               class="rounded-pill bg-surface-low px-2.5 py-1 text-caption text-default-font tabular-nums transition hover:bg-surface-container">
                                                {{ $areasCount }} {{ $areasCount === 1 ? 'área' : 'áreas' }}
                                            </a>
                                        @else
                                            <span class="rounded-pill bg-surface-low px-2.5 py-1 text-caption text-subtext-color tabular-nums">
                                                {{ $areasCount }} {{ $areasCount === 1 ? 'área' : 'áreas' }}
                                            </span>
                                        @endif
                                        <a href="{{ route('puntos-venta.index', ['sede_id' => $sede->id]) }}"
                                           class="rounded-pill bg-surface-low px-2.5 py-1 text-caption text-default-font tabular-nums transition hover:bg-surface-container">
                                            {{ $pvCount }} {{ $pvCount === 1 ? 'punto de venta' : 'puntos de venta' }}
                                        </a>
                                        <a href="{{ route('almacenes.index', ['sede_id' => $sede->id]) }}"
                                           class="rounded-pill bg-surface-low px-2.5 py-1 text-caption text-default-font tabular-nums transition hover:bg-surface-container">
                                            {{ $almCount }} {{ $almCount === 1 ? 'almacén' : 'almacenes' }}
                                        </a>
                                    </div>
                                </td>
                                <td data-label="Acciones" class="px-4 py-3 text-right">
                                    @if ($editable)
                                        <button type="button"
                                                @click="abrirEditar({{ $sede->id }})"
                                                class="cursor-pointer rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98]">
                                            Editar
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="p-6">
                                    <x-ui.empty-state icono="building"
                                                      titulo="{{ $busqueda !== '' ? 'Sin sedes coincidentes' : 'Sin sedes registradas' }}"
                                                      descripcion="{{ $busqueda !== '' ? 'Prueba con otro nombre, código o zona horaria.' : 'Crea tu primera sede operativa.' }}" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <datalist id="zonas-horarias-comunes">
        @foreach ($zonasHorarias as $zona)
            <option value="{{ $zona }}"></option>
        @endforeach
    </datalist>
@endsection

@push('modales')
    <x-ui.modal id="nueva-sede" titulo="Nueva sede" subtitulo="Se creará automáticamente el almacén, área y punto de venta inicial">
        <form method="POST" action="{{ route('sedes.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="_origen_modal" value="nueva-sede">
            <x-ui.input id="nueva-sede-nombre"
                        name="nombre"
                        label="Nombre de la sede"
                        placeholder="Ej. Sede Sur"
                        :value="$origenModal === 'nueva-sede' ? old('nombre', '') : ''"
                        required />
            <div class="grid gap-3 sm:grid-cols-2">
                <x-ui.input id="nueva-sede-codigo"
                            name="codigo"
                            label="Código único"
                            placeholder="SUR"
                            maxlength="20"
                            :value="$origenModal === 'nueva-sede' ? old('codigo', '') : ''"
                            required />
                <x-ui.input id="nueva-sede-zona"
                            name="zona_horaria"
                            label="Zona horaria"
                            list="zonas-horarias-comunes"
                            :value="$origenModal === 'nueva-sede' ? old('zona_horaria', 'America/Lima') : 'America/Lima'"
                            required />
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nueva-sede')">Cancelar</x-ui.button>
                <x-ui.button type="submit" data-loading-text="Creando...">Crear sede</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal id="editar-sede" titulo="Editar sede" subtitulo="Actualiza los datos operativos de la sede">
        <form method="POST"
              :action="sede ? sede.url_update : '#'"
              class="space-y-4"
              x-data="{
                  catalogo: @js($sedesCatalogo),
                  sede: null,
                  nombre: '',
                  codigo: '',
                  zona_horaria: '',
                  cargar({ id, usarOld = false }) {
                      const encontrada = this.catalogo[id];
                      if (!encontrada) return;
                      this.sede = encontrada;
                      this.nombre = usarOld ? @js($origenModal === 'editar-sede' ? (string) old('nombre', '') : '') : encontrada.nombre;
                      this.codigo = usarOld ? @js($origenModal === 'editar-sede' ? (string) old('codigo', '') : '') : encontrada.codigo;
                      this.zona_horaria = usarOld ? @js($origenModal === 'editar-sede' ? (string) old('zona_horaria', 'America/Lima') : 'America/Lima') : encontrada.zona_horaria;
                  }
              }"
              x-on:cargar-editar-sede.window="cargar($event.detail)">
            @csrf
            @method('PUT')
            <input type="hidden" name="_origen_modal" value="editar-sede">
            <input type="hidden" name="_sede_id" :value="sede?.id ?? ''">
            <x-ui.input id="editar-sede-nombre" name="nombre" label="Nombre" x-model="nombre" required />
            <div class="grid gap-3 sm:grid-cols-2">
                <x-ui.input id="editar-sede-codigo" name="codigo" label="Código" x-model="codigo" maxlength="20" required />
                <x-ui.input id="editar-sede-zona" name="zona_horaria" label="Zona horaria" list="zonas-horarias-comunes" x-model="zona_horaria" required />
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-sede')">Cancelar</x-ui.button>
                <x-ui.button type="submit" ::disabled="!sede" data-loading-text="Guardando...">Guardar</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
@endpush
