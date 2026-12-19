@if ($editaPolitica)
    <details class="my-4 rounded-2xl bg-surface-low p-4" @if ($errors->hasAny(['matricula','matricula_tras_dias','tolerancia_dias','abono_minimo_porcentaje','plazo_saldo_dias'])) open @endif>
        <summary class="cursor-pointer font-body-bold">Reglas de renovación y acceso</summary>
        <p class="my-3 text-caption">Se aplican a las próximas contrataciones de todas las sedes. Las membresías ya vendidas conservan sus condiciones.</p>
        <form method="POST" action="{{ route('membresias.politica') }}" class="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @csrf
            @method('PUT')
            <x-ui.input type="number" name="tolerancia_dias" min="0" max="365" required label="Tolerancia de renovación (días)"
                :value="$politica->tolerancia_dias" hint="Con 0 se renueva desde hoy. Dentro del plazo se continúa desde el vencimiento. La tolerancia no da acceso gratuito." />
            <x-ui.input type="number" name="matricula" min="0" max="999999.99" step="0.01" required label="Matrícula por reingreso (S/)"
                :value="number_format($politica->matricula_centimos / 100, 2, '.', '')" hint="Usa 0 para desactivar. Se suma después de aplicar descuentos." />
            <x-ui.input type="number" name="matricula_tras_dias" min="1" max="3650" label="Días sin contrato para cobrar matrícula"
                :value="$politica->matricula_tras_dias" hint="Debe superar la tolerancia. No se cobra en la primera inscripción ni en pases." />
            <x-ui.input type="number" name="abono_minimo_porcentaje" min="0" max="100" required label="Abono mínimo para ingresar (%)"
                :value="$politica->abono_minimo_porcentaje" hint="0 admite cualquier abono positivo. 100 exige el total." />
            <x-ui.input type="number" name="plazo_saldo_dias" min="1" max="3650" label="Plazo para pagar el saldo (días)"
                :value="$politica->plazo_saldo_dias" hint="Vacío permite mantener saldo. Se cuenta desde el inicio o la venta, lo que ocurra después. Las pausas no aplazan el pago." />
            <div class="self-center"><x-ui.button type="submit">Guardar reglas</x-ui.button></div>
        </form>
    </details>
@endif
