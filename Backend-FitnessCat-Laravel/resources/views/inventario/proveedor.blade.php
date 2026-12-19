<details class="border-b border-surface-high py-3">
    <summary class="cursor-pointer font-body-bold">{{ $proveedor?->nombre ?? 'Añadir proveedor' }} {{ $proveedor && !$proveedor->activo ? ' · Inactivo' : '' }}</summary>
    <form action="{{ $proveedor ? route('proveedores.update', $proveedor->id) : route('proveedores.store') }}" method="post" class="mt-3 grid gap-3 sm:grid-cols-2">
        @csrf
        @if ($proveedor)
            @method('PUT')
        @endif
        <input type="hidden" name="sede_id" value="{{ $sede }}">
        @foreach (['nombre'=>'Nombre', 'ruc'=>'RUC', 'telefono'=>'Teléfono', 'direccion'=>'Dirección'] as $campo=>$etiqueta)
            <label>{{ $etiqueta }}
                <input class="block w-full rounded-xl border border-surface-high bg-surface-low px-3 py-2 text-default-font" name="{{ $campo }}" value="{{ $proveedor?->$campo }}" @required($campo === 'nombre')>
            </label>
        @endforeach
        <input type="hidden" name="activo" value="0">
        <label><input type="checkbox" name="activo" value="1" @checked($proveedor?->activo ?? true)> Activo</label>
        <x-ui.button type="submit">Guardar proveedor</x-ui.button>
    </form>
</details>
