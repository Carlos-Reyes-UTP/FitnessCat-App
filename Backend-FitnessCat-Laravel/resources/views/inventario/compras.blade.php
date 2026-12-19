@extends('layouts.app')
@section('titulo', 'Compras y margen')
@section('encabezado')
    <h1 class="text-headline-small font-headline-small text-default-font">Compras y margen</h1>
@endsection
@section('contenido')
    @include('partials.subnav-catalogo')
    @include('partials.filtro-sede-mes')
    @php
        $dinero = fn ($valor) => $valor === null ? 'Sin costo' : \App\Support\Dinero::formato(round($valor));
        $pendientes = $costos->filter(fn ($c) => $c->cantidad > 0 && is_null($c->costo_promedio_centimos))
            ->map(fn ($c) => $c->almacen_id.'-'.$c->producto_id)->values();
        $lista = $productos->pluck('nombre','id');
        $lugares = $almacenes->pluck('nombre','id');
    @endphp
    @if ($puedeComprar)
        <section class="rounded-2xl bg-surface-lowest p-5">
            <h2 class="font-body-bold">Proveedores de la sede</h2>
            @include('inventario.proveedor', ['proveedor'=>null])
            @foreach ($proveedores as $proveedor)
                @include('inventario.proveedor')
            @endforeach
        </section>
        @if ($almacenes->isNotEmpty() && $productos->isNotEmpty())
            <form method="post" action="{{ route('compras.store') }}" class="space-y-4 rounded-2xl bg-surface-lowest p-5"
                x-data="{ almacen: @js((string) old('almacen_id',$almacenes->first()->id)), previos: @js($pendientes),
                    filas: @js(old('items', [['producto_id'=>'','cantidad'=>1,'costo'=>'','inicial'=>'']])) }">
                @csrf
                <input type="hidden" name="sede_id" value="{{ $sede }}">
                <input type="hidden" name="clave_solicitud" value="{{ old('clave_solicitud', (string) Str::uuid()) }}">
                <h2 class="font-body-bold">Registrar compra de hoy</h2>
                <div class="grid gap-3 lg:grid-cols-3">
                    <label>Almacén
                        <select name="almacen_id" x-model="almacen" class="block w-full rounded-xl border border-surface-high bg-surface-low px-3 py-2 text-default-font" required>
                            @foreach ($almacenes as $a)
                                <option value="{{ $a->id }}">{{ $a->nombre }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Proveedor
                        <select name="proveedor_id" class="block w-full rounded-xl border border-surface-high bg-surface-low px-3 py-2 text-default-font">
                            <option value="">Sin proveedor</option>
                            @foreach ($proveedores->where('activo',true) as $p)
                                <option value="{{ $p->id }}" @selected(old('proveedor_id') == $p->id)>{{ $p->nombre }}</option>
                            @endforeach
                        </select>
                    </label>
                    <x-ui.input name="referencia" label="Referencia opcional" maxlength="100"/>
                </div>
                <template x-for="(fila,i) in filas" :key="i">
                    <div class="flex flex-wrap items-end gap-3">
                        <label>Producto
                            <select class="block rounded-xl border border-surface-high bg-surface-low px-3 py-2 text-default-font" x-model="fila.producto_id" :name="'items['+i+'][producto_id]'" required>
                                <option value="">Seleccionar</option>
                                @foreach ($productos as $p)
                                    <option value="{{ $p->id }}">{{ $p->nombre }} · {{ $p->sku }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>Unidades <input class="block w-28 rounded-xl border border-surface-high bg-surface-low px-3 py-2 text-default-font" type="number" min="1" required x-model="fila.cantidad" :name="'items['+i+'][cantidad]'"></label>
                        <label>Costo unitario (S/) <input class="block w-36 rounded-xl border border-surface-high bg-surface-low px-3 py-2 text-default-font" type="number" min="0.01" step="0.01" required x-model="fila.costo" :name="'items['+i+'][costo]'"></label>
                        <template x-if="previos.includes(almacen+'-'+fila.producto_id)">
                            <label>Costo unitario del stock previo (S/) <input class="block w-36 rounded-xl border border-surface-high bg-surface-low px-3 py-2 text-default-font" type="number" min="0" step="0.01" required x-model="fila.inicial" :name="'items['+i+'][inicial]'"></label>
                        </template>
                        <button type="button" class="text-error-text" x-show="filas.length>1" @click="filas.splice(i,1)">Quitar</button>
                    </div>
                </template>
                <div class="flex flex-wrap items-center gap-4">
                    <button type="button" class="text-brand-primary" x-show="filas.length<100" @click="filas.push({producto_id:'', cantidad:1, costo:'', inicial:''})">+ Otro producto</button>
                    <strong x-text="'Total S/ '+(filas.reduce((s,f)=>s+Math.round(f.costo*100)*f.cantidad,0)/100).toFixed(2)"></strong>
                    <x-ui.button type="submit">Registrar e ingresar stock</x-ui.button>
                </div>
            </form>
        @else
            <p>Crea un almacén y al menos un producto para registrar compras.</p>
        @endif
    @endif
    <details class="rounded-2xl bg-surface-lowest p-5">
        <summary class="cursor-pointer font-body-bold">Stock actual y costo promedio por unidad</summary>
        @foreach ($costos as $c)
            <p class="mt-2">{{ $lugares[$c->almacen_id] }} · {{ $lista[$c->producto_id] ?? 'Producto retirado' }} · {{ $c->cantidad }} unidades · {{ $dinero($c->costo_promedio_centimos) }}</p>
        @endforeach
    </details>
    @if ($puedeVer)
        <section class="space-y-3 overflow-x-auto rounded-2xl bg-surface-lowest p-5">
            <h2 class="font-body-bold">Margen bruto del mes</h2>
            <p class="text-caption text-subtext-color">Incluye ventas por cobrar y descuenta devoluciones proporcionales. Si falta un costo histórico, se omite el margen de ese producto.</p>
            <table class="w-full whitespace-nowrap text-left">
                <thead><tr><th>Producto</th><th>Unidades</th><th>Venta neta</th><th>Costo</th><th>Ganancia bruta</th><th>Margen</th></tr></thead>
                <tbody>
                    @forelse ($rentabilidad as $r)
                        <tr class="border-t border-surface-high"><td class="py-3 pr-3">{{ $r->nombre }}</td><td>{{ $r->unidades }}</td>
                            <td>{{ $dinero($r->venta_centimos) }}</td><td>{{ $dinero($r->costo_centimos) }}</td>
                            <td>{{ $dinero($r->ganancia_centimos) }}</td><td>{{ $r->margen === null ? '—' : $r->margen.'%' }}</td></tr>
                    @empty
                        <tr><td colspan="6" class="py-4">Sin ventas en este mes.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    @endif
    <section class="space-y-3 rounded-2xl bg-surface-lowest p-5">
        <h2 class="font-body-bold">Compras del mes</h2>
        @forelse ($historial as $c)
            <details>
                <summary class="cursor-pointer">#{{ $c->id }} · {{ \Illuminate\Support\Carbon::parse($c->registrado_en,'UTC')->timezone('America/Lima')->format('d/m H:i') }} · {{ $lugares[$c->almacen_id] }} · {{ $proveedores->firstWhere('id',$c->proveedor_id)?->nombre ?? 'Sin proveedor' }} · {{ $c->referencia }} · {{ $dinero($c->total_centimos) }}</summary>
                @foreach ($lineas[$c->id] as $item)
                    <p class="ml-4">{{ $item->nombre }} · {{ $item->cantidad }} × {{ $dinero($item->costo_unitario_centimos) }}</p>
                @endforeach
            </details>
        @empty
            <p>Sin compras registradas en el mes.</p>
        @endforelse
        {{ $historial->links() }}
    </section>
@endsection
