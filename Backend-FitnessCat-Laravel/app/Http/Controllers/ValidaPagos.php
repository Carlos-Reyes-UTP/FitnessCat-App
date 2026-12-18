<?php

namespace App\Http\Controllers;

trait ValidaPagos
{
    /** @return array<string, list<string>> */
    private function reglasPagos(bool $ventaApi = false): array
    {
        return [
            'pagos' => ['sometimes', 'array', 'list', 'min:2', 'max:10', $ventaApi ? 'prohibits:pago' : 'prohibits:metodo,referencia'],
            'pagos.*' => ['required', 'array:metodo,importe_centimos,referencia'],
            'pagos.*.metodo' => ['required', 'string', 'max:50', 'distinct:ignore_case'],
            'pagos.*.importe_centimos' => ['required', 'integer', 'min:1', 'regex:/^[0-9]+$/'],
            'pagos.*.referencia' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, list<string>> */
    private function reglasDevolucion(): array
    {
        return [
            'importe_centimos' => ['sometimes', 'required', 'integer', 'min:1', 'regex:/^[0-9]+$/'],
            'metodo' => ['sometimes', 'required', 'string', 'max:50'],
            'referencia' => ['nullable', 'string', 'max:100'],
        ];
    }
}
