<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function enlacePropietario(string $correo): string
    {
        $mensaje = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame(strtolower($correo), $mensaje->getTo()[0]->getAddress());
        $this->assertSame(1, preg_match('~/registro/verificar#([a-f0-9]{64})~', $mensaje->getHtmlBody(), $partes));

        return $partes[1];
    }

    protected function registrarApiVerificado(array $datos): TestResponse
    {
        $this->postJson('/api/auth/register-organizacion', $datos)->assertAccepted()->assertJsonMissingPath('token');
        $token = $this->enlacePropietario($datos['correo']);
        Mail::mailer()->getSymfonyTransport()->flush();

        return $this->postJson('/api/auth/verificar-propietario', ['token' => $token, 'contrasena' => $datos['contrasena']]);
    }

    protected function registrarWebVerificado(array $datos): TestResponse
    {
        $this->post('/registro', $datos)->assertRedirect('/registro/pendiente');
        $token = $this->enlacePropietario($datos['correo']);
        Mail::mailer()->getSymfonyTransport()->flush();

        return $this->post('/registro/verificar', ['token' => $token, 'contrasena' => $datos['contrasena']]);
    }
}
