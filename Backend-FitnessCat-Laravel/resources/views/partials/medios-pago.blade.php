<div class="space-y-3">
    <div class="flex items-center justify-between gap-2">
        <span class="text-body-bold font-body-bold text-default-font">Método de pago</span>
        <label class="inline-flex cursor-pointer items-center gap-2 text-caption font-body-bold text-subtext-color transition hover:text-default-font">
            <span>Dividir pago</span>
            <input type="checkbox" switch x-model="mixto" class="fc-switch">
        </label>
    </div>

    <div class="fc-collapse" :data-open="!mixto ? 'true' : 'false'" :inert="mixto">
        <div class="fc-collapse-inner">
            <fieldset :disabled="mixto" class="space-y-2.5 p-1">
                <legend class="sr-only">Seleccionar método de pago</legend>
                <div class="flex flex-wrap gap-1.5">
                    <template x-for="medio in metodos" :key="medio">
                        <label class="fc-choice-pill fc-choice-pill-sm active:scale-[0.98] motion-reduce:transition-none">
                            <input type="radio" name="metodo" :value="medio" x-model="metodoUnico" class="sr-only">
                            <span x-text="medio"></span>
                        </label>
                    </template>
                </div>

                <div class="fc-collapse" :data-open="metodoUnico !== 'Efectivo' ? 'true' : 'false'" :inert="metodoUnico === 'Efectivo'">
                    <div class="fc-collapse-inner">
                        <div class="p-1 pt-2.5">
                            <x-ui.input id="{{ ($prefijo ?? 'pago') }}-referencia" name="referencia" label="Referencia (opcional)" maxlength="100" placeholder="N.º de operación" autocorrect="off" autocapitalize="none" spellcheck="false" enterkeyhint="done" ::disabled="metodoUnico === 'Efectivo'" />
                        </div>
                    </div>
                </div>
            </fieldset>
        </div>
    </div>

    <div class="fc-collapse" :data-open="mixto ? 'true' : 'false'" :inert="!mixto">
        <div class="fc-collapse-inner">
            <fieldset :disabled="!mixto" class="space-y-2.5 p-1">
                <legend class="sr-only">Dividir pago en varios medios</legend>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button type="button"
                                @click="dividirEquitativo({{ $importe }})"
                                class="cursor-pointer rounded-pill bg-surface-low px-3 py-1 text-caption font-body-bold tabular-nums text-default-font transition hover:bg-surface-container active:scale-[0.98] motion-reduce:transition-none">
                            50 / 50
                        </button>
                        <button type="button"
                                x-show="diferencia({{ $importe }}) > 0"
                                @click="completarRestante({{ $importe }})"
                                class="cursor-pointer rounded-pill bg-surface-low px-3 py-1 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98] motion-reduce:transition-none">
                            Completar
                        </button>
                    </div>
                    <p aria-live="polite"
                       class="rounded-pill px-2.5 py-1 text-caption font-body-bold tabular-nums"
                       :class="aviso({{ $importe }}) ? 'bg-error-bg text-error-text' : 'bg-success-bg text-success-text'"
                       x-text="aviso({{ $importe }}) || 'Total cubierto'"></p>
                </div>

                <div class="overflow-hidden rounded-2xl bg-surface-low">
                    <template x-for="(parte, i) in partes" :key="i">
                        <div class="space-y-2 p-3">
                            <div class="flex items-center gap-2">
                                <select class="fc-select fc-control-sm min-w-0 flex-1 rounded-control-sm px-3 py-2 text-caption text-default-font outline-none" :aria-label="'Medio ' + (i + 1)" :name="'pagos[' + i + '][metodo]'" x-model="parte.medio">
                                    <template x-for="medio in metodos" :key="medio">
                                        <option :value="medio" :selected="medio === parte.medio" x-text="medio"></option>
                                    </template>
                                </select>
                                <input type="text" inputmode="decimal" enterkeyhint="done" required pattern="[0-9]{1,12}([.,][0-9]{1,2})?" placeholder="S/ 0.00"
                                       class="fc-control-sm w-28 rounded-control-sm px-2.5 py-2 text-right text-caption tabular-nums text-default-font outline-none" x-model="parte.monto" :aria-label="'Importe en soles de ' + parte.medio">
                                <input type="hidden" :name="'pagos[' + i + '][importe_centimos]'" :value="centimos(parte.monto)">
                                <button type="button" x-show="partes.length > 2" @click="partes.splice(i, 1)" aria-label="Quitar medio" class="inline-flex size-8 shrink-0 cursor-pointer items-center justify-center rounded-pill text-error-text transition hover:bg-error-bg active:scale-[0.96] motion-reduce:transition-none">×</button>
                            </div>
                            <input x-model="parte.referencia" x-show="parte.medio !== 'Efectivo'" :disabled="parte.medio === 'Efectivo'" :name="'pagos[' + i + '][referencia]'" maxlength="100"
                                   autocorrect="off" autocapitalize="none" spellcheck="false" enterkeyhint="done"
                                   :aria-label="'Referencia de ' + parte.medio" placeholder="N.º de operación (opcional)" class="fc-control-sm w-full rounded-control-sm px-3 py-2 text-caption text-default-font outline-none">
                        </div>
                    </template>
                </div>

                <div class="flex items-center justify-start pt-0.5">
                    <button type="button" x-show="partes.length < metodos.length" @click="agregar()" class="cursor-pointer rounded-pill bg-surface-low px-3 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98] motion-reduce:transition-none">+ Añadir medio</button>
                </div>
            </fieldset>
        </div>
    </div>
</div>
