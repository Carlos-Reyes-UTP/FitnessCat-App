<?php

namespace Tests\Feature;

use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Organizacion\Models\Organizacion;

trait RegistraGymUi
{
    private function registrarPropietario(string $sufijo = 'f4'): Organizacion
    {
        $oferta = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'profesional')->firstOrFail();

        $this->registrarWebVerificado([
            'nombre' => "Owner {$sufijo}",
            'correo' => "owner.{$sufijo}@fitnesscat.local",
            'contrasena' => 'Secreto123!',
            'contrasena_confirmation' => 'Secreto123!',
            'organizacion_nombre' => "Gym {$sufijo}",
            'organizacion_identificador' => "gym-{$sufijo}",
            'sede_nombre' => 'Sede Centro',
            'sede_codigo' => 'CEN',
            'oferta_id' => $oferta->id,
        ])->assertRedirect('/dashboard');

        return Organizacion::where('identificador', "gym-{$sufijo}")->firstOrFail();
    }
}
