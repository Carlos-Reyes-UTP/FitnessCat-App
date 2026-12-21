<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\Usuario;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Services\PlanComercialService;
use App\Modules\Organizacion\Models\Organizacion;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class VerificacionPropietarioTest extends TestCase
{
    use DatabaseTransactions;

    private const REGISTRO = '/api/auth/register-organizacion';

    private const VERIFICAR = '/api/auth/verificar-propietario';

    private const REENVIAR = '/api/auth/reenviar-verificacion';

    private const CORREO = 'titular.verificacion@fitnesscat.local';

    private const DATOS = [
        'nombre' => 'Laura Pérez',
        'correo' => self::CORREO,
        'contrasena' => 'NuevaClave9!',
        'contrasena_confirmation' => 'NuevaClave9!',
        'organizacion_nombre' => 'Gym Verificación',
        'organizacion_identificador' => 'gym-verificacion',
        'sede_nombre' => 'Central',
        'sede_codigo' => 'CEN',
    ];

    private function solicitar(array $cambios = []): array
    {
        $this->postJson(self::REGISTRO, $cambios + self::DATOS)->assertAccepted()
            ->assertJsonPath('estado', 'verificacion_pendiente')->assertJsonMissingPath('token');
        $token = $this->enlacePropietario($cambios['correo'] ?? self::CORREO);

        return ['token' => $token, 'contrasena' => self::DATOS['contrasena']];
    }

    private function sinAlta(): void
    {
        $this->assertDatabaseMissing('usuarios', ['correo' => self::CORREO]);
        $this->assertDatabaseMissing('organizaciones', ['identificador' => 'gym-verificacion']);
    }

    public function test_web_no_habilita_sesion_ni_contrato_hasta_confirmar(): void
    {
        $contratos = DB::table('contratos_servicio')->count();
        $this->postJson('/api/auth/register-organizacion', self::DATOS)->assertAccepted();
        $this->get('/registro/pendiente')->assertOk()->assertSee('Reenviar enlace');
        $this->get('/registro/verificar')->assertOk()->assertSee('Verificar y activar mi gimnasio');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->postJson('/api/auth/login', self::DATOS)->assertUnauthorized();
        $this->sinAlta();
        $this->assertSame($contratos, DB::table('contratos_servicio')->count());
        $token = $this->enlacePropietario(self::CORREO);
        $pendiente = DB::table('registros_propietarios')->where('correo', self::CORREO)->sole();
        $this->assertSame(hash('sha256', $token), $pendiente->huella);
        $this->assertTrue(Hash::check(self::DATOS['contrasena'], $pendiente->contrasena_hash));
        $this->assertStringNotContainsString('contrasena', $pendiente->datos);
        $this->postJson('/registro/verificar', ['token' => $token, 'contrasena' => 'incorrecta'])->assertJsonValidationErrors('contrasena');
        $this->sinAlta();
        $this->postJson('/registro/verificar', ['token' => $token, 'contrasena' => self::DATOS['contrasena']])
            ->assertOk()->assertJsonPath('estado', 'verificado');
        $this->assertAuthenticated('web');
        $this->get('/dashboard')->assertOk();
        $this->assertNotNull(Usuario::where('correo', self::CORREO)->sole()->correo_verificado_en);
        $this->assertDatabaseMissing('registros_propietarios', ['correo' => self::CORREO]);
        $this->assertSame($contratos + 1, DB::table('contratos_servicio')->count());
    }

    public function test_prueba_cuenta_catorce_fechas_de_lima_desde_la_confirmacion(): void
    {
        $this->travelTo(Carbon::parse('2027-02-27 23:55:00', 'America/Lima'));
        $oferta = OfertaComercial::where('modalidad', config('fitnesscat.modalidad'))->where('nivel', 'profesional')->firstOrFail();
        $datos = $this->solicitar(['oferta_id' => $oferta->id, 'dias_prueba' => 90, 'inicio_prueba' => '2030-01-01']);
        $this->travelTo(Carbon::parse('2027-02-28 23:20:00', 'America/Lima'));
        $respuesta = $this->postJson(self::VERIFICAR, $datos + ['dias_prueba' => 99])->assertCreated()
            ->assertJsonPath('organizaciones.0.plan.en_prueba', true)
            ->assertJsonPath('organizaciones.0.plan.expira_en', '2027-03-13');
        $org = Organizacion::findOrFail($respuesta->json('organizaciones.0.organizacion.id'));
        $contrato = $org->contratosServicio()->sole();
        $this->assertSame('2027-02-28', $contrato->inicio_prueba->toDateString());
        $this->assertSame('2027-03-14', $contrato->fin_prueba_exclusivo->toDateString());
        $plan = app(PlanComercialService::class);
        $this->travelTo(Carbon::parse('2027-03-13 23:59:59', 'America/Lima'));
        $this->assertTrue($plan->resumen($org->id)['en_prueba']);
        $this->travel(1)->second();
        $this->assertFalse($plan->resumen($org->id)['en_prueba']);
        $this->assertTrue($plan->resumen($org->id)['modo_solo_lectura']);
        $token = $this->postJson('/api/auth/login', self::DATOS)->assertOk()->json('token');
        $this->withToken($token)->postJson('/api/sedes', ['nombre' => 'Norte', 'codigo' => 'NOR'])->assertForbidden();
    }

    public function test_reintentar_registro_reenviar_y_repetir_confirmacion_no_duplica_la_prueba(): void
    {
        $datos = $this->solicitar();
        $this->postJson(self::REGISTRO, self::DATOS)->assertAccepted();
        $this->postJson(self::REENVIAR, ['correo' => self::CORREO])->assertAccepted();
        $this->assertCount(1, Mail::mailer()->getSymfonyTransport()->messages());
        $this->travel(61)->seconds();
        $this->post('/registro/reenviar', ['correo' => strtoupper(self::CORREO)])->assertRedirect('/registro/pendiente');
        $nuevo = $this->enlacePropietario(self::CORREO);
        $this->assertNotSame($datos['token'], $nuevo);
        $this->postJson(self::VERIFICAR, $datos)->assertJsonValidationErrors('token');
        $this->sinAlta();
        $datos['token'] = $nuevo;
        $id = $this->postJson(self::VERIFICAR, $datos)->assertCreated()->json('organizaciones.0.organizacion.id');
        $this->travel(3)->days();
        $this->postJson(self::VERIFICAR, $datos)->assertJsonValidationErrors('token');
        $this->postJson(self::REGISTRO, self::DATOS)->assertUnprocessable();
        $this->postJson(self::REENVIAR, ['correo' => self::CORREO])->assertAccepted();
        $this->assertCount(2, Mail::mailer()->getSymfonyTransport()->messages());
        $this->assertSame($id, Organizacion::where('identificador', 'gym-verificacion')->sole()->id);
        $this->assertSame(1, DB::table('contratos_servicio')->where('organizacion_id', $id)->count());
        $this->assertSame(1, Usuario::where('correo', self::CORREO)->sole()->tokens()->count());
    }

    public function test_enlace_vencido_exige_reenvio_y_no_consume_dias(): void
    {
        $this->freezeTime();
        $datos = $this->solicitar();
        $this->travel(config('fitnesscat.verificacion_propietario_horas'))->hours();
        $this->postJson(self::VERIFICAR, $datos)->assertJsonValidationErrors('token');
        $this->sinAlta();
        $this->travel(15)->days();
        $this->postJson(self::REENVIAR, ['correo' => self::CORREO])->assertAccepted();
        $datos['token'] = $this->enlacePropietario(self::CORREO);
        $this->postJson(self::VERIFICAR, $datos)->assertCreated()
            ->assertJsonPath('organizaciones.0.plan.expira_en', now('America/Lima')->addDays(13)->toDateString());
    }

    public function test_reenvio_generico_y_limites_compartidos_entre_web_y_api(): void
    {
        $datos = $this->solicitar();
        $generico = $this->postJson(self::REENVIAR, ['correo' => 'nadie@example.test'])->assertAccepted()->json();
        $this->travel(61)->seconds();
        for ($i = 0; $i < 3; $i++) {
            $this->postJson(self::REENVIAR, ['correo' => self::CORREO])->assertExactJson($generico);
        }
        $this->post('/registro/reenviar', ['correo' => strtoupper(self::CORREO)])->assertTooManyRequests();
        $datos['token'] = $this->enlacePropietario(self::CORREO);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::VERIFICAR, ['contrasena' => 'incorrecta'] + $datos)->assertUnprocessable();
        }
        $this->postJson('/registro/verificar', $datos)->assertTooManyRequests();
        $this->sinAlta();
    }

    public function test_fallo_de_entrega_no_activa_y_permite_reenviar(): void
    {
        config(['mail.default' => 'no_disponible']);
        $this->postJson(self::REGISTRO, self::DATOS)->assertJsonValidationErrors('correo');
        $this->assertDatabaseHas('registros_propietarios', ['correo' => self::CORREO, 'huella' => null]);
        $this->sinAlta();
        config(['mail.default' => 'array']);
        $this->postJson(self::REENVIAR, ['correo' => self::CORREO])->assertAccepted();
        $this->postJson(self::VERIFICAR, ['token' => $this->enlacePropietario(self::CORREO), 'contrasena' => self::DATOS['contrasena']])->assertCreated();
    }

    public function test_dos_correos_que_reclaman_el_mismo_identificador_no_dejan_cuentas_parciales(): void
    {
        $primero = $this->solicitar();
        $segundo = $this->solicitar(['correo' => 'otro@fitnesscat.local']);
        $this->postJson(self::VERIFICAR, $primero)->assertCreated();
        $this->postJson(self::VERIFICAR, $segundo)->assertJsonValidationErrors('token');
        $this->assertDatabaseMissing('usuarios', ['correo' => 'otro@fitnesscat.local']);
        $this->assertSame(1, Organizacion::where('identificador', 'gym-verificacion')->sole()->contratosServicio()->count());
    }
}
