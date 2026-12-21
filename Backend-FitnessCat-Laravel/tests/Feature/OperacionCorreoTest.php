<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\CorreoLocal;
use Tests\TestCase;

class OperacionCorreoTest extends TestCase
{
    use CorreoLocal, DatabaseTransactions;

    public function test_diagnostico_detecta_destino_inaccesible_y_transporte_simulado_sin_exponer_claves(): void
    {
        config(['mail.default' => 'array', 'app.url' => 'http://127.0.0.1:8000', 'mail.mailers.smtp.password' => 'valor-privado']);
        $this->artisan('correo:diagnostico')->expectsOutputToContain('APP_URL')->expectsOutputToContain('MAIL_MAILER')
            ->doesntExpectOutputToContain('valor-privado')->assertFailed();
        config(['app.url' => 'https://gym.example.test', 'mail.default' => 'smtp', 'mail.from.address' => 'gym@example.test',
            'mail.mailers.smtp.host' => 'smtp.example.test', 'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.url' => null, 'mail.mailers.smtp.username' => null]);
        $this->artisan('correo:diagnostico')->expectsOutputToContain('credenciales SMTP')->assertFailed();
        config(['mail.mailers.smtp.username' => 'pruebas']);
        $this->artisan('correo:diagnostico')->assertSuccessful();
    }

    public function test_smtp_local_verifica_propietario_invitacion_y_recuperacion(): void
    {
        $alta = ['nombre' => 'Ana Torres', 'correo' => 'ana@example.test', 'contrasena' => 'ClaveAlta9!',
            'contrasena_confirmation' => 'ClaveAlta9!', 'organizacion_nombre' => 'Gimnasio SMTP', 'organizacion_identificador' => 'smtp-fc',
            'sede_nombre' => 'Central', 'sede_codigo' => 'CEN'];
        $token = $this->recibirCorreo('ana@example.test', '/registro/verificar', function () use ($alta) {
            $this->postJson('/api/auth/register-organizacion', $alta)->assertAccepted();
        });
        $this->get('/registro/verificar')->assertOk();
        $this->postJson('/registro/verificar', ['token' => $token, 'contrasena' => $alta['contrasena']])->assertOk();
        $org = DB::table('organizaciones')->where('identificador', 'smtp-fc')->sole()->id;
        $rol = DB::table('roles')->where('organizacion_id', $org)->where('nombre', 'Entrenador')->sole()->id;
        $sede = DB::table('sedes')->where('organizacion_id', $org)->sole()->id;
        $token = $this->recibirCorreo('equipo@example.test', '/invitacion', function () use ($rol, $sede) {
            $this->post('/personal/invitaciones', ['correo' => 'equipo@example.test', 'asignaciones' => [['rol_id' => $rol, 'sede_id' => $sede]]])->assertSessionHas('exito');
        });
        $this->post('/logout');
        $this->get('/invitacion')->assertOk();
        $this->postJson('/api/invitaciones/aceptar', ['token' => $token, 'nombre' => 'Rosa', 'contrasena' => 'ClaveAlta9!', 'contrasena_confirmation' => 'ClaveAlta9!'])->assertOk();
        $token = $this->recibirCorreo('equipo@example.test', '/restablecer-contrasena', function () {
            $this->post('/recuperar-contrasena', ['correo' => 'equipo@example.test'])->assertSessionHas('exito');
        });
        $this->get('/restablecer-contrasena')->assertOk();
        $datos = ['token' => $token, 'contrasena_nueva' => 'OtraClave9!', 'contrasena_nueva_confirmation' => 'OtraClave9!'];
        $this->postJson('/api/auth/restablecer-contrasena', $datos)->assertOk();
        $this->postJson('/api/auth/restablecer-contrasena', $datos)->assertUnprocessable();
    }
}
