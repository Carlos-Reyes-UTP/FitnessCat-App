<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityAuthRateLimitTest extends TestCase
{
    use DatabaseTransactions;

    public function test_login_bloquea_fuerza_bruta_por_correo_e_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', [
                'correo' => 'victima@fitnesscat.local',
                'contrasena' => 'Incorrecta123!',
            ])->assertStatus(401);
        }

        // El sexto intento (incluso con mayúsculas/espacios) debe ser bloqueado con 429
        $this->postJson('/api/auth/login', [
            'correo' => '  VICTIMA@fitnesscat.local ',
            'contrasena' => 'Incorrecta123!',
        ])->assertStatus(429);

        // Otro correo distinto desde la misma IP no queda bloqueado por el límite por cuenta
        $this->postJson('/api/auth/login', [
            'correo' => 'otro@fitnesscat.local',
            'contrasena' => 'Incorrecta123!',
        ])->assertStatus(401);
    }

    public function test_login_maneja_correo_no_string_sin_error_500(): void
    {
        $this->postJson('/api/auth/login', [
            'correo' => ['malicioso@fitnesscat.local'],
            'contrasena' => 'Clave123!',
        ])->assertStatus(422);
    }

    public function test_register_organizacion_bloquea_solicitudes_excesivas(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/register-organizacion', [
                'nombre' => 'Test',
                'correo' => 'invalido',
            ])->assertStatus(422);
        }

        $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Test',
            'correo' => 'invalido',
        ])->assertStatus(429);
    }

    public function test_cambiar_contrasena_bloquea_intentos_repetidos(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Usuario Limite',
            'correo' => 'limite.clave@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'organizacion_nombre' => 'Gym Limite',
            'organizacion_identificador' => 'gym-limite-sec',
        ])->assertCreated();

        $token = $registro->json('token');

        for ($i = 0; $i < 5; $i++) {
            $this->withToken($token)
                ->postJson('/api/auth/perfil/cambiar-contrasena', [
                    'contrasena_actual' => 'ClaveErronea123!',
                    'contrasena_nueva' => 'NuevaClave123!',
                    'contrasena_nueva_confirmation' => 'NuevaClave123!',
                ])->assertStatus(422);
        }

        $this->withToken($token)
            ->postJson('/api/auth/perfil/cambiar-contrasena', [
                'contrasena_actual' => 'ClaveErronea123!',
                'contrasena_nueva' => 'NuevaClave123!',
                'contrasena_nueva_confirmation' => 'NuevaClave123!',
            ])->assertStatus(429);
    }
}
