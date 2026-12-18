<div class="space-y-3">
    <label class="flex cursor-pointer items-center gap-2 text-body-bold text-default-font">
        <input type="checkbox" x-model="mixto" class="size-4"> Dividir pago
    </label>
    <fieldset :disabled="mixto" x-show="!mixto" class="space-y-2">
        <x-ui.select name="metodo" label="Método de pago" value="Efectivo" required>
            <template x-for="medio in metodos" :key="medio">
                <option :value="medio" :selected="medio === 'Efectivo'" x-text="medio"></option>
            </template>
        </x-ui.select>
        <x-ui.input name="referencia" label="Referencia (opcional)" maxlength="100" placeholder="N.º de operación" />
    </fieldset>
    <fieldset x-cloak x-show="mixto" :disabled="!mixto" class="space-y-3">
        <template x-for="(parte, i) in partes" :key="i">
            <div class="space-y-2 rounded-2xl bg-surface-low p-3">
                <div class="flex items-center gap-2">
                    <select class="fc-select min-w-0 flex-1 rounded-xl bg-surface-lowest p-2 text-caption" :aria-label="'Medio ' + (i+1)" :name="'pagos['+i+'][metodo]'" x-model="parte.medio">
                        <template x-for="medio in metodos" :key="medio">
                            <option :value="medio" :selected="medio === parte.medio" x-text="medio"></option>
                        </template>
                    </select>
                    <input type="text" inputmode="decimal" required pattern="[0-9]{1,12}([.,][0-9]{1,2})?" placeholder="S/ 0.00"
                           class="w-24 rounded-xl bg-surface-lowest p-2 text-right text-caption tabular-nums" x-model="parte.monto" :aria-label="'Importe en soles de ' + parte.medio">
                    <input type="hidden" :name="'pagos['+i+'][importe_centimos]'" :value="centimos(parte.monto)">
                    <button type="button" x-show="partes.length > 2" @click="partes.splice(i,1)" aria-label="Quitar medio" class="px-1 text-error-text">×</button>
                </div>
                <input x-model="parte.referencia" x-show="parte.medio !== 'Efectivo'" :disabled="parte.medio === 'Efectivo'" :name="'pagos['+i+'][referencia]'" maxlength="100"
                       :aria-label="'Referencia de ' + parte.medio" placeholder="N.º de operación (opcional)" class="w-full rounded-xl bg-surface-lowest p-2 text-caption">
            </div>
        </template>
        <button type="button" x-show="partes.length < metodos.length" @click="agregar()" class="text-caption font-body-bold text-brand-primary">+ Añadir medio</button>
        <p aria-live="polite" class="text-caption font-body-bold" :class="aviso({{ $importe }}) ? 'text-error-text' : 'text-default-font'" x-text="aviso({{ $importe }}) || 'Total cubierto'"></p>
    </fieldset>
</div>
