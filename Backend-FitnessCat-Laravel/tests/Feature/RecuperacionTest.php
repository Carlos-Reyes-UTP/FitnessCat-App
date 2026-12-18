<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\Usuario;
use App\Modules\Personal\Services\PersonalService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RecuperacionTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private const SOLICITAR = '/api/auth/recuperar-contrasena';

    private const RESTABLECER = '/api/auth/restablecer-contrasena';

    private const NUEVA = ['contrasena_nueva' => 'SeguraNueva9!', 'contrasena_nueva_confirmation' => 'SeguraNueva9!'];

    private Usuario $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array']);
        $this->registrarPropietario('recuperar');
        $this->usuario = Auth::guard('web')->user();
    }

    private function token(): string
    {
        $mensaje = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame($this->usuario->correo, $mensaje->getTo()[0]->getAddress());
        $this->assertSame(1, preg_match('~/restablecer-contrasena#([a-f0-9]{64})~', $mensaje->getHtmlBody(), $partes));

        return $partes[1];
    }

    private function solicitar(): string
    {
        $this->postJson(self::SOLICITAR, ['correo' => $this->usuario->correo])->assertOk();

        return $this->token();
    }

    public function test_solicitud_web_y_api_no_revelan_cuentas_y_limitan_reenvios(): void
    {
        $this->post('/logout');
        $this->get('/login')->assertOk()->assertSee('¿Olvidaste tu contraseña?');
        $this->get('/recuperar-contrasena')->assertOk()->assertSee('Enviar enlace');
        $this->get('/restablecer-contrasena')->assertOk()->assertSee('Guardar contraseña');
        $desconocida = $this->postJson(self::SOLICITAR, ['correo' => 'nadie@example.test'])->assertOk()->json();
        $this->assertCount(0, Mail::mailer()->getSymfonyTransport()->messages());
        $datos = ['correo' => strtoupper($this->usuario->correo)];
        $this->from('/recuperar-contrasena')->post('/recuperar-contrasena', $datos)
            ->assertRedirect('/recuperar-contrasena')->assertSessionHas('exito', $desconocida['message']);
        $token = $this->token();
        $this->assertDatabaseHas('password_reset_tokens', ['usuario_id' => $this->usuario->id, 'token' => hash('sha256', $token)]);
        $this->postJson(self::SOLICITAR, $datos)->assertExactJson($desconocida);
        $this->postJson(self::SOLICITAR, $datos)->assertExactJson($desconocida);
        $this->postJson(self::SOLICITAR, ['correo' => $this->usuario->correo])->assertTooManyRequests();
        $this->assertCount(1, Mail::mailer()->getSymfonyTransport()->messages());
        $this->assertStringNotContainsString($token, json_encode(session()->all()));
    }

    public function test_recuperacion_revoca_web_recordarme_y_todos_los_tokens_sin_reutilizar_enlace(): void
    {
        $this->post('/logout');
        $login = ['correo' => $this->usuario->correo, 'contrasena' => 'Secreto123!', 'recordar' => true];
        $this->post('/login', $login)->assertRedirect('/dashboard')->assertSessionHas('version_sesion', 0);
        $this->assertNotEmpty($this->usuario->fresh()->token_recuerdo);
        $anterior = $this->usuario->createToken('movil')->plainTextToken;
        $this->usuario->createToken('tablet');
        $token = $this->solicitar();
        $this->postJson(self::RESTABLECER, ['token' => $token] + self::NUEVA)->assertOk()->assertJsonMissingPath('token');
        $this->assertNull($this->usuario->fresh()->token_recuerdo);
        $this->assertSame(0, $this->usuario->tokens()->count());
        $this->assertDatabaseMissing('password_reset_tokens', ['usuario_id' => $this->usuario->id]);
        $this->postJson(self::RESTABLECER, ['token' => $token] + self::NUEVA)->assertJsonValidationErrors('token');
        $this->app['auth']->forgetGuards();
        $this->get('/dashboard')->assertRedirect('/login')->assertSessionMissing('organizacion_id');
        $this->assertGuest('web');
        $this->withToken($anterior)->getJson('/api/auth/me')->assertUnauthorized();
        $this->postJson('/api/auth/login', $login)->assertUnauthorized();
        $this->post('/login', $login)->assertSessionHasErrors('correo');
        $this->post('/login', ['contrasena' => self::NUEVA['contrasena_nueva']] + $login)
            ->assertRedirect('/dashboard')->assertSessionHas('version_sesion', 1);
        $this->get('/dashboard')->assertOk();
    }

    public function test_reenvio_sustituye_el_enlace_y_expira_al_minuto_sesenta(): void
    {
        $this->freezeTime();
        $primero = $this->solicitar();
        $this->travel(61)->seconds();
        $otro = $this->solicitar();
        $this->assertNotSame($primero, $otro);
        $this->postJson(self::RESTABLECER, ['token' => $primero] + self::NUEVA)->assertJsonValidationErrors('token');
        $this->travel(60)->minutes();
        $this->postJson(self::RESTABLECER, ['token' => $otro] + self::NUEVA)->assertJsonValidationErrors('token');
        $this->assertTrue(Hash::check('Secreto123!', $this->usuario->fresh()->contrasena));
    }

    public function test_clave_debil_repetida_o_sin_confirmar_no_consume_enlace(): void
    {
        $token = $this->solicitar();
        foreach (['corta', 'Secreto123!'] as $clave) {
            $this->postJson(self::RESTABLECER, ['token' => $token, 'contrasena_nueva' => $clave, 'contrasena_nueva_confirmation' => $clave])
                ->assertJsonValidationErrors('contrasena_nueva');
        }
        $this->postJson(self::RESTABLECER, ['token' => $token, 'contrasena_nueva_confirmation' => 'otra'] + self::NUEVA)->assertJsonValidationErrors('contrasena_nueva');
        $this->postJson(self::RESTABLECER, ['token' => $token] + self::NUEVA)->assertOk();
    }

    public function test_cambio_web_conserva_solo_su_sesion_y_anula_la_recuperacion(): void
    {
        $token = $this->solicitar();
        $this->usuario->createToken('movil');
        $this->post('/perfil/cambiar-contrasena', ['contrasena_actual' => 'Secreto123!'] + self::NUEVA)
            ->assertSessionHas('exito')->assertSessionHas('version_sesion', 1);
        $this->get('/perfil')->assertOk();
        $this->assertSame(0, $this->usuario->tokens()->count());
        $this->postJson(self::RESTABLECER, ['token' => $token] + self::NUEVA)->assertJsonValidationErrors('token');
        $this->withSession(['version_sesion' => 0])->get('/organizaciones/seleccionar')->assertRedirect('/login');
        $this->assertGuest('web');
    }

    public function test_cambio_api_invalida_sesion_web_anterior(): void
    {
        $this->postJson('/api/auth/perfil/cambiar-contrasena', ['contrasena_actual' => 'Secreto123!'] + self::NUEVA)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_cambiar_correo_y_volver_al_anterior_no_reactiva_el_enlace(): void
    {
        $token = $this->solicitar();
        $correo = $this->usuario->correo;
        $this->put('/perfil', ['nombre' => 'Ana', 'correo' => 'nueva@fitnesscat.local'])->assertSessionHas('exito');
        $this->put('/perfil', ['nombre' => 'Ana', 'correo' => $correo])->assertSessionHas('exito');
        $this->postJson(self::RESTABLECER, ['token' => $token] + self::NUEVA)->assertJsonValidationErrors('token');
    }

    public function test_se_limitan_los_intentos_de_restablecimiento(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson(self::RESTABLECER, ['token' => bin2hex(random_bytes(32))] + self::NUEVA)->assertJsonValidationErrors('token');
        }
        $this->postJson(self::RESTABLECER, self::NUEVA)->assertTooManyRequests();
    }

    public function test_fallo_de_correo_no_deja_token_ni_revela_cuenta(): void
    {
        config(['mail.default' => 'inexistente']);
        $respuesta = $this->postJson(self::SOLICITAR, ['correo' => $this->usuario->correo])->assertOk()->json();
        $this->postJson(self::SOLICITAR, ['correo' => 'nadie@example.test'])->assertExactJson($respuesta);
        $this->assertDatabaseMissing('password_reset_tokens', ['usuario_id' => $this->usuario->id]);
        config(['mail.default' => 'array']);
        $this->solicitar();
    }

    public function test_ultima_baja_invalida_sesion_incluso_si_se_reactiva_antes_de_volver(): void
    {
        $titular = $this->usuario->personal()->sole();
        $rol = DB::table('roles')->where('organizacion_id', $titular->organizacion_id)->where('nombre', 'Entrenador')->value('id');
        $servicio = app(PersonalService::class);
        $persona = $servicio->guardar($titular, null, [
            'nombre' => 'Luis', 'correo' => 'luis@fitnesscat.local', 'contrasena' => 'Secreto123!', 'asignaciones' => [['rol_id' => $rol]],
        ], true, false);
        $this->post('/logout');
        $this->post('/login', ['correo' => $persona->usuario->correo, 'contrasena' => 'Secreto123!'])->assertRedirect('/dashboard');
        $servicio->cambiarEstado($titular, $persona->id, false);
        $servicio->cambiarEstado($titular, $persona->id, true);
        $this->app['auth']->forgetGuards();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest('web');
    }
}
