<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityHardeningBaseTest extends TestCase
{
    use DatabaseTransactions;

    public function test_respuestas_api_incluyen_cabeceras_de_seguridad_http(): void
    {
        $ok = $this->getJson('/api/ofertas-comerciales')->assertOk();

        $ok->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeader('Pragma', 'no-cache');
        $this->assertStringContainsString('no-store', (string) $ok->headers->get('Cache-Control'));

        // También deben aplicarse en respuestas de error (401)
        $noAuth = $this->getJson('/api/auth/me')->assertStatus(401);
        $noAuth->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_ruta_logo_rechaza_payloads_inseguros_y_acepta_rutas_seguras(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Logo',
            'correo' => 'logo.sec@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Logo',
            'organizacion_identificador' => 'gym-logo-sec',
        ])->assertCreated();

        $token = $registro->json('token');

        $rutasInvalidas = [
            'javascript:alert(1)',
            'data:image/svg+xml,<svg onload=alert(1)>',
            'http://cdn.fitnesscat.com/logo.png',
            '//evil.example/logo.png',
            '/storage/../../.env',
            'https://127.0.0.1/logo.png',
            'https://169.254.169.254/latest/meta-data/',
            'https://localhost:8080/logo.png',
            'https://user:pass@cdn.fitnesscat.com/logo.png',
        ];

        foreach ($rutasInvalidas as $rutaInvalida) {
            $this->withToken($token)
                ->putJson('/api/organizacion', ['ruta_logo' => $rutaInvalida])
                ->assertStatus(422);
        }

        $rutasValidas = [
            '/storage/logos/gym-logo.png',
            'logos/gym_logo_2.webp',
            'https://cdn.fitnesscat.com/logos/gym.png',
            null,
        ];

        foreach ($rutasValidas as $rutaValida) {
            $this->withToken($token)
                ->putJson('/api/organizacion', ['ruta_logo' => $rutaValida])
                ->assertOk()
                ->assertJsonPath('ruta_logo', $rutaValida);
        }
    }

    public function test_politica_de_contrasenas_rechaza_claves_debiles_en_registro(): void
    {
        $clavesInvalidas = [
            '12345678',             // sin letras ni símbolos
            'password',             // sin mayúsculas, números ni símbolos
            'Password1',            // sin símbolo
            'password1!',           // sin mayúscula
            str_repeat('Aa1!', 33), // 132 caracteres (> max:128)
        ];

        foreach ($clavesInvalidas as $idx => $claveInvalida) {
            $this->postJson('/api/auth/register-organizacion', [
                'nombre' => 'Prueba Clave',
                'correo' => "clave.debil.{$idx}@fitnesscat.local",
                'contrasena' => $claveInvalida,
                'organizacion_nombre' => 'Gym Clave',
                'organizacion_identificador' => "gym-clave-{$idx}",
            ])->assertStatus(422)
                ->assertJsonValidationErrors(['contrasena']);
        }
    }

    public function test_politica_de_contrasenas_rechaza_claves_debiles_en_cambio_y_alta_de_personal(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Prueba Clave Fuerte',
            'correo' => 'clave.fuerte@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Clave Fuerte',
            'organizacion_identificador' => 'gym-clave-fuerte',
        ])->assertCreated();

        $token = $registro->json('token');
        $sedeId = $registro->json('organizaciones.0.sedes.0.id');

        $this->withToken($token)
            ->postJson('/api/auth/perfil/cambiar-contrasena', [
                'contrasena_actual' => 'ClaveSegura9!',
                'contrasena_nueva' => 'soloMinusculas1',
                'contrasena_nueva_confirmation' => 'soloMinusculas1',
            ])->assertStatus(422)
            ->assertJsonValidationErrors(['contrasena_nueva']);

        $roles = collect($this->withToken($token)->getJson('/api/roles')->assertOk()->json('data'));
        $rolRecep = $roles->firstWhere('nombre', 'Recepcionista');

        $this->withToken($token)
            ->postJson('/api/personal', [
                'nombre' => 'Operador Debil',
                'correo' => 'op.debil@fitnesscat.local',
                'contrasena' => '12345678',
                'asignaciones' => [
                    ['rol_id' => $rolRecep['id'], 'sede_id' => $sedeId],
                ],
            ])->assertStatus(422)
            ->assertJsonValidationErrors(['contrasena']);
    }
}
