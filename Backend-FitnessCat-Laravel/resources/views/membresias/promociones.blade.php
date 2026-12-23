@permiso('precios.cambiar')
    @php $planesSelector = $planesActivos ?? $planes; @endphp
    <section class="w-full space-y-5 rounded-card bg-surface-lowest p-6 dark:border dark:border-solid dark:border-surface-high">
        <div>
            <h2 class="text-title-medium font-title-medium text-default-font">Promociones por plan</h2>
            <p class="mt-0.5 text-caption font-caption text-subtext-color">Se aplica una promoción por contratación según el día de venta. El descuento fijo se resta una sola vez del total.</p>
        </div>

        @if ($promociones->isNotEmpty())
            <ul class="divide-y divide-surface-high/60 overflow-hidden rounded-2xl border border-solid border-surface-high bg-surface-low">
                @foreach ($promociones as $promo)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-caption">
                        <div class="min-w-0">
                            <p class="text-body-bold font-body-bold text-default-font">
                                {{ $promo->nombre }} · {{ $planes->find($promo->plan_id)?->nombre ?? 'Plan retirado' }}
                            </p>
                            <p class="tabular-nums text-subtext-color">
                                Descuento: {{ $promo->tipo === 'fijo' ? \App\Support\Dinero::formato($promo->valor) : $promo->valor.'%' }} · Vigente del {{ $promo->desde }} al {{ $promo->hasta }}
                            </p>
                        </div>
                        <form method="POST" action="{{ route('promociones.retirar', $promo->id) }}">
                            @csrf @method('DELETE')
                            <x-ui.button type="submit" variant="outlined">Retirar</x-ui.button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="rounded-2xl bg-surface-low px-4 py-3 text-caption font-caption text-subtext-color">
                No hay promociones activas. Crea una abajo para aplicarla al vender o renovar.
            </p>
        @endif

        <form method="POST" action="{{ route('promociones.store') }}" x-data="{ tipo: @js(old('tipo', 'porcentaje')) }" class="grid items-end gap-3 border-t border-solid border-surface-high pt-4 sm:grid-cols-2 lg:grid-cols-3">
            @csrf
            <x-ui.input id="promo-nombre" name="nombre" label="Nombre de la promoción" maxlength="80" required />
            <x-ui.select id="promo-plan" name="plan_id" label="Plan" :options="$planesSelector->pluck('nombre','id')" required />
            <x-ui.select id="promo-tipo" name="tipo" label="Descuento" :options="['porcentaje' => 'Porcentaje (%)', 'fijo' => 'Importe fijo (S/)']" x-model="tipo" required />
            <div x-show="tipo === 'porcentaje'">
                <x-ui.input id="promo-valor" type="number" min="1" max="100" step="1" name="valor" label="Porcentaje (%)" placeholder="Ej. 15" ::disabled="tipo !== 'porcentaje'" ::required="tipo === 'porcentaje'" />
            </div>
            <div x-show="tipo === 'fijo'" x-cloak>
                <x-ui.input id="promo-importe" type="number" min="0.01" max="21474836.47" step="0.01" name="importe" label="Descuento fijo (S/)" placeholder="Ej. 15.00" ::disabled="tipo !== 'fijo'" ::required="tipo === 'fijo'" />
            </div>
            <x-ui.input id="promo-desde" type="date" name="desde" label="Desde" :value="$hoy" required />
            <x-ui.input id="promo-hasta" type="date" name="hasta" label="Hasta inclusive" :min="$hoy" required />
            <div><x-ui.button type="submit">Crear promoción</x-ui.button></div>
        </form>
    </section>
@endpermiso
