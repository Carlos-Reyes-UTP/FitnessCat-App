@extends('layouts.app')
@section('titulo', 'Roles y permisos')

@section('encabezado')
    <header class="flex w-full flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Configuración</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Roles y permisos</h1>
        </div>
        @if ($puedePersonalizar)
            <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-rol')">Crear rol personalizado</x-ui.button>
        @endif
    </header>
@endsection

@section('contenido')

    @php
        $modulosPermisos = $permisosAgrupados->map(static function ($lista, string $modulo): array {
            return [
                'clave' => $modulo,
                'nombre' => \App\Support\Etiquetas::moduloPermiso($modulo),
                'permisos' => $lista->map(static fn ($p): array => [
                    'codigo' => $p->codigo,
                    'descripcion' => $p->descripcion,
                ])->values()->all(),
            ];
        })->values()->all();

        $rolesCatalogo = $roles->mapWithKeys(static function ($rol): array {
            return [
                $rol->id => [
                    'id' => $rol->id,
                    'nombre' => $rol->nombre,
                    'predeterminado' => $rol->predeterminado === 1,
                    'es_propietario_pred' => $rol->predeterminado === 1 && $rol->nombre === 'Propietario',
                    'asignaciones' => (int) $rol->asignaciones_count,
                    'permisos' => $rol->permisos->pluck('codigo')->values()->all(),
                    'url_permisos' => route('roles.permisos', $rol->id),
                    'url_update' => route('roles.update', $rol->id),
                ],
            ];
        })->all();

        $conteoPred = $roles->where('predeterminado', 1)->count();
        $conteoCustom = $roles->where('predeterminado', 0)->count();
        $conteoTotal = $roles->count();

        $origenModal = old('_origen_modal');
        $rolIdOld = (int) old('_rol_id');
        $modalReabrir = ($errors->any() && $origenModal) ? $origenModal : null;
        $obligatoriosPropietario = ['roles.gestionar', 'suscripcion.gestionar'];
    @endphp

    @if (! $puedePersonalizar)
        <div class="flex w-full flex-wrap items-center justify-between gap-4 rounded-card bg-alert-bg px-5 py-4 text-alert-text" role="status">
            <div>
                <p class="text-body-bold font-body-bold">Roles predeterminados activos</p>
                <p class="text-caption font-caption">Los {{ $conteoPred }} roles del sistema están listos para usar. Para crear roles nuevos o modificar permisos necesitas la licencia Profesional.</p>
            </div>
            <x-ui.button :href="route('planes.saas')" variant="outlined">Ver licencias</x-ui.button>
        </div>
    @endif

    <div class="w-full space-y-4"
         x-data="{
             busqueda: '',
             tipoFiltro: 'todos',
             coincide(texto, predeterminado) {
                 const okTipo = this.tipoFiltro === 'todos'
                     || (this.tipoFiltro === 'predeterminados' && predeterminado)
                     || (this.tipoFiltro === 'personalizados' && !predeterminado);
                 if (!okTipo) return false;
                 const q = this.busqueda.trim().toLowerCase();
                 return !q || texto.includes(q);
             },
             abrirPermisos(id) {
                 this.$dispatch('cargar-permisos-rol', { id });
                 this.$dispatch('abrir-modal', 'editar-permisos-rol');
             },
             abrirVerPermisos(id) {
                 this.$dispatch('cargar-ver-rol', { id });
                 this.$dispatch('abrir-modal', 'ver-permisos-rol');
             },
             abrirRenombrar(id) {
                 this.$dispatch('cargar-renombrar-rol', { id });
                 this.$dispatch('abrir-modal', 'renombrar-rol');
             },
         }"
         @if ($modalReabrir === 'nuevo-rol')
             x-init="$nextTick(() => $dispatch('abrir-modal', 'nuevo-rol'))"
         @elseif ($modalReabrir === 'editar-permisos-rol' && $rolIdOld > 0)
             x-init="$nextTick(() => { $dispatch('cargar-permisos-rol', { id: {{ $rolIdOld }}, usarOld: true }); $dispatch('abrir-modal', 'editar-permisos-rol'); })"
         @elseif ($modalReabrir === 'renombrar-rol' && $rolIdOld > 0)
             x-init="$nextTick(() => { $dispatch('cargar-renombrar-rol', { id: {{ $rolIdOld }}, usarOld: true }); $dispatch('abrir-modal', 'renombrar-rol'); })"
         @endif>

        {{-- Barra de búsqueda y filtro por tipo --}}
        <search class="block w-full">
            <div class="flex w-full flex-wrap items-center justify-between gap-3 rounded-card bg-surface-lowest px-4 py-3.5">
                <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filtrar por tipo de rol">
                    @foreach ([
                        ['id' => 'todos', 'etiqueta' => 'Todos', 'conteo' => $conteoTotal],
                        ['id' => 'predeterminados', 'etiqueta' => 'Predeterminados', 'conteo' => $conteoPred],
                        ['id' => 'personalizados', 'etiqueta' => 'Personalizados', 'conteo' => $conteoCustom],
                    ] as $filtro)
                        <button type="button"
                                @click="tipoFiltro = @js($filtro['id'])"
                                :aria-pressed="tipoFiltro === @js($filtro['id']) ? 'true' : 'false'"
                                :class="tipoFiltro === @js($filtro['id'])
                                    ? 'bg-brand-primary text-on-brand-primary'
                                    : 'bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font'"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-pill px-3 py-1.5 text-caption font-caption transition active:scale-[0.98]">
                            <span>{{ $filtro['etiqueta'] }}</span>
                            <span class="tabular-nums opacity-80">{{ $filtro['conteo'] }}</span>
                        </button>
                    @endforeach
                </div>

                <div class="min-w-56 flex-1 sm:max-w-sm">
                    <input type="search"
                           x-model="busqueda"
                           aria-label="Buscar rol o permiso"
                           placeholder="Buscar rol o permiso..."
                           class="w-full rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-2 text-caption font-caption text-default-font transition focus:border-brand-primary">
                </div>
            </div>
        </search>

        {{-- Tabla responsiva de roles --}}
        <div class="w-full overflow-hidden rounded-card bg-surface-lowest">
            <div tabindex="0" role="region" aria-labelledby="tabla-roles-titulo" class="fc-table-responsive">
                <table class="w-full text-left text-caption">
                    <caption id="tabla-roles-titulo" class="sr-only">Lista de roles y permisos</caption>
                    <thead class="border-b border-solid border-surface-high bg-surface-lowest text-label-medium font-label-medium uppercase text-subtext-color">
                        <tr>
                            <th scope="col" class="px-4 py-3">Rol</th>
                            <th scope="col" class="px-4 py-3">Permisos</th>
                            <th scope="col" class="px-4 py-3">Asignaciones</th>
                            <th scope="col" class="px-4 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-high/60">
                        @forelse ($roles as $rol)
                            @php
                                $esPred = $rol->predeterminado === 1;
                                $asignacionesCount = (int) $rol->asignaciones_count;
                                $permisosCount = $rol->permisos->count();
                                $textoBusqueda = mb_strtolower($rol->nombre.' '.$rol->permisos->pluck('descripcion')->join(' ').' '.$rol->permisos->pluck('codigo')->join(' '));
                            @endphp
                            <tr x-show="coincide(@js($textoBusqueda), @js($esPred))" class="transition hover:bg-surface-low/60">
                                <th scope="row" data-primary class="px-4 py-3 font-normal text-left">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-body-bold font-body-bold text-default-font">{{ $rol->nombre }}</span>
                                        @if ($esPred)
                                            <x-ui.badge tono="gris">Predeterminado</x-ui.badge>
                                        @else
                                            <x-ui.badge tono="azul">Personalizado</x-ui.badge>
                                        @endif
                                    </div>
                                </th>
                                <td data-label="Permisos" class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-1.5 sm:justify-start">
                                        <span class="mr-1 font-body-bold text-default-font tabular-nums">{{ $permisosCount }}</span>
                                        @foreach ($rol->permisos->take(3) as $perm)
                                            <span class="rounded-pill bg-surface-low px-2.5 py-0.5 text-caption text-subtext-color">{{ $perm->descripcion }}</span>
                                        @endforeach
                                        @if ($permisosCount > 3)
                                            <x-ui.badge tono="gris">+{{ $permisosCount - 3 }} más</x-ui.badge>
                                        @endif
                                    </div>
                                </td>
                                <td data-label="Asignaciones" class="px-4 py-3">
                                    @if ($asignacionesCount > 0)
                                        <a href="{{ route('personal.index', ['rol_id' => $rol->id, 'estado' => 'todos']) }}"
                                           class="inline-flex items-center gap-1 rounded-pill bg-surface-low px-2.5 py-1 text-caption font-body-bold text-default-font tabular-nums transition hover:bg-surface-container">
                                            {{ $asignacionesCount }} {{ $asignacionesCount === 1 ? 'asignación' : 'asignaciones' }}
                                        </a>
                                    @else
                                        <span class="text-subtext-color tabular-nums">0 asignaciones</span>
                                    @endif
                                </td>
                                <td data-label="Acciones" class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-end gap-2">
                                        @if ($puedePersonalizar)
                                            <button type="button"
                                                    @click="abrirPermisos({{ $rol->id }})"
                                                    class="cursor-pointer rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98]">
                                                Permisos
                                            </button>
                                            @if (! $esPred)
                                                <button type="button"
                                                        @click="abrirRenombrar({{ $rol->id }})"
                                                        class="cursor-pointer rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font transition hover:bg-surface-container active:scale-[0.98]">
                                                    Renombrar
                                                </button>
                                                @if ($asignacionesCount === 0)
                                                    <form method="POST"
                                                          action="{{ route('roles.destroy', $rol->id) }}"
                                                          data-confirmar="El rol {{ $rol->nombre }} se eliminará permanentemente."
                                                          data-confirmar-titulo="¿Eliminar rol?"
                                                          data-confirmar-boton="Sí, eliminar">
                                                        @csrf
                                                        @method('DELETE')
                                                        <x-ui.button type="submit"
                                                                     variant="danger"
                                                                     class="px-3.5 py-1.5 text-caption font-caption"
                                                                     data-loading-text="Eliminando...">
                                                            Eliminar
                                                        </x-ui.button>
                                                    </form>
                                                @else
                                                    <button type="button"
                                                            disabled
                                                            title="Quita este rol del personal asignado antes de eliminarlo"
                                                            class="cursor-not-allowed rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-subtext-color opacity-50">
                                                        Eliminar
                                                    </button>
                                                @endif
                                            @endif
                                        @else
                                            <button type="button"
                                                    @click="abrirVerPermisos({{ $rol->id }})"
                                                    class="cursor-pointer rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98]">
                                                Ver permisos
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="p-6">
                                    <x-ui.empty-state icono="shield" titulo="Sin roles registrados" descripcion="Crea roles para controlar el acceso del personal." />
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
    @if ($puedePersonalizar)
        {{-- Modal: Crear rol personalizado --}}
        <x-ui.modal id="nuevo-rol" titulo="Nuevo rol personalizado" subtitulo="Define un nombre y selecciona sus permisos" maxWidth="max-w-2xl">
            <form method="POST"
                  action="{{ route('roles.store') }}"
                  class="space-y-4"
                  x-data="{
                      filtro: '',
                      modulos: @js($modulosPermisos),
                      seleccionados: @js($origenModal === 'nuevo-rol' ? array_values((array) old('permisos', [])) : []),
                      estaMarcado(codigo) {
                          return this.seleccionados.includes(codigo);
                      },
                      alternar(codigo) {
                          if (this.estaMarcado(codigo)) {
                              this.seleccionados = this.seleccionados.filter(c => c !== codigo);
                          } else {
                              this.seleccionados = [...this.seleccionados, codigo];
                          }
                      },
                      todosMarcados(modulo) {
                          return modulo.permisos.length > 0 && modulo.permisos.every(p => this.estaMarcado(p.codigo));
                      },
                      alternarModulo(modulo) {
                          const codigos = modulo.permisos.map(p => p.codigo);
                          if (this.todosMarcados(modulo)) {
                              this.seleccionados = this.seleccionados.filter(c => !codigos.includes(c));
                          } else {
                              this.seleccionados = [...new Set([...this.seleccionados, ...codigos])];
                          }
                      },
                      coincidePermiso(p) {
                          const q = this.filtro.trim().toLowerCase();
                          return !q || p.descripcion.toLowerCase().includes(q) || p.codigo.toLowerCase().includes(q);
                      },
                      moduloVisible(modulo) {
                          return modulo.permisos.some(p => this.coincidePermiso(p));
                      },
                  }">
                @csrf
                <input type="hidden" name="_origen_modal" value="nuevo-rol">
                <x-ui.input id="nuevo-rol-nombre"
                            name="nombre"
                            label="Nombre del rol"
                            placeholder="Ej. Supervisor Nocturno"
                            :value="$origenModal === 'nuevo-rol' ? old('nombre', '') : ''"
                            required />

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <input type="search"
                           x-model="filtro"
                           aria-label="Filtrar permisos"
                           placeholder="Filtrar permisos..."
                           class="min-w-48 flex-1 rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-1.5 text-caption text-default-font transition focus:border-brand-primary">
                    <span class="text-caption font-caption text-subtext-color tabular-nums">
                        <strong class="text-default-font" x-text="seleccionados.length">0</strong> seleccionados
                    </span>
                </div>

                <div class="fc-scroll-area grid max-h-72 gap-3 pr-1 sm:grid-cols-2">
                    <template x-for="modulo in modulos" :key="modulo.clave">
                        <div x-show="moduloVisible(modulo)" class="rounded-2xl bg-surface-low p-3">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <p class="text-label-medium font-label-medium uppercase text-subtext-color" x-text="modulo.nombre"></p>
                                <button type="button"
                                        @click="alternarModulo(modulo)"
                                        class="cursor-pointer text-caption text-brand-primary hover:underline"
                                        x-text="todosMarcados(modulo) ? 'Quitar todo' : 'Marcar todo'"></button>
                            </div>
                            <div class="space-y-1.5">
                                <template x-for="perm in modulo.permisos" :key="perm.codigo">
                                    <label x-show="coincidePermiso(perm)" class="flex cursor-pointer items-center gap-2 text-caption font-caption text-default-font">
                                        <input type="checkbox"
                                               name="permisos[]"
                                               :value="perm.codigo"
                                               :checked="estaMarcado(perm.codigo)"
                                               @change="alternar(perm.codigo)"
                                               class="accent-brand-primary">
                                        <span x-text="perm.descripcion"></span>
                                    </label>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>

                <p x-show="seleccionados.length === 0" class="text-caption text-subtext-color">Selecciona al menos un permiso para crear el rol.</p>

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-rol')">Cancelar</x-ui.button>
                    <x-ui.button type="submit" ::disabled="seleccionados.length === 0" data-loading-text="Creando...">Crear rol</x-ui.button>
                </div>
            </form>
        </x-ui.modal>

        {{-- Modal único: Editar matriz de permisos de un rol --}}
        <x-ui.modal id="editar-permisos-rol" titulo="Editar permisos del rol" subtitulo="Ajusta los permisos asignados por módulo" maxWidth="max-w-2xl">
            <form method="POST"
                  :action="rol ? rol.url_permisos : '#'"
                  class="space-y-4"
                  x-data="{
                      catalogo: @js($rolesCatalogo),
                      modulos: @js($modulosPermisos),
                      obligatorios: @js($obligatoriosPropietario),
                      oldPermisos: @js($origenModal === 'editar-permisos-rol' ? array_values((array) old('permisos', [])) : []),
                      rol: null,
                      filtro: '',
                      seleccionados: [],
                      cargar({ id, usarOld = false }) {
                          const encontrado = this.catalogo[id];
                          if (!encontrado) return;
                          this.rol = encontrado;
                          this.filtro = '';
                          const base = usarOld && this.oldPermisos.length > 0 ? this.oldPermisos : encontrado.permisos;
                          this.seleccionados = [...new Set([
                              ...base,
                              ...(encontrado.es_propietario_pred ? this.obligatorios : []),
                          ])];
                      },
                      esObligatorio(codigo) {
                          return Boolean(this.rol?.es_propietario_pred && this.obligatorios.includes(codigo));
                      },
                      estaMarcado(codigo) {
                          return this.seleccionados.includes(codigo);
                      },
                      alternar(codigo) {
                          if (this.esObligatorio(codigo)) return;
                          if (this.estaMarcado(codigo)) {
                              this.seleccionados = this.seleccionados.filter(c => c !== codigo);
                          } else {
                              this.seleccionados = [...this.seleccionados, codigo];
                          }
                      },
                      todosMarcados(modulo) {
                          const editables = modulo.permisos.filter(p => !this.esObligatorio(p.codigo));
                          return editables.length > 0 && editables.every(p => this.estaMarcado(p.codigo));
                      },
                      alternarModulo(modulo) {
                          const editables = modulo.permisos.filter(p => !this.esObligatorio(p.codigo)).map(p => p.codigo);
                          if (this.todosMarcados(modulo)) {
                              this.seleccionados = this.seleccionados.filter(c => !editables.includes(c));
                          } else {
                              this.seleccionados = [...new Set([...this.seleccionados, ...editables])];
                          }
                      },
                      coincidePermiso(p) {
                          const q = this.filtro.trim().toLowerCase();
                          return !q || p.descripcion.toLowerCase().includes(q) || p.codigo.toLowerCase().includes(q);
                      },
                      moduloVisible(modulo) {
                          return modulo.permisos.some(p => this.coincidePermiso(p));
                      },
                  }"
                  x-on:cargar-permisos-rol.window="cargar($event.detail)">
                @csrf
                @method('PUT')
                <input type="hidden" name="_origen_modal" value="editar-permisos-rol">
                <input type="hidden" name="_rol_id" :value="rol?.id ?? ''">

                <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-surface-low px-4 py-2.5 text-caption">
                    <span class="font-body-bold text-default-font" x-text="rol?.nombre ?? ''"></span>
                    <span class="text-subtext-color tabular-nums">
                        <strong class="text-default-font" x-text="seleccionados.length">0</strong> permisos activos
                    </span>
                </div>

                <template x-if="rol?.es_propietario_pred">
                    <p class="rounded-2xl bg-secondary-container/60 px-3.5 py-2 text-caption text-on-secondary-container">
                        El rol Propietario debe conservar los permisos de gestión de roles y suscripción.
                    </p>
                </template>

                <template x-if="rol?.es_propietario_pred">
                    <div>
                        <template x-for="cod in obligatorios" :key="'obl-' + cod">
                            <input type="hidden" name="permisos[]" :value="cod">
                        </template>
                    </div>
                </template>

                <input type="search"
                       x-model="filtro"
                       aria-label="Filtrar permisos del rol"
                       placeholder="Filtrar permisos..."
                       class="w-full rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-1.5 text-caption text-default-font transition focus:border-brand-primary">

                <div class="fc-scroll-area grid max-h-72 gap-3 pr-1 sm:grid-cols-2">
                    <template x-for="modulo in modulos" :key="'ed-' + modulo.clave">
                        <div x-show="moduloVisible(modulo)" class="rounded-2xl bg-surface-low p-3">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <p class="text-label-medium font-label-medium uppercase text-subtext-color" x-text="modulo.nombre"></p>
                                <button type="button"
                                        x-show="modulo.permisos.some(p => !esObligatorio(p.codigo))"
                                        @click="alternarModulo(modulo)"
                                        class="cursor-pointer text-caption text-brand-primary hover:underline"
                                        x-text="todosMarcados(modulo) ? 'Quitar todo' : 'Marcar todo'"></button>
                            </div>
                            <div class="space-y-1.5">
                                <template x-for="perm in modulo.permisos" :key="'ed-' + perm.codigo">
                                    <label x-show="coincidePermiso(perm)"
                                           :class="esObligatorio(perm.codigo) ? 'cursor-not-allowed opacity-80' : 'cursor-pointer'"
                                           class="flex items-center gap-2 text-caption font-caption text-default-font">
                                        <input type="checkbox"
                                               :name="esObligatorio(perm.codigo) ? null : 'permisos[]'"
                                               :value="perm.codigo"
                                               :checked="estaMarcado(perm.codigo)"
                                               :disabled="esObligatorio(perm.codigo)"
                                               @change="alternar(perm.codigo)"
                                               class="accent-brand-primary">
                                        <span class="flex-1" x-text="perm.descripcion"></span>
                                        <span x-show="esObligatorio(perm.codigo)" class="rounded-pill bg-surface-container px-2 py-0.5 text-[11px] text-subtext-color">Obligatorio</span>
                                    </label>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>

                <p x-show="seleccionados.length === 0" class="text-caption text-subtext-color">El rol debe conservar al menos un permiso.</p>

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-permisos-rol')">Cancelar</x-ui.button>
                    <x-ui.button type="submit" ::disabled="!rol || seleccionados.length === 0" data-loading-text="Guardando...">Guardar cambios</x-ui.button>
                </div>
            </form>
        </x-ui.modal>

        {{-- Modal único: Renombrar rol personalizado --}}
        <x-ui.modal id="renombrar-rol" titulo="Renombrar rol" subtitulo="Actualiza el nombre visible del rol personalizado">
            <form method="POST"
                  :action="rol ? rol.url_update : '#'"
                  class="space-y-4"
                  x-data="{
                      catalogo: @js($rolesCatalogo),
                      rol: null,
                      nombre: '',
                      cargar({ id, usarOld = false }) {
                          const encontrado = this.catalogo[id];
                          if (!encontrado) return;
                          this.rol = encontrado;
                          this.nombre = usarOld ? @js($origenModal === 'renombrar-rol' ? (string) old('nombre', '') : '') : encontrado.nombre;
                      }
                  }"
                  x-on:cargar-renombrar-rol.window="cargar($event.detail)">
                @csrf
                @method('PUT')
                <input type="hidden" name="_origen_modal" value="renombrar-rol">
                <input type="hidden" name="_rol_id" :value="rol?.id ?? ''">
                <x-ui.input id="renombrar-rol-nombre" name="nombre" label="Nuevo nombre" x-model="nombre" maxlength="120" required />
                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'renombrar-rol')">Cancelar</x-ui.button>
                    <x-ui.button type="submit" ::disabled="!rol" data-loading-text="Guardando...">Guardar</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @else
        {{-- Modal único de solo lectura: Ver permisos del rol --}}
        <x-ui.modal id="ver-permisos-rol" titulo="Permisos del rol" subtitulo="Vista de solo lectura según tu licencia actual" maxWidth="max-w-2xl">
            <div class="space-y-4"
                 x-data="{
                     catalogo: @js($rolesCatalogo),
                     modulos: @js($modulosPermisos),
                     rol: null,
                     cargar({ id }) {
                         this.rol = this.catalogo[id] || null;
                     },
                     permisosModulo(modulo) {
                         if (!this.rol) return [];
                         return modulo.permisos.filter(p => this.rol.permisos.includes(p.codigo));
                     }
                 }"
                 x-on:cargar-ver-rol.window="cargar($event.detail)">
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-solid border-surface-high pb-3">
                    <p class="text-body-large font-body-bold text-default-font" x-text="rol?.nombre ?? ''"></p>
                    <p class="text-caption font-caption text-subtext-color tabular-nums">
                        <strong class="font-body-bold text-default-font" x-text="rol?.permisos.length ?? 0">0</strong> permisos
                    </p>
                </div>
                <div class="grid gap-x-8 gap-y-5 sm:grid-cols-2">
                    <template x-for="modulo in modulos" :key="'ver-' + modulo.clave">
                        <section x-show="permisosModulo(modulo).length > 0" class="break-inside-avoid">
                            <h3 class="text-label-medium font-label-medium text-subtext-color" x-text="modulo.nombre"></h3>
                            <ul class="mt-2 space-y-1.5 text-body text-default-font">
                                <template x-for="perm in permisosModulo(modulo)" :key="'ver-' + perm.codigo">
                                    <li class="flex items-start gap-2.5">
                                        <span class="mt-2 size-1 shrink-0 rounded-full bg-outline-variant" aria-hidden="true"></span>
                                        <span x-text="perm.descripcion"></span>
                                    </li>
                                </template>
                            </ul>
                        </section>
                    </template>
                </div>
                <div class="flex justify-end border-t border-solid border-surface-high pt-4">
                    <x-ui.button type="button" variant="outlined" @click="$dispatch('cerrar-modal', 'ver-permisos-rol')">Cerrar</x-ui.button>
                </div>
            </div>
        </x-ui.modal>
    @endif
@endpush
