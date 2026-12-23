@extends('layouts.app')
@section('titulo', 'Puntos de venta')

@section('encabezado')
    <header class="flex w-full flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Configuración · Sedes e infraestructura</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Puntos de venta</h1>
        </div>
        @if ($puedeGestionarPv)
            <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-pv')">Nuevo punto de venta</x-ui.button>
        @endif
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-configuracion')

    @php
        $origenModal = old('_origen_modal');
        $pvIdOld = (int) old('_pv_id');
        $modalReabrir = (($errors->any() || session('error')) && $origenModal) ? $origenModal : null;

        $busqueda = $filtros['q'] ?? '';
        $sedeFiltro = (string) ($filtros['sede_id'] ?? '');
        $estadoFiltro = $filtros['estado'] ?? 'todos';
        $hayFiltros = $busqueda !== '' || $sedeFiltro !== '';
        $baseFiltros = array_filter([
            'q' => $busqueda,
            'sede_id' => $sedeFiltro,
        ], static fn ($valor): bool => $valor !== '' && $valor !== null);

        $sedesCatalogo = $sedes->whereIn('id', $sedesGestionables)->values()->map(static fn ($s): array => [
            'id' => (int) $s->id,
            'nombre' => $s->nombre,
            'codigo' => $s->codigo,
            'pv_count' => (int) ($pvPorSede[$s->id] ?? 0),
            'areas' => $s->areas->map(static fn ($a): array => ['id' => (int) $a->id, 'nombre' => $a->nombre])->values()->all(),
            'almacenes' => $s->almacenes->map(static fn ($al): array => ['id' => (int) $al->id, 'nombre' => $al->nombre])->values()->all(),
        ])->all();

        $pvCatalogo = $puntosVenta->mapWithKeys(static fn ($pv): array => [
            $pv->id => [
                'id' => (int) $pv->id,
                'sede_id' => (int) $pv->sede_id,
                'sede_nombre' => $pv->sede?->nombre ?? '',
                'nombre' => $pv->nombre,
                'area_id' => (string) ($pv->area_id ?? ''),
                'almacen_id' => (string) ($pv->almacen_id ?? ''),
                'vende_membresias' => (bool) $pv->vende_membresias,
                'vende_productos' => (bool) $pv->vende_productos,
                'url_update' => route('puntos-venta.update', $pv->id),
            ],
        ])->all();
    @endphp

    <div class="w-full space-y-4"
         x-data="{
             abrirEditar(id) {
                 this.$dispatch('cargar-editar-pv', { id });
                 this.$dispatch('abrir-modal', 'editar-pv');
             }
         }"
         @if ($modalReabrir === 'nuevo-pv')
             x-init="$nextTick(() => $dispatch('abrir-modal', 'nuevo-pv'))"
         @elseif ($modalReabrir === 'editar-pv' && $pvIdOld > 0)
             x-init="$nextTick(() => { $dispatch('cargar-editar-pv', { id: {{ $pvIdOld }}, usarOld: true }); $dispatch('abrir-modal', 'editar-pv'); })"
         @endif>

        <search class="block w-full">
            <div class="w-full space-y-3 rounded-card bg-surface-lowest px-4 py-3.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <nav aria-label="Filtrar por estado" class="flex flex-wrap items-center gap-1.5">
                        @foreach ([
                            ['id' => 'todos', 'etiqueta' => 'Todos', 'conteo' => $conteosEstado['todos']],
                            ['id' => 'activos', 'etiqueta' => 'Activos', 'conteo' => $conteosEstado['activos']],
                            ['id' => 'inactivos', 'etiqueta' => 'Inactivos', 'conteo' => $conteosEstado['inactivos']],
                        ] as $opcion)
                            @php
                                $activoOpt = $estadoFiltro === $opcion['id'];
                                $urlOpt = route('puntos-venta.index', array_merge($baseFiltros, ['estado' => $opcion['id']]));
                            @endphp
                            <a href="{{ $urlOpt }}"
                               @if ($activoOpt) aria-current="page" @endif
                               @class([
                                   'inline-flex items-center gap-1.5 rounded-pill px-3 py-1 text-caption font-caption transition active:scale-[0.98]',
                                   'bg-brand-primary text-on-brand-primary' => $activoOpt,
                                   'bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font' => ! $activoOpt,
                               ])>
                                <span>{{ $opcion['etiqueta'] }}</span>
                                <span class="tabular-nums opacity-80">{{ $opcion['conteo'] }}</span>
                            </a>
                        @endforeach
                    </nav>
                    <span class="text-caption text-subtext-color tabular-nums">
                        {{ $puntosVenta->count() }} {{ $puntosVenta->count() === 1 ? 'punto de venta' : 'puntos de venta' }}
                    </span>
                </div>

                <form method="GET" action="{{ route('puntos-venta.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="hidden" name="estado" value="{{ $estadoFiltro }}">
                    <input type="search"
                           name="q"
                           value="{{ $busqueda }}"
                           aria-label="Buscar punto de venta por nombre"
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
                        <a href="{{ route('puntos-venta.index', ['estado' => $estadoFiltro]) }}"
                           class="rounded-pill px-3 py-2 text-caption font-caption text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                            Limpiar filtros
                        </a>
                    @endif
                </form>
            </div>
        </search>

        <div class="w-full overflow-hidden rounded-card bg-surface-lowest">
            <div tabindex="0" role="region" aria-labelledby="tabla-pv-titulo" class="fc-table-responsive">
                <table class="w-full text-left text-caption">
                    <caption id="tabla-pv-titulo" class="sr-only">Listado de puntos de venta</caption>
                    <thead class="border-b border-solid border-surface-high bg-surface-lowest text-label-medium font-label-medium uppercase text-subtext-color">
                        <tr>
                            <th scope="col" class="px-4 py-3">Punto de venta</th>
                            <th scope="col" class="px-4 py-3">Sede y área</th>
                            <th scope="col" class="px-4 py-3">Almacén</th>
                            <th scope="col" class="px-4 py-3">Habilitado para</th>
                            <th scope="col" class="px-4 py-3">Estado</th>
                            <th scope="col" class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-high/60">
                        @forelse ($puntosVenta as $pv)
                            @php $gestionaSede = in_array($pv->sede_id, $sedesGestionables, true); @endphp
                            <tr class="transition hover:bg-surface-low/60">
                                <th scope="row" data-primary class="px-4 py-3 font-normal text-left">
                                    <span class="text-body-bold font-body-bold text-default-font">{{ $pv->nombre }}</span>
                                </th>
                                <td data-label="Sede y área" class="px-4 py-3 text-subtext-color">
                                    <span class="text-default-font">{{ $pv->sede?->nombre ?? 'Sin sede' }}</span> · {{ $pv->area?->nombre ?? 'Sin área' }}
                                </td>
                                <td data-label="Almacén" class="px-4 py-3 text-subtext-color">
                                    @if (! $pv->vende_productos)
                                        No aplica
                                    @else
                                        {{ $pv->almacen?->nombre ?? 'Sin almacén' }}
                                    @endif
                                </td>
                                <td data-label="Habilitado para" class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-1.5 sm:justify-start">
                                        @if ($pv->vende_membresias)
                                            <x-ui.badge tono="azul">Membresías</x-ui.badge>
                                        @endif
                                        @if ($pv->vende_productos)
                                            <x-ui.badge tono="gris">Productos</x-ui.badge>
                                        @endif
                                    </div>
                                </td>
                                <td data-label="Estado" class="px-4 py-3">
                                    @if ($pv->activo)
                                        <x-ui.badge tono="verde">Activo</x-ui.badge>
                                    @else
                                        <x-ui.badge tono="rojo">Inactivo</x-ui.badge>
                                    @endif
                                </td>
                                <td data-label="Acciones" class="px-4 py-3">
                                    @if ($gestionaSede)
                                        <div class="flex flex-wrap items-center justify-end gap-2">
                                            <button type="button"
                                                    @click="abrirEditar({{ $pv->id }})"
                                                    class="cursor-pointer rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98]">
                                                Editar
                                            </button>
                                            <form method="POST"
                                                  action="{{ route('puntos-venta.estado', $pv->id) }}"
                                                  @if ($pv->activo)
                                                      data-confirmar="No se podrán abrir nuevos turnos de caja en {{ $pv->nombre }} hasta que lo reactives."
                                                      data-confirmar-titulo="¿Desactivar punto de venta?"
                                                      data-confirmar-boton="Sí, desactivar"
                                                  @endif>
                                                @csrf
                                                @method('PATCH')
                                                <x-ui.button type="submit"
                                                             :variant="$pv->activo ? 'ghost' : 'tonal'"
                                                             class="px-3.5 py-1.5 text-caption font-caption"
                                                             data-loading-text="{{ $pv->activo ? 'Desactivando...' : 'Activando...' }}">
                                                    {{ $pv->activo ? 'Desactivar' : 'Activar' }}
                                                </x-ui.button>
                                            </form>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-6">
                                    <x-ui.empty-state icono="cart"
                                                      titulo="{{ $hayFiltros || $estadoFiltro !== 'todos' ? 'Sin puntos de venta coincidentes' : 'Sin puntos de venta' }}"
                                                      descripcion="{{ $hayFiltros || $estadoFiltro !== 'todos' ? 'Prueba cambiando la búsqueda, sede o estado.' : 'Crea un punto de venta para operar caja y ventas.' }}" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@if ($puedeGestionarPv)
    @push('modales')
        {{-- Modal: Nuevo punto de venta con áreas y almacenes filtrados por sede --}}
        <x-ui.modal id="nuevo-pv" titulo="Nuevo punto de venta" subtitulo="Vincula sede, área y almacén de despacho">
            <form method="POST"
                  action="{{ route('puntos-venta.store') }}"
                  class="space-y-4"
                  x-data="{
                      sedes: @js($sedesCatalogo),
                      puedeMultiplesPv: @js((bool) $puedeMultiplesPv),
                      sedeId: @js($origenModal === 'nuevo-pv' ? (string) old('sede_id', '') : (string) ($sedeFiltro ?: ($sedesCatalogo[0]['id'] ?? ''))),
                      areaId: @js($origenModal === 'nuevo-pv' ? (string) old('area_id', '') : ''),
                      almacenId: @js($origenModal === 'nuevo-pv' ? (string) old('almacen_id', '') : ''),
                      vendeMembresias: @js($origenModal === 'nuevo-pv' ? (bool) old('vende_membresias') : true),
                      vendeProductos: @js($origenModal === 'nuevo-pv' ? (bool) old('vende_productos') : true),
                      get sedeActual() {
                          return this.sedes.find(s => String(s.id) === String(this.sedeId)) || null;
                      },
                      get areasDisponibles() {
                          return this.sedeActual ? this.sedeActual.areas : [];
                      },
                      get almacenesDisponibles() {
                          return this.sedeActual ? this.sedeActual.almacenes : [];
                      },
                      sincronizarDependencias() {
                          if (!this.areasDisponibles.some(a => String(a.id) === String(this.areaId))) {
                              this.areaId = this.areasDisponibles.length ? String(this.areasDisponibles[0].id) : '';
                          }
                          if (!this.almacenesDisponibles.some(al => String(al.id) === String(this.almacenId))) {
                              this.almacenId = this.almacenesDisponibles.length ? String(this.almacenesDisponibles[0].id) : '';
                          }
                      },
                      init() {
                          if (!this.sedeActual && this.sedes.length) {
                              this.sedeId = String(this.sedes[0].id);
                          }
                          this.sincronizarDependencias();
                      }
                  }">
                @csrf
                <input type="hidden" name="_origen_modal" value="nuevo-pv">
                <x-ui.input id="nuevo-pv-nombre"
                            name="nombre"
                            label="Nombre"
                            placeholder="Ej. Cafetería Piso 1"
                            :value="$origenModal === 'nuevo-pv' ? old('nombre', '') : ''"
                            required />

                <div class="w-full">
                    <label for="nuevo-pv-sede" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Sede</label>
                    <select id="nuevo-pv-sede"
                            name="sede_id"
                            x-model="sedeId"
                            @change="sincronizarDependencias()"
                            required
                            class="fc-select w-full rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-2.5 text-body text-default-font">
                        <template x-for="s in sedes" :key="s.id">
                            <option :value="String(s.id)" :selected="String(s.id) === String(sedeId)" x-text="s.nombre + ' (' + s.codigo + ')'"></option>
                        </template>
                    </select>
                </div>

                <p x-show="!puedeMultiplesPv && sedeActual && sedeActual.pv_count >= 1"
                   class="rounded-2xl bg-alert-bg px-3.5 py-2.5 text-caption text-alert-text"
                   role="status">
                    Esta sede ya tiene un punto de venta. Agregar otro requiere licencia Plus o Profesional.
                </p>

                <div class="w-full">
                    <label for="nuevo-pv-area" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Área</label>
                    <select id="nuevo-pv-area"
                            name="area_id"
                            x-model="areaId"
                            required
                            class="fc-select w-full rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-2.5 text-body text-default-font">
                        <template x-for="a in areasDisponibles" :key="a.id">
                            <option :value="String(a.id)" :selected="String(a.id) === String(areaId)" x-text="a.nombre"></option>
                        </template>
                    </select>
                    <p x-show="areasDisponibles.length === 0" class="mt-1 text-caption text-error-text">Esta sede no tiene áreas registradas.</p>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label for="nuevo-pv-membresias" class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3.5 transition hover:bg-surface-container">
                        <span class="text-body-bold font-body-bold text-default-font">Vende membresías</span>
                        <input id="nuevo-pv-membresias" type="checkbox" name="vende_membresias" value="1" x-model="vendeMembresias" class="size-5 accent-brand-primary">
                    </label>
                    <label for="nuevo-pv-productos" class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3.5 transition hover:bg-surface-container">
                        <span class="text-body-bold font-body-bold text-default-font">Vende productos</span>
                        <input id="nuevo-pv-productos" type="checkbox" name="vende_productos" value="1" x-model="vendeProductos" class="size-5 accent-brand-primary">
                    </label>
                </div>

                <p x-show="!vendeMembresias && !vendeProductos" class="text-caption text-error-text">
                    El punto de venta debe vender membresías, productos o ambos.
                </p>

                <div x-show="vendeProductos" class="w-full">
                    <label for="nuevo-pv-almacen" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Almacén de despacho</label>
                    <select id="nuevo-pv-almacen"
                            name="almacen_id"
                            x-model="almacenId"
                            :disabled="!vendeProductos"
                            :required="vendeProductos"
                            class="fc-select w-full rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-2.5 text-body text-default-font">
                        <template x-for="al in almacenesDisponibles" :key="al.id">
                            <option :value="String(al.id)" :selected="String(al.id) === String(almacenId)" x-text="al.nombre"></option>
                        </template>
                    </select>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-pv')">Cancelar</x-ui.button>
                    <x-ui.button type="submit"
                                 ::disabled="(!vendeMembresias && !vendeProductos) || areasDisponibles.length === 0 || (vendeProductos && almacenesDisponibles.length === 0)"
                                 data-loading-text="Creando...">
                        Crear punto de venta
                    </x-ui.button>
                </div>
            </form>
        </x-ui.modal>

        {{-- Modal único: Editar punto de venta --}}
        <x-ui.modal id="editar-pv" titulo="Editar punto de venta" subtitulo="Actualiza el área, almacén o tipo de venta">
            <form method="POST"
                  :action="pv ? pv.url_update : '#'"
                  class="space-y-4"
                  x-data="{
                      sedes: @js($sedesCatalogo),
                      catalogo: @js($pvCatalogo),
                      pv: null,
                      nombre: '',
                      areaId: '',
                      almacenId: '',
                      vendeMembresias: false,
                      vendeProductos: false,
                      get sedeActual() {
                          return this.pv ? (this.sedes.find(s => String(s.id) === String(this.pv.sede_id)) || null) : null;
                      },
                      get areasDisponibles() {
                          return this.sedeActual ? this.sedeActual.areas : [];
                      },
                      get almacenesDisponibles() {
                          return this.sedeActual ? this.sedeActual.almacenes : [];
                      },
                      cargar({ id, usarOld = false }) {
                          const encontrado = this.catalogo[id];
                          if (!encontrado) return;
                          this.pv = encontrado;
                          this.nombre = usarOld ? @js($origenModal === 'editar-pv' ? (string) old('nombre', '') : '') : encontrado.nombre;
                          this.areaId = usarOld ? @js($origenModal === 'editar-pv' ? (string) old('area_id', '') : '') : encontrado.area_id;
                          this.almacenId = usarOld ? @js($origenModal === 'editar-pv' ? (string) old('almacen_id', '') : '') : encontrado.almacen_id;
                          this.vendeMembresias = usarOld ? @js($origenModal === 'editar-pv' ? (bool) old('vende_membresias') : false) : encontrado.vende_membresias;
                          this.vendeProductos = usarOld ? @js($origenModal === 'editar-pv' ? (bool) old('vende_productos') : false) : encontrado.vende_productos;
                          if (!this.almacenId && this.almacenesDisponibles.length) {
                              this.almacenId = String(this.almacenesDisponibles[0].id);
                          }
                      }
                  }"
                  x-on:cargar-editar-pv.window="cargar($event.detail)">
                @csrf
                @method('PUT')
                <input type="hidden" name="_origen_modal" value="editar-pv">
                <input type="hidden" name="_pv_id" :value="pv?.id ?? ''">

                <p class="rounded-2xl bg-surface-low px-4 py-2 text-caption text-subtext-color" x-show="pv">
                    Sede: <strong class="text-default-font" x-text="pv?.sede_nombre"></strong>
                </p>

                <x-ui.input id="editar-pv-nombre" name="nombre" label="Nombre" x-model="nombre" required />

                <div class="w-full">
                    <label for="editar-pv-area" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Área</label>
                    <select id="editar-pv-area"
                            name="area_id"
                            x-model="areaId"
                            required
                            class="fc-select w-full rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-2.5 text-body text-default-font">
                        <template x-for="a in areasDisponibles" :key="'ed-' + a.id">
                            <option :value="String(a.id)" :selected="String(a.id) === String(areaId)" x-text="a.nombre"></option>
                        </template>
                    </select>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label for="editar-pv-membresias" class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3.5 transition hover:bg-surface-container">
                        <span class="text-body-bold font-body-bold text-default-font">Vende membresías</span>
                        <input id="editar-pv-membresias" type="checkbox" name="vende_membresias" value="1" x-model="vendeMembresias" class="size-5 accent-brand-primary">
                    </label>
                    <label for="editar-pv-productos" class="flex cursor-pointer items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3.5 transition hover:bg-surface-container">
                        <span class="text-body-bold font-body-bold text-default-font">Vende productos</span>
                        <input id="editar-pv-productos" type="checkbox" name="vende_productos" value="1" x-model="vendeProductos" class="size-5 accent-brand-primary">
                    </label>
                </div>

                <p x-show="!vendeMembresias && !vendeProductos" class="text-caption text-error-text">
                    El punto de venta debe vender membresías, productos o ambos.
                </p>

                <div x-show="vendeProductos" class="w-full">
                    <label for="editar-pv-almacen" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Almacén de despacho</label>
                    <select id="editar-pv-almacen"
                            name="almacen_id"
                            x-model="almacenId"
                            :disabled="!vendeProductos"
                            :required="vendeProductos"
                            class="fc-select w-full rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-2.5 text-body text-default-font">
                        <template x-for="al in almacenesDisponibles" :key="'ed-' + al.id">
                            <option :value="String(al.id)" :selected="String(al.id) === String(almacenId)" x-text="al.nombre"></option>
                        </template>
                    </select>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-pv')">Cancelar</x-ui.button>
                    <x-ui.button type="submit"
                                 ::disabled="!pv || (!vendeMembresias && !vendeProductos)"
                                 data-loading-text="Guardando...">
                        Guardar
                    </x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endpush
@endif
