<?php

namespace Tests;

use App\Modules\Membresias\Models\Membresia;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function abonarParaIngreso(int $membresiaId): void
    {
        $membresia = Membresia::findOrFail($membresiaId);
        $punto = DB::table('puntos_venta')->where('sede_id', $membresia->sede_id)
            ->where('vende_membresias', true)->firstOrFail();
        $turno = $this->postJson('/api/caja/turnos/abrir', ['sede_id' => $membresia->sede_id,
            'punto_venta_id' => $punto->id, 'apertura_centimos' => 0])->assertCreated()->json('id');
        $this->postJson('/api/pagos', ['sede_id' => $membresia->sede_id, 'turno_caja_id' => $turno,
            'membresia_id' => $membresiaId, 'importe_centimos' => min($membresia->precio_centimos, max(100, $membresia->abono_minimo_centimos)), 'abono' => true, 'metodo' => 'Efectivo'])->assertCreated();
    }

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
        $this->postJson('/api/auth/register-organizacion', $datos)->assertAccepted();
        $token = $this->enlacePropietario($datos['correo']);
        Mail::mailer()->getSymfonyTransport()->flush();

        return $this->post('/registro/verificar', ['token' => $token, 'contrasena' => $datos['contrasena']]);
    }
}
