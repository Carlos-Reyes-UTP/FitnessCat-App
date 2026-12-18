@php
    $filas = $miembro?->asignacionesRoles->map(fn ($a) => [
        'rol' => (string) $a->rol_id, 'sede' => (string) $a->sede_id, 'area' => (string) $a->area_id,
    ])->values()->all() ?: [['rol' => '', 'sede' => (string) $sedes->first()?->id, 'area' => '']];
    $extras = $miembro ? array_diff($miembro->sedes->modelKeys(), $miembro->asignacionesRoles->pluck('sede_id')->all()) : [];
    $campo = 'mt-1 w-full rounded-lg border border-neutral-border bg-surface-lowest px-3 py-2 text-body text-default-font';
@endphp
<fieldset class="space-y-3" x-data="{
    filas: @js($filas).map((fila, clave) => ({ ...fila, clave })),
    siguiente: {{ count($filas) }},
    agregar() { this.filas.push({ clave: this.siguiente++, rol: '', sede: @js((string) $sedes->first()?->id), area: '' }) }
}">
    <legend class="text-body-bold font-body-bold text-default-font">Roles y permisos</legend>
    <p class="text-caption text-subtext-color">Los permisos se suman en cada sede o área elegida. Un rol global aplica en todas las sedes.</p>
    @foreach ($extras as $extra)
        <input type="hidden" name="sede_ids[]" value="{{ $extra }}">
    @endforeach
    <template x-for="(fila, i) in filas" :key="fila.clave">
        <div class="space-y-2 rounded-card bg-surface-low p-3 text-caption">
            <div class="flex justify-between">
                <strong x-text="'Rol ' + (i + 1)"></strong>
                <button type="button" x-show="filas.length > 1" @click="filas.splice(i, 1)">Quitar rol</button>
            </div>
            <label class="block">Rol
                <select class="{{ $campo }}" required x-model="fila.rol" :name="'asignaciones[' + i + '][rol_id]'">
                    <option value="">Selecciona un rol</option>
                    @foreach ($roles as $rol)
                        <option value="{{ $rol->id }}">{{ $rol->nombre }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block">Sede
                <select class="{{ $campo }}" x-model="fila.sede" @change="fila.area = ''" :name="'asignaciones[' + i + '][sede_id]'">
                    @if ($permiteGlobal)
                        <option value="">Global · Todas las sedes</option>
                    @endif
                    @foreach ($sedes as $sede)
                        <option value="{{ $sede->id }}">{{ $sede->nombre }}</option>
                    @endforeach
                </select>
            </label>
            @if ($incluyeAreas && $areas->isNotEmpty())
                <label class="block" x-show="fila.sede">Área
                    <select class="{{ $campo }}" x-model="fila.area" :name="'asignaciones[' + i + '][area_id]'">
                        <option value="">Toda la sede</option>
                        @foreach ($areas as $area)
                            <option value="{{ $area->id }}" :disabled="fila.sede !== '{{ $area->sede_id }}'" x-show="fila.sede === '{{ $area->sede_id }}'">{{ $area->nombre }}</option>
                        @endforeach
                    </select>
                </label>
            @else
                <input type="hidden" :name="'asignaciones[' + i + '][area_id]'" :value="fila.area">
            @endif
        </div>
    </template>
    <button class="text-body-bold font-body-bold text-brand-primary" type="button" @click="agregar()">+ Agregar rol</button>
</fieldset>
