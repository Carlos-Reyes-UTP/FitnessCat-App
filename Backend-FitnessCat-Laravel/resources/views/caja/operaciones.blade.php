<div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-on-brand-primary/10 p-3">
    <span>Apertura · {{ \App\Support\Dinero::formato($t->apertura_centimos) }}</span>
    @if ($puedeCerrar)
        <button type="button" class="rounded-pill bg-surface-lowest px-4 py-2 text-caption text-default-font"
                @click="$dispatch('abrir-modal', 'movimiento-{{ $t->id }}')">Registrar movimiento</button>
        @push('modales')
            <x-ui.modal id="movimiento-{{ $t->id }}" titulo="Movimiento de caja" subtitulo="Turno #{{ $t->id }} · Solo efectivo">
                <form method="POST" action="{{ route('caja.movimiento',$t->id) }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="clave_solicitud" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <x-ui.select id="movimiento-tipo-{{ $t->id }}" name="tipo" label="Tipo de movimiento" required>
                        <option value="ingreso">Ingreso de efectivo o sencillo</option>
                        <option value="retiro">Retiro parcial</option>
                        <option value="gasto">Gasto de caja chica</option>
                    </x-ui.select>
                    <x-ui.input id="movimiento-importe-{{ $t->id }}" name="importe" label="Importe" type="number" min="0.01" max="9999999.99" step="0.01" required />
                    <x-ui.input id="movimiento-motivo-{{ $t->id }}" name="motivo" label="Motivo" maxlength="500" required />
                    <p class="text-caption">Este movimiento modifica el efectivo de caja. Las ventas se registran desde el punto de venta.</p>
                    <x-ui.button type="submit">Guardar movimiento</x-ui.button>
                </form>
            </x-ui.modal>
        @endpush
    @endif
</div>
@if ($t->movimientos->isNotEmpty())
    <details class="fc-disclosure w-full text-caption">
        <summary class="cursor-pointer font-body-bold">Movimientos manuales ({{ $t->movimientos->count() }})</summary>
        @foreach ($t->movimientos as $mov)
            <p class="mt-2">{{ $mov->registrado_en->copy()->timezone('America/Lima')->format('H:i') }} · {{ ucfirst($mov->tipo) }} · {{ \App\Support\Dinero::formato($mov->importe_centimos) }} · {{ $mov->motivo }}</p>
        @endforeach
    </details>
@endif
