<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class Fase1AuthOrganizacionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_flujo_completo_registro_login_organizacion_sede_y_personal(): void
    {
        // 1. Registro inicial de organización + propietario + sede
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Carlos Propietario',
            'correo' => 'carlos.test@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'organizacion_nombre' => 'Gym Prueba',
            'organizacion_identificador' => 'gym-prueba',
            'moneda' => 'PEN',
            'sede_nombre' => 'Sede Central',
            'sede_codigo' => 'CEN',
            'zona_horaria' => 'America/Lima',
        ]);

        $registro->assertCreated()
            ->assertJsonStructure([
                'token',
                'token_type',
                'usuario' => ['id', 'nombre', 'correo'],
                'organizaciones' => [['personal_id', 'rol', 'organizacion', 'sedes']],
            ]);

        $tokenPropietario = $registro->json('token');
        $sedeId = $registro->json('organizaciones.0.sedes.0.id');

        // 2. Login con credenciales válidas y con clave incorrecta
        $this->postJson('/api/auth/login', [
            'correo' => 'carlos.test@fitnesscat.local',
            'contrasena' => 'incorrecta',
        ])->assertStatus(401);

        $this->postJson('/api/auth/login', [
            'correo' => 'carlos.test@fitnesscat.local',
            'contrasena' => 'Secreto123!',
        ])->assertOk()->assertJsonPath('usuario.correo', 'carlos.test@fitnesscat.local');

        // 3. Consultar /me, actualizar perfil y cambiar contraseña
        $this->withToken($tokenPropietario)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('organizaciones.0.rol', 'propietario');

        $this->withToken($tokenPropietario)
            ->putJson('/api/auth/perfil', ['nombre' => 'Carlos Actualizado'])
            ->assertOk()
            ->assertJsonPath('usuario.nombre', 'Carlos Actualizado');

        $this->withToken($tokenPropietario)
            ->postJson('/api/auth/perfil/cambiar-contrasena', [
                'contrasena_actual' => 'Secreto123!',
                'contrasena_nueva' => 'NuevaClave123!',
                'contrasena_nueva_confirmation' => 'NuevaClave123!',
            ])->assertOk();

        // 4. Organización y Sedes
        $this->withToken($tokenPropietario)
            ->getJson('/api/organizacion')
            ->assertOk()
            ->assertJsonPath('identificador', 'gym-prueba');

        $this->withToken($tokenPropietario)
            ->putJson('/api/organizacion', ['nombre' => 'Gym Prueba Pro'])
            ->assertOk()
            ->assertJsonPath('nombre', 'Gym Prueba Pro');

        $nuevaSede = $this->withToken($tokenPropietario)
            ->postJson('/api/sedes', [
                'codigo' => 'NOR',
                'nombre' => 'Sede Norte',
                'zona_horaria' => 'America/Lima',
            ])
            ->assertCreated();

        $sedeNorteId = $nuevaSede->json('id');

        // 5. Crear personal operador y verificar permisos por rol
        $creacionOperador = $this->withToken($tokenPropietario)
            ->postJson('/api/personal', [
                'nombre' => 'María Operadora',
                'correo' => 'maria.operadora@fitnesscat.local',
                'contrasena' => 'Operador123!',
                'rol' => 'operador',
                'sede_ids' => [$sedeId, $sedeNorteId],
            ])
            ->assertCreated()
            ->assertJsonPath('rol', 'operador');

        $operadorPersonalId = $creacionOperador->json('id');

        $loginOperador = $this->postJson('/api/auth/login', [
            'correo' => 'maria.operadora@fitnesscat.local',
            'contrasena' => 'Operador123!',
        ])->assertOk();

        $tokenOperador = $loginOperador->json('token');

        $this->app['auth']->forgetGuards();

        // Operador puede leer organización/sedes, pero NO puede crear sedes
        $this->withToken($tokenOperador)->getJson('/api/sedes')->assertOk();
        $this->withToken($tokenOperador)->postJson('/api/sedes', [
            'codigo' => 'SUR',
            'nombre' => 'Sede Sur',
            'zona_horaria' => 'America/Lima',
        ])->assertStatus(403);

        $this->app['auth']->forgetGuards();

        // 6. Desactivar operador y verificar bloqueo de login
        $this->withToken($tokenPropietario)
            ->patchJson("/api/personal/{$operadorPersonalId}/estado", ['activo' => false])
            ->assertOk();

        $this->postJson('/api/auth/login', [
            'correo' => 'maria.operadora@fitnesscat.local',
            'contrasena' => 'Operador123!',
        ])->assertStatus(403);

        // 7. Logout
        $this->withToken($tokenPropietario)
            ->postJson('/api/auth/logout')
            ->assertOk();
    }
}
