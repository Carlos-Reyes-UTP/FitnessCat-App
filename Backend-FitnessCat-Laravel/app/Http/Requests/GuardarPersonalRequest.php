<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class GuardarPersonalRequest extends FormRequest
{
    private bool $formularioAnterior = false;

    protected function prepareForValidation(): void
    {
        if ($this->is('api/*') || $this->has('asignaciones') || ! $this->has('rol_id')) {
            return;
        }

        $this->formularioAnterior = true;
        $sedes = $this->filled('sede_rol_id') ? [$this->input('sede_rol_id')] : (array) $this->input('sede_ids');
        $this->merge(['asignaciones' => array_map(fn ($sede) => [
            'rol_id' => $this->input('rol_id'), 'sede_id' => $sede, 'area_id' => $this->input('area_id'),
        ], $sedes ?: [null])]);
    }

    public function formularioAnterior(): bool
    {
        return $this->formularioAnterior;
    }

    public function rules(): array
    {
        $org = $this->attributes->get('organizacion_actual_id');
        $existe = static fn (string $tabla) => Rule::exists($tabla, 'id')->where('organizacion_id', $org);
        $alta = $this->isMethod('post');

        return [
            ...($alta ? [
                'nombre' => ['required', 'string', 'max:255'],
                'correo' => ['required', 'email', 'max:255'],
                'contrasena' => ['nullable', 'string', 'max:128', Password::defaults()],
            ] : []),
            'sede_ids' => ['nullable', 'array'],
            'sede_ids.*' => ['integer', $existe('sedes')],
            'asignaciones' => [...(! $alta && $this->is('api/*') ? ['sometimes'] : []), 'required', 'array', 'min:1'],
            'asignaciones.*' => ['array:rol_id,sede_id,area_id'],
            'asignaciones.*.rol_id' => ['required', 'integer', $existe('roles')],
            'asignaciones.*.sede_id' => ['nullable', 'integer', $existe('sedes')],
            'asignaciones.*.area_id' => ['nullable', 'integer', $existe('areas')],
        ];
    }
}
