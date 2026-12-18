<?php

namespace App\Http\Requests;

class InvitarPersonalRequest extends GuardarPersonalRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'nombre' => ['prohibited'],
            'contrasena' => ['prohibited'],
            'sede_ids' => ['prohibited'],
            'asignaciones' => ['required', 'array', 'list', 'min:1', 'max:50'],
        ];
    }
}
