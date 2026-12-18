@permiso('precios.cambiar')
    <details class="my-4 rounded-2xl bg-surface-low p-4">
        <summary class="cursor-pointer font-body-bold">Promociones por plan · {{ $promociones->count() }}</summary>
        <p class="my-3 text-caption">Se aplica una promoción por contratación según el día de venta. El descuento fijo se resta una sola vez del total.</p>
        @foreach ($promociones as $promo)
            <form method="POST" action="{{ route('promociones.retirar', $promo->id) }}" class="mb-3 flex flex-wrap items-center justify-between gap-2 text-caption">
                @csrf @method('DELETE')
                <span>{{ $promo->nombre }} · {{ $planes->find($promo->plan_id)?->nombre ?? 'Plan retirado' }} · {{ $promo->tipo === 'fijo' ? \App\Support\Dinero::formato($promo->valor) : $promo->valor.'%' }} · {{ $promo->desde }} al {{ $promo->hasta }}</span>
                <x-ui.button type="submit" variant="outlined">Retirar</x-ui.button>
            </form>
        @endforeach
        <form method="POST" action="{{ route('promociones.store') }}" class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-3">
            @csrf
            <x-ui.input name="nombre" label="Nombre de la promoción" maxlength="80" required />
            <x-ui.select id="plan-promocion" name="plan_id" label="Plan" :options="$planes->pluck('nombre','id')" required />
            <x-ui.select name="tipo" label="Descuento" :options="['porcentaje' => 'Porcentaje', 'fijo' => 'Importe fijo en céntimos']" required />
            <x-ui.input type="number" min="1" name="valor" label="Valor en % o céntimos" required />
            <x-ui.input type="date" name="desde" label="Desde" :value="$hoy" required />
            <x-ui.input type="date" name="hasta" label="Hasta inclusive" :min="$hoy" required />
            <x-ui.button type="submit">Crear promoción</x-ui.button>
        </form>
    </details>
@endpermiso
