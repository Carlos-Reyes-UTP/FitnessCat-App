<fieldset class="space-y-3 rounded-card bg-surface-low p-4">
    <legend class="font-body-bold">Condiciones de acceso</legend>
    <x-ui.input name="sesiones" label="Sesiones por periodo" type="number" min="1" max="100000" :value="$tarifa?->sesiones" placeholder="Sin límite" />
    <div class="grid grid-cols-2 gap-3">
        <x-ui.input name="hora_inicio" label="Ingreso desde" type="time" :value="substr($tarifa?->hora_inicio ?? '',0,5)" />
        <x-ui.input name="hora_fin" label="Antes de" type="time" :value="substr($tarifa?->hora_fin ?? '',0,5)" />
    </div>
    <p class="text-caption text-subtext-color">Horario de Lima. Deja ambas horas vacías para permitir el ingreso todo el día.</p>
</fieldset>
