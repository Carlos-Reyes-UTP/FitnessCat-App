<details class="rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-3">
    <summary class="cursor-pointer text-body-bold font-body-bold text-default-font">
        {{ $proveedor?->nombre ?? '+ Añadir proveedor' }}
        @if ($proveedor && ! $proveedor->activo)
            <span class="ml-1 text-caption font-caption text-subtext-color">· Inactivo</span>
        @endif
    </summary>
    <form action="{{ $proveedor ? route('proveedores.update', $proveedor->id) : route('proveedores.store') }}" method="post" class="mt-3 grid gap-3 sm:grid-cols-2">
        @csrf
        @if ($proveedor)
            @method('PUT')
        @endif
        <input type="hidden" name="sede_id" value="{{ $sede }}">
        @foreach (['nombre' => 'Nombre', 'ruc' => 'RUC', 'telefono' => 'Teléfono', 'direccion' => 'Dirección'] as $campo => $etiqueta)
            <label class="block text-caption font-caption text-subtext-color">
                {{ $etiqueta }}
                <input class="mt-1 block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3 py-2 text-body font-body text-default-font outline-none focus:border-brand-primary"
                       name="{{ $campo }}"
                       value="{{ $proveedor?->$campo }}"
                       @required($campo === 'nombre')>
            </label>
        @endforeach
        <input type="hidden" name="activo" value="0">
        <div class="flex items-center justify-between sm:col-span-2 pt-1">
            <label class="inline-flex cursor-pointer items-center gap-2 text-caption font-caption text-default-font">
                <input type="checkbox" name="activo" value="1" @checked($proveedor?->activo ?? true) class="accent-brand-primary">
                <span>Activo</span>
            </label>
            <x-ui.button type="submit">Guardar proveedor</x-ui.button>
        </div>
    </form>
</details>
