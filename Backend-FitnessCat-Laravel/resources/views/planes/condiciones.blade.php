@php
    $tieneCondiciones = (bool) ($tarifa?->sesiones || $tarifa?->hora_inicio || $tarifa?->hora_fin);
    $prefijoId = $prefijo ?? 'plan';
@endphp
<div x-data="{ activo: @js($tieneCondiciones) }" class="space-y-3 rounded-2xl bg-surface-low px-4 py-3">
    <label class="flex cursor-pointer items-center justify-between gap-3">
        <span class="text-caption font-body-bold text-default-font">Restringir sesiones u horario</span>
        <input type="checkbox" switch x-model="activo" class="fc-switch">
    </label>

    <fieldset x-show="activo" :disabled="!activo" x-cloak class="space-y-3 border-t border-solid border-surface-high pt-3">
        <legend class="sr-only">Condiciones de acceso</legend>
        <x-ui.input id="{{ $prefijoId }}-sesiones" name="sesiones" label="Sesiones por periodo" type="number" min="1" max="100000" :value="$tarifa?->sesiones" placeholder="Sin límite" />
        <div class="grid grid-cols-2 gap-3">
            <x-ui.input id="{{ $prefijoId }}-hora-inicio" name="hora_inicio" label="Ingreso desde" type="time" :value="substr($tarifa?->hora_inicio ?? '',0,5)" />
            <x-ui.input id="{{ $prefijoId }}-hora-fin" name="hora_fin" label="Antes de" type="time" :value="substr($tarifa?->hora_fin ?? '',0,5)" />
        </div>
        <p class="text-caption text-subtext-color">Hora de Lima. Vacío permite ingreso todo el día.</p>
    </fieldset>
</div>
