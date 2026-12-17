@extends('layouts.app')
@section('titulo', 'Registrar movimiento')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div>
            <x-ui.breadcrumbs :items="[['label' => 'Existencias', 'url' => route('inventario.index')], ['label' => 'Registrar movimiento']]" />
            <h1 class="text-headline-small font-headline-small text-default-font">Registrar movimiento</h1>
        </div>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-catalogo')

    <div class="w-full"
         x-data="{
             tipo: @js(old('tipo', $preseleccion['tipo'] ?: 'ingreso')),
             sentido: @js(old('sentido', 'entrada')),
             almacenId: @js((string) old('almacen_id', $preseleccion['almacen_id'] ?: ($almacenes->first()?->id ?? ''))),
             productoId: @js((string) old('producto_id', $preseleccion['producto_id'] ?: ($productos->first()?->id ?? ''))),
             cantidad: @js((int) old('cantidad', 1)),
             stocks: @js($stockActual),
             almacenesNombres: @js($almacenes->mapWithKeys(fn ($al) => [(string) $al->id => trim(($al->sede?->nombre ? $al->sede->nombre.' · ' : '').$al->nombre)])),
             productosInfo: @js($productos->mapWithKeys(fn ($prod) => [(string) $prod->id => ['nombre' => $prod->nombre, 'sku' => $prod->sku]])),
             registroActual() {
                 return this.stocks[`${this.almacenId}-${this.productoId}`] ?? null;
             },
             stockActual() {
                 const registro = this.registroActual();
                 if (registro === null || registro === undefined) return 0;
                 return typeof registro === 'object' ? Number(registro.cantidad ?? 0) : Number(registro);
             },
             minimoActual() {
                 const registro = this.registroActual();
                 return registro && typeof registro === 'object' && registro.minimo !== undefined
                     ? Number(registro.minimo)
                     : null;
             },
             cantidadNormalizada() {
                 const numero = parseInt(this.cantidad, 10);
                 return Number.isFinite(numero) && numero > 0 ? numero : 0;
             },
             variacionFirmada() {
                 const qty = this.cantidadNormalizada();
                 if (qty <= 0) return 0;
                 if (this.tipo === 'merma') return -qty;
                 if (this.tipo === 'ajuste') return this.sentido === 'salida' ? -qty : qty;
                 return qty;
             },
             variacionTexto() {
                 const variacion = this.variacionFirmada();
                 return variacion > 0 ? `+${variacion}` : String(variacion);
             },
             stockResultante() {
                 return this.stockActual() + this.variacionFirmada();
             },
             nombreAlmacen() {
                 return this.almacenesNombres[String(this.almacenId)] || '—';
             },
             productoSeleccionado() {
                 return this.productosInfo[String(this.productoId)] || null;
             }
         }">
        <div class="grid w-full grid-cols-12 items-start gap-6 mobile:grid-cols-1">
            <div class="col-span-7 mobile:col-span-1">
                <x-ui.card titulo="Detalle del movimiento">
                    @if ($productos->isEmpty())
                        <x-ui.empty-state icono="box"
                                          titulo="Sin productos activos"
                                          descripcion="Necesitas al menos un producto activo en el catálogo para registrar movimientos de stock.">
                            <x-slot:accion>
                                <x-ui.button :href="route('productos.index')">Ir a Productos</x-ui.button>
                            </x-slot:accion>
                        </x-ui.empty-state>
                    @else
                        <form method="POST" action="{{ route('inventario.movimientos.store') }}" class="space-y-4">
                            @csrf

                            <x-ui.select name="tipo" label="Tipo de movimiento" x-model="tipo" required>
                                <option value="ingreso">Ingreso de mercadería (+)</option>
                                <option value="apertura">Apertura de inventario (+)</option>
                                <option value="merma">Merma / pérdida (−)</option>
                                <option value="ajuste">Ajuste de inventario (+/−)</option>
                            </x-ui.select>

                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-ui.select name="almacen_id" label="Almacén" x-model="almacenId" required>
                                    @foreach ($almacenes as $almacen)
                                        <option value="{{ $almacen->id }}" @selected((string) old('almacen_id', $preseleccion['almacen_id'] ?: ($almacenes->first()?->id ?? '')) === (string) $almacen->id)>
                                            {{ $almacen->sede?->nombre }} · {{ $almacen->nombre }}
                                        </option>
                                    @endforeach
                                </x-ui.select>

                                <x-ui.select name="producto_id" label="Producto" x-model="productoId" required>
                                    @foreach ($productos as $producto)
                                        <option value="{{ $producto->id }}" @selected((string) old('producto_id', $preseleccion['producto_id'] ?: ($productos->first()?->id ?? '')) === (string) $producto->id)>
                                            {{ $producto->nombre }} ({{ $producto->sku }})
                                        </option>
                                    @endforeach
                                </x-ui.select>
                            </div>

                            <div x-show="tipo === 'ajuste'" x-cloak>
                                <x-ui.select name="sentido"
                                             label="Sentido del ajuste"
                                             x-model="sentido"
                                             ::disabled="tipo !== 'ajuste'">
                                    <option value="entrada">+ Sumar al stock</option>
                                    <option value="salida">− Restar del stock</option>
                                </x-ui.select>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-3">
                                <x-ui.input name="cantidad"
                                            label="Cantidad"
                                            type="number"
                                            min="1"
                                            step="1"
                                            :value="old('cantidad', 1)"
                                            x-model.number="cantidad"
                                            required />

                                <x-ui.input name="minimo"
                                            label="Stock mínimo (opcional)"
                                            type="number"
                                            min="0"
                                            step="1"
                                            hint="Vacío conserva el actual." />

                                <x-ui.input name="fecha_vencimiento"
                                            label="Vencimiento (opcional)"
                                            type="date"
                                            hint="Solo si aplica lote." />
                            </div>

                            <x-ui.textarea name="nota"
                                           label="Nota (obligatoria en ajustes)"
                                           rows="3"
                                           placeholder="Detalla el motivo, guía de ingreso o referencia del ajuste..."
                                           ::required="tipo === 'ajuste'" />

                            <div class="flex flex-wrap items-center justify-end gap-2 pt-2">
                                <x-ui.button variant="ghost" :href="route('inventario.index')">
                                    Volver a existencias
                                </x-ui.button>
                                <x-ui.button type="submit" ::disabled="stockResultante() < 0">
                                    Confirmar y actualizar existencias
                                </x-ui.button>
                            </div>
                        </form>
                    @endif
                </x-ui.card>
            </div>

            <div class="col-span-5 mobile:col-span-1">
                <x-ui.card titulo="Impacto en existencias" subtitulo="Vista previa antes de guardar" tonal>
                    <div class="space-y-4">
                        <div class="rounded-2xl border border-solid border-surface-high bg-surface-lowest p-4">
                            <p class="text-label-medium font-label-medium uppercase text-subtext-color">Destino seleccionado</p>
                            <p class="mt-1 text-body-bold font-body-bold text-default-font"
                               x-text="productoSeleccionado()?.nombre || 'Sin producto'"></p>
                            <p class="text-caption font-caption text-subtext-color">
                                <span class="font-mono" x-text="productoSeleccionado()?.sku || '—'"></span>
                                · <span x-text="nombreAlmacen()"></span>
                            </p>
                        </div>

                        <div class="space-y-3 rounded-2xl border border-solid border-surface-high bg-surface-lowest p-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-body font-body text-subtext-color">Stock actual</span>
                                <span class="text-title-medium font-title-medium tabular-nums text-default-font" x-text="stockActual()"></span>
                            </div>

                            <div class="flex items-center justify-between gap-2">
                                <span class="text-body font-body text-subtext-color">Variación</span>
                                <span class="text-title-medium font-title-medium tabular-nums"
                                      :class="variacionFirmada() > 0 ? 'text-success-text' : (variacionFirmada() < 0 ? 'text-error-text' : 'text-subtext-color')"
                                      x-text="variacionTexto()"></span>
                            </div>

                            <div class="flex items-center justify-between gap-2 border-t border-solid border-surface-high pt-3">
                                <span class="text-body-bold font-body-bold text-default-font">Stock resultante</span>
                                <span class="text-kpi-value font-kpi-value tabular-nums"
                                      :class="stockResultante() < 0 ? 'text-error-text' : 'text-default-font'"
                                      x-text="stockResultante()"></span>
                            </div>

                            <p x-show="minimoActual() !== null" x-cloak class="text-caption font-caption text-subtext-color">
                                Mínimo configurado actualmente: <span class="font-body-bold tabular-nums text-default-font" x-text="minimoActual()"></span>
                            </p>
                        </div>

                        <div x-show="stockResultante() < 0" x-cloak class="rounded-2xl bg-error-bg px-4 py-3 text-error-text">
                            <p class="text-body-bold font-body-bold">Stock insuficiente</p>
                            <p class="mt-0.5 text-caption font-caption">
                                El movimiento dejaría el stock en negativo. Reduce la cantidad o verifica el almacén elegido.
                            </p>
                        </div>
                    </div>
                </x-ui.card>
            </div>
        </div>
    </div>
@endsection
