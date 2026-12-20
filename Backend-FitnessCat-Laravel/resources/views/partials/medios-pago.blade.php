<div class="space-y-3">
    <label class="flex cursor-pointer items-center justify-between gap-2 rounded-2xl border border-solid border-surface-high bg-surface-low px-3.5 py-2.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container">
        <span>Dividir pago</span>
        <input type="checkbox" x-model="mixto" class="size-4 accent-brand-primary">
    </label>
    <fieldset :disabled="mixto" x-show="!mixto" class="space-y-2.5">
        <x-ui.select name="metodo" label="Método de pago" value="Efectivo" required>
            <template x-for="medio in metodos" :key="medio">
                <option :value="medio" :selected="medio === 'Efectivo'" x-text="medio"></option>
            </template>
        </x-ui.select>
        <x-ui.input name="referencia" label="Referencia (opcional)" maxlength="100" placeholder="N.º de operación" />
    </fieldset>
    <fieldset x-cloak x-show="mixto" :disabled="!mixto" class="space-y-2.5">
        <template x-for="(parte, i) in partes" :key="i">
            <div class="space-y-2 rounded-2xl border border-solid border-surface-high bg-surface-low p-3">
                <div class="flex items-center gap-2">
                    <select class="fc-select min-w-0 flex-1 rounded-xl border border-solid border-surface-high bg-surface-lowest px-3 py-2 text-caption text-default-font outline-none transition" :aria-label="'Medio ' + (i + 1)" :name="'pagos[' + i + '][metodo]'" x-model="parte.medio">
                        <template x-for="medio in metodos" :key="medio">
                            <option :value="medio" :selected="medio === parte.medio" x-text="medio"></option>
                        </template>
                    </select>
                    <input type="text" inputmode="decimal" required pattern="[0-9]{1,12}([.,][0-9]{1,2})?" placeholder="S/ 0.00"
                           class="w-28 rounded-xl border border-solid border-surface-high bg-surface-lowest px-2.5 py-2 text-right text-caption tabular-nums text-default-font outline-none transition" x-model="parte.monto" :aria-label="'Importe en soles de ' + parte.medio">
                    <input type="hidden" :name="'pagos[' + i + '][importe_centimos]'" :value="centimos(parte.monto)">
                    <button type="button" x-show="partes.length > 2" @click="partes.splice(i, 1)" aria-label="Quitar medio" class="inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-pill text-error-text transition hover:bg-error-bg">×</button>
                </div>
                <input x-model="parte.referencia" x-show="parte.medio !== 'Efectivo'" :disabled="parte.medio === 'Efectivo'" :name="'pagos[' + i + '][referencia]'" maxlength="100"
                       :aria-label="'Referencia de ' + parte.medio" placeholder="N.º de operación (opcional)" class="w-full rounded-xl border border-solid border-surface-high bg-surface-lowest px-3 py-2 text-caption text-default-font outline-none transition">
            </div>
        </template>
        <div class="flex flex-wrap items-center justify-between gap-2 pt-0.5">
            <button type="button" x-show="partes.length < metodos.length" @click="agregar()" class="cursor-pointer rounded-pill bg-surface-low px-3 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container">+ Añadir medio</button>
            <p aria-live="polite" class="ml-auto rounded-pill px-2.5 py-1 text-caption font-body-bold" :class="aviso({{ $importe }}) ? 'bg-error-bg text-error-text' : 'bg-success-bg text-success-text'" x-text="aviso({{ $importe }}) || 'Total cubierto'"></p>
        </div>
    </fieldset>
</div>
