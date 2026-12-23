<?php

namespace App\Http\Requests\Inventario;

use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\MovimientoInventario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RegistrarMovimientoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $organizacionId = $this->organizacionId();

        if (! $this->filled('sede_id') && $this->filled('almacen_id') && $organizacionId > 0) {
            $almacen = Almacen::where('organizacion_id', $organizacionId)->find($this->integer('almacen_id'));
            if ($almacen) {
                $this->merge(['sede_id' => (int) $almacen->sede_id]);
            }
        }

        if (! $this->filled('variacion') && $this->filled('cantidad')) {
            $cantidad = (int) $this->input('cantidad');
            if ($cantidad <= 0) {
                $this->merge(['variacion' => 0]);

                return;
            }

            $tipo = (string) $this->input('tipo');
            $variacion = match ($tipo) {
                'merma','consumo','cortesia','vencimiento','dano','perdida' => -$cantidad,
                'ajuste' => $this->input('sentido', 'entrada') === 'salida' ? -$cantidad : $cantidad,
                default => $cantidad,
            };

            $this->merge(['variacion' => $variacion]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $organizacionId = $this->organizacionId();

        return [
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'almacen_id' => ['nullable', 'integer', Rule::exists('almacenes', 'id')->where('organizacion_id', $organizacionId)],
            'producto_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('organizacion_id', $organizacionId)],
            'tipo' => ['required', Rule::in(MovimientoInventario::TIPOS_MANUALES)],
            'variacion' => ['required', 'integer', 'not_in:0'],
            'cantidad' => ['nullable', 'integer', 'min:1'],
            'sentido' => ['nullable', Rule::in(['entrada', 'salida'])],
            'minimo' => ['nullable', 'integer', 'min:0'],
            'fecha_vencimiento' => ['nullable', 'date'],
            'nota' => ['nullable', 'string', 'max:500'],
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
            'volver' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('tipo') === 'ajuste' && trim((string) $this->input('nota', '')) === '') {
                $validator->errors()->add('nota', 'La nota es obligatoria para movimientos de ajuste.');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sede_id.required' => 'Debes seleccionar una sede o un almacén válido.',
            'producto_id.required' => 'Debes seleccionar un producto.',
            'tipo.required' => 'Debes seleccionar el tipo de movimiento.',
            'tipo.in' => 'El tipo de movimiento no es válido.',
            'variacion.required' => 'Indica la cantidad del movimiento.',
            'variacion.not_in' => 'La variación no puede ser cero.',
            'cantidad.min' => 'La cantidad debe ser al menos 1 unidad.',
            'minimo.min' => 'El stock mínimo no puede ser negativo.',
        ];
    }

    private function organizacionId(): int
    {
        return (int) ($this->attributes->get('organizacion_actual_id') ?? request()->attributes->get('organizacion_actual_id'));
    }
}
