@if ($editaPolitica)
    <section class="w-full rounded-card bg-surface-lowest p-6 dark:border dark:border-solid dark:border-surface-high">
        <div class="mb-4">
            <h2 class="text-title-medium font-title-medium text-default-font">Reglas de renovación y acceso</h2>
            <p class="mt-0.5 text-caption font-caption text-subtext-color">Se aplican a las próximas contrataciones de todas las sedes. Las membresías ya vendidas conservan sus condiciones.</p>
        </div>
        <form method="POST" action="{{ route('membresias.politica') }}" class="grid items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @csrf
            @method('PUT')
            <x-ui.input id="politica-tolerancia" type="number" name="tolerancia_dias" min="0" max="365" required label="Tolerancia de renovación (días)"
                :value="$politica->tolerancia_dias" hint="Con 0 se renueva desde hoy. Dentro del plazo se continúa desde el vencimiento." />
            <x-ui.input id="politica-matricula" type="number" name="matricula" min="0" max="999999.99" step="0.01" required label="Matrícula por reingreso (S/)"
                :value="number_format($politica->matricula_centimos / 100, 2, '.', '')" hint="Usa 0 para desactivar. Se suma después de aplicar descuentos." />
            <x-ui.input id="politica-matricula-dias" type="number" name="matricula_tras_dias" min="1" max="3650" label="Días sin contrato para cobrar matrícula"
                :value="$politica->matricula_tras_dias" hint="Debe superar la tolerancia. No se cobra en primera inscripción ni pases." />
            <x-ui.input id="politica-abono-minimo" type="number" name="abono_minimo_porcentaje" min="0" max="100" required label="Abono mínimo para ingresar (%)"
                :value="$politica->abono_minimo_porcentaje" hint="0 admite cualquier abono positivo. 100 exige el total." />
            <x-ui.input id="politica-plazo-saldo" type="number" name="plazo_saldo_dias" min="1" max="3650" label="Plazo para pagar el saldo (días)"
                :value="$politica->plazo_saldo_dias" hint="Vacío permite mantener saldo. Las pausas no aplazan el pago." />
            <div class="self-end pb-1"><x-ui.button type="submit">Guardar reglas</x-ui.button></div>
        </form>
    </section>
@endif
