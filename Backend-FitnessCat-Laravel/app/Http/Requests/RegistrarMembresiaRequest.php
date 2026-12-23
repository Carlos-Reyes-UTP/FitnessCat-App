<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarMembresiaRequest extends FormRequest
{
    public function rules(): array
    {
        $existe = fn ($tabla) => Rule::exists($tabla, 'id')->where('organizacion_id', $this->attributes->get('organizacion_actual_id'));

        return [
            'sede_id' => ['required', 'integer', $existe('sedes')],
            'socio_id' => ['required', 'integer', $existe('socios')],
            'plan_id' => ['required', 'integer', $existe('planes')],
            'es_prueba' => ['sometimes', 'boolean'],
            'documento_prueba' => [Rule::excludeIf(! $this->boolean('es_prueba')), 'required', 'string', 'regex:/^[a-zA-Z0-9]{5,20}$/'],
            'promocion_id' => ['nullable', 'integer', $existe('promociones')],
            'cambio_desde_id' => ['nullable', 'integer', $existe('membresias')],
            'fecha_inicio' => ['nullable', 'date_format:Y-m-d'],
            'precio_centimos' => ['nullable', 'integer', 'min:0'],
            'periodos' => ['nullable', 'integer', 'min:1', 'max:36'],
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
            'volver' => ['nullable', 'string', 'max:40'],
            'sede_ids' => ['nullable', 'array', 'min:1'],
            'sede_ids.*' => ['required', 'integer', $existe('sedes')],
            'cobrar_ahora' => ['nullable', 'boolean'],
            'turno_caja_id' => ['nullable', 'required_if:cobrar_ahora,1,true', 'integer', $existe('turnos_caja')],
            'metodo_pago' => ['nullable', 'required_if:cobrar_ahora,1,true', 'string', 'max:40'],
            'monto_abono' => ['nullable', 'numeric', 'min:0.01'],
            'importe_centimos' => ['nullable', 'integer', 'min:1'],
            'referencia_pago' => ['nullable', 'string', 'max:100'],
        ];
    }
}
