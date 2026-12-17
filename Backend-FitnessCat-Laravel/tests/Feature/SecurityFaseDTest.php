<?php

namespace Tests\Feature;

use App\Modules\Socios\Models\Socio;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityFaseDTest extends TestCase
{
    use DatabaseTransactions;

    public function test_paginacion_acota_resultados_a_maximo_10_por_pagina(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Paginacion',
            'correo' => 'dueno.pag@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Paginacion',
            'organizacion_identificador' => 'gym-pag-sec',
        ])->assertCreated();

        $token = $registro->json('token');
        $organizacionId = $registro->json('organizaciones.0.organizacion.id');

        for ($i = 1; $i <= 15; $i++) {
            Socio::create([
                'organizacion_id' => $organizacionId,
                'numero_socio' => sprintf('PAG-%03d', $i),
                'nombre_completo' => "Socio Paginado {$i}",
                'fecha_alta' => now()->toDateString(),
            ]);
        }

        // Por defecto devuelve máximo 10 elementos y metadatos de paginación
        $pagina1 = $this->withToken($token)->getJson('/api/socios')->assertOk();
        $pagina1->assertJsonPath('per_page', 10)
            ->assertJsonPath('total', 15)
            ->assertJsonPath('last_page', 2)
            ->assertJsonCount(10, 'data');

        // Página 2 devuelve los 5 restantes
        $this->withToken($token)->getJson('/api/socios?page=2')
            ->assertOk()
            ->assertJsonPath('current_page', 2)
            ->assertJsonCount(5, 'data');

        // Solicitar per_page=100 queda estrictamente acotado a 10
        $this->withToken($token)->getJson('/api/socios?per_page=100')
            ->assertOk()
            ->assertJsonPath('per_page', 10)
            ->assertJsonCount(10, 'data');

        // Valores menores a 1 quedan acotados a 1 y un valor dentro de rango (4) se respeta
        $this->withToken($token)->getJson('/api/socios?per_page=0')
            ->assertOk()
            ->assertJsonPath('per_page', 1)
            ->assertJsonCount(1, 'data');

        $this->withToken($token)->getJson('/api/socios?per_page=-5')
            ->assertOk()
            ->assertJsonPath('per_page', 1)
            ->assertJsonCount(1, 'data');

        $this->withToken($token)->getJson('/api/socios?per_page=4')
            ->assertOk()
            ->assertJsonPath('per_page', 4)
            ->assertJsonCount(4, 'data');
    }

    public function test_todos_los_endpoints_de_listado_devuelven_estructura_paginada_max_10(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Listados',
            'correo' => 'dueno.listados@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Listados',
            'organizacion_identificador' => 'gym-listados-sec',
        ])->assertCreated();

        $token = $registro->json('token');

        $endpoints = [
            '/api/sedes',
            '/api/areas',
            '/api/almacenes',
            '/api/puntos-venta',
            '/api/roles',
            '/api/categorias',
            '/api/socios',
            '/api/planes',
            '/api/membresias',
            '/api/accesos',
            '/api/productos',
            '/api/inventario/existencias',
            '/api/inventario/movimientos',
            '/api/caja/turnos',
            '/api/ventas',
            '/api/pagos',
            '/api/devoluciones',
            '/api/personal',
            '/api/suscripcion/contratos',
        ];

        foreach ($endpoints as $endpoint) {
            $this->withToken($token)
                ->getJson("{$endpoint}?per_page=50")
                ->assertOk()
                ->assertJsonPath('per_page', 10)
                ->assertJsonStructure([
                    'current_page',
                    'data',
                    'last_page',
                    'per_page',
                    'total',
                ]);
        }
    }
}
