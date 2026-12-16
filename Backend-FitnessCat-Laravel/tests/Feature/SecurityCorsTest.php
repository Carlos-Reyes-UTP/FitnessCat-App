<?php

namespace Tests\Feature;

use Tests\TestCase;

class SecurityCorsTest extends TestCase
{
    public function test_config_cors_no_permite_wildcard_y_usa_origen_configurado(): void
    {
        $allowedOrigins = config('cors.allowed_origins');

        $this->assertIsArray($allowedOrigins);
        $this->assertNotEmpty($allowedOrigins);
        $this->assertNotContains('*', $allowedOrigins);
        $this->assertContains('http://localhost:5173', $allowedOrigins);
    }

    public function test_cors_permite_origen_autorizado_y_rechaza_origen_no_autorizado(): void
    {
        $permitido = $this->withHeaders([
            'Origin' => 'http://localhost:5173',
        ])->getJson('/api/ofertas-comerciales');

        $permitido->assertOk();
        $this->assertSame('http://localhost:5173', $permitido->headers->get('Access-Control-Allow-Origin'));

        $bloqueado = $this->withHeaders([
            'Origin' => 'https://atacante.example',
        ])->getJson('/api/ofertas-comerciales');

        $bloqueado->assertOk();
        $this->assertNotSame('*', $bloqueado->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('https://atacante.example', $bloqueado->headers->get('Access-Control-Allow-Origin'));
    }
}
