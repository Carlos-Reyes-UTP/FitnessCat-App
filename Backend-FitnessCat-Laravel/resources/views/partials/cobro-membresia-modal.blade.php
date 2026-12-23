@props([
    'turnosAbiertos' => collect(),
])

@if ($turnosAbiertos->isNotEmpty())
    @funcion('pagos')
        @permiso('membresias.cobrar')
            <div class="rounded-2xl border border-solid border-surface-high bg-surface-low p-3.5 space-y-3">
                <label class="flex cursor-pointer items-center justify-between gap-3">
                    <div>
                        <p class="text-body-bold font-body-bold text-default-font">Cobrar ahora</p>
                        <p class="text-[11px] text-subtext-color">Registra el pago en el mismo paso sin salir de esta pantalla.</p>
                    </div>
                    <input type="checkbox"
                           name="cobrar_ahora"
                           value="1"
                           x-model="cobrarAhora"
                           class="h-4 w-4 rounded border-surface-high accent-brand-primary cursor-pointer">
                </label>

                <div x-show="cobrarAhora" x-cloak class="space-y-3 border-t border-solid border-surface-high pt-3">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-caption font-caption text-subtext-color">Turno de caja</label>
                            <select name="turno_caja_id"
                                    x-model="turnoCajaId"
                                    :required="cobrarAhora"
                                    class="fc-select rounded-control w-full px-3.5 py-2.5 text-body font-body text-default-font outline-none">
                                <template x-for="t in turnosSede" :key="t.id">
                                    <option :value="String(t.id)" x-text="t.label"></option>
                                </template>
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-caption font-caption text-subtext-color">Método de pago</label>
                            <select name="metodo_pago"
                                    x-model="metodoPago"
                                    :required="cobrarAhora"
                                    class="fc-select rounded-control w-full px-3.5 py-2.5 text-body font-body text-default-font outline-none">
                                <option value="Efectivo">Efectivo</option>
                                <option value="Yape">Yape</option>
                                <option value="Plin">Plin</option>
                                <option value="Tarjeta">Tarjeta</option>
                                <option value="Transferencia">Transferencia</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-caption font-caption text-subtext-color">Abono (S/)</label>
                            <input type="number"
                                   name="monto_abono"
                                   step="0.01"
                                   min="0.01"
                                   x-model="montoAbono"
                                   :placeholder="precioTotalCentimos > 0 ? (precioTotalCentimos / 100).toFixed(2) + ' (total)' : '0.00'"
                                   class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3.5 py-2.5 text-body font-body text-default-font tabular-nums outline-none focus:border-brand-primary">
                            <p class="mt-1 text-[11px] text-subtext-color">Déjalo vacío para cobrar el total del plan.</p>
                            <p x-show="avisoAbono" x-text="avisoAbono" class="mt-1 text-[11px] text-error-text"></p>
                        </div>

                        <div>
                            <label class="mb-1 block text-caption font-caption text-subtext-color">Referencia (opcional)</label>
                            <input type="text"
                                   name="referencia_pago"
                                   maxlength="100"
                                   x-model="referenciaPago"
                                   placeholder="N.º operación o voucher"
                                   class="block w-full rounded-control border border-solid border-surface-high bg-surface-lowest px-3.5 py-2.5 text-body font-body text-default-font outline-none focus:border-brand-primary">
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-control bg-surface-container px-3 py-2 text-caption font-caption">
                        <span class="text-subtext-color">Total: <strong class="text-default-font tabular-nums" x-text="fmt(precioTotalCentimos)"></strong></span>
                        <span class="text-subtext-color">Abono: <strong class="text-default-font tabular-nums" x-text="fmt(abonoCentimos)"></strong></span>
                        <span :class="saldoRestanteCentimos > 0 ? 'text-alert-text' : 'text-success-text'">
                            Saldo restante: <strong class="tabular-nums" x-text="fmt(saldoRestanteCentimos)"></strong>
                        </span>
                    </div>
                </div>
            </div>
        @endpermiso
    @endfuncion
@endif
