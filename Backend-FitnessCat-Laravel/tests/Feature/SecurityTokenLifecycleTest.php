<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class SecurityTokenLifecycleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_cambiar_contrasena_revoca_otros_tokens_activos_y_conserva_el_actual(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Sofia Sesiones',
            'correo' => 'sofia.tokens@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'organizacion_nombre' => 'Gym Tokens',
            'organizacion_identificador' => 'gym-tokens-sec',
        ])->assertCreated();

        $tokenSesionA = $registro->json('token');

        $loginB = $this->postJson('/api/auth/login', [
            'correo' => 'sofia.tokens@fitnesscat.local',
            'contrasena' => 'Secreto123!',
        ])->assertOk();

        $tokenSesionB = $loginB->json('token');

        // Ambas sesiones son válidas antes del cambio de contraseña
        $this->withToken($tokenSesionB)->getJson('/api/auth/me')->assertOk();
        $this->app['auth']->forgetGuards();

        // Cambiar contraseña desde sesión A
        $this->withToken($tokenSesionA)
            ->postJson('/api/auth/perfil/cambiar-contrasena', [
                'contrasena_actual' => 'Secreto123!',
                'contrasena_nueva' => 'NuevaClave456!',
                'contrasena_nueva_confirmation' => 'NuevaClave456!',
            ])->assertOk();

        $this->app['auth']->forgetGuards();

        // La sesión actual (A) continúa funcionando
        $this->withToken($tokenSesionA)->getJson('/api/auth/me')->assertOk();
        $this->app['auth']->forgetGuards();

        // La sesión previa (B) debe haber sido revocada
        $this->withToken($tokenSesionB)->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_token_sanctum_expirado_es_rechazado(): void
    {
        $expiracionMinutos = config('sanctum.expiration');
        $this->assertIsInt($expiracionMinutos);
        $this->assertGreaterThan(0, $expiracionMinutos);

        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Mateo Expiracion',
            'correo' => 'mateo.expiracion@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'organizacion_nombre' => 'Gym Expiracion',
            'organizacion_identificador' => 'gym-expiracion-sec',
        ])->assertCreated();

        $token = $registro->json('token');

        $accessToken = PersonalAccessToken::findToken($token);
        $this->assertNotNull($accessToken);

        $accessToken->forceFill([
            'created_at' => now()->subMinutes($expiracionMinutos + 1),
        ])->save();

        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/auth/me')->assertStatus(401);
    }
}
