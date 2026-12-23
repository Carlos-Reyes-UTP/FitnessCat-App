<?php

namespace Tests\Feature;

use App\Support\LimpiezaTemporales;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class LimpiezaTemporalesTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-10 12:00:00 UTC'));
        config(['fitnesscat.limpieza' => [
            'aplicar' => false, 'solicitudes_dias' => 90, 'invitaciones_dias' => 30,
            'registros_dias' => 7, 'tokens_dias' => 1,
        ], 'sanctum.expiration' => 1440]);
    }

    public function test_simula_y_aplica_por_lotes_respetando_el_limite_y_el_reenvio(): void
    {
        $limite = now()->subDays(7);
        $filas = [];
        for ($i = 0; $i < 253; $i++) {
            $filas[] = ['correo' => "alta$i@example.test", 'datos' => '{}', 'contrasena_hash' => 'test', 'vence_en' => $limite];
        }
        DB::table('registros_propietarios')->insert($filas);
        $this->artisan('temporales:limpiar')->expectsOutputToContain('Total: 253')->assertSuccessful();
        DB::table('registros_propietarios')->where('correo', 'alta0@example.test')->update(['vence_en' => now()->addHour()]);
        DB::table('registros_propietarios')->where('correo', 'alta1@example.test')->update(['vence_en' => $limite->copy()->addSecond()]);
        $this->artisan('temporales:limpiar --aplicar --programada')->assertFailed();
        $this->artisan('temporales:limpiar --aplicar')->expectsOutputToContain('Total eliminado: 251')->assertSuccessful();
        $this->assertDatabaseCount('registros_propietarios', 2);
        $this->assertSame(0, array_sum(app(LimpiezaTemporales::class)->revisar(true)));
    }

    public function test_solo_elimina_invitaciones_vencidas_sin_respuesta_ni_cancelacion(): void
    {
        $org = $this->registrarPropietario('invitaciones');
        $personal = DB::table('personal')->where('organizacion_id', $org->id)->value('id');
        $limite = now()->subDays(30);
        foreach ([
            'vieja' => [], 'reciente' => ['vence_en' => $limite->copy()->addSecond()],
            'cancelada' => ['cancelada_en' => now()],
            'aceptada' => ['respuesta' => 'aceptada', 'respondida_en' => $limite],
            'rechazada' => ['respuesta' => 'rechazada', 'respondida_en' => $limite],
        ] as $nombre => $datos) {
            DB::table('invitaciones_personal')->insert($datos + [
                'organizacion_id' => $org->id, 'invitador_id' => $personal, 'asignaciones' => '[]',
                'correo' => "$nombre@example.test", 'vence_en' => $limite,
            ]);
        }
        $this->assertSame(1, app(LimpiezaTemporales::class)->revisar(true)['invitaciones_personal']);
        $this->assertDatabaseMissing('invitaciones_personal', ['correo' => 'vieja@example.test']);
    }

    public function test_respeta_la_vigencia_y_el_dia_adicional_de_los_tokens(): void
    {
        $this->registrarPropietario('tokens');
        $limite = now()->subDay()->subMinutes(config('auth.passwords.users.expire'));
        foreach ([$limite, $limite->copy()->addSecond()] as $i => $fecha) {
            DB::table('password_reset_tokens')->insert(['email' => "$i@example.test", 'token' => 'test', 'created_at' => $fecha]);
        }
        foreach (['explicito', 'global', 'vigente', 'reciente'] as $nombre) {
            $token = auth('web')->user()->createToken($nombre)->accessToken;
            DB::table('personal_access_tokens')->where('id', $token->id)->update([
                'created_at' => $nombre === 'global' ? now()->subDays(2) : now(),
                'expires_at' => match ($nombre) {
                    'explicito' => now()->subDay(),
                    'reciente' => now()->subDay()->addSecond(),
                    default => null,
                },
            ]);
        }
        config(['sanctum.expiration' => null]);
        $limpieza = app(LimpiezaTemporales::class);
        $this->assertSame(1, $limpieza->revisar()['personal_access_tokens']);
        config(['sanctum.expiration' => 1440]);
        $totales = $limpieza->revisar(true);
        $this->assertSame(2, $totales['personal_access_tokens']);
        $this->assertSame(1, $totales['password_reset_tokens']);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => '1@example.test']);
        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'vigente']);
        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'reciente']);
    }

    public function test_un_ciclo_por_dia_de_lima_y_modo_con_reintento_tras_error(): void
    {
        DB::table('password_reset_tokens')->insert(['email' => 'test@example.test', 'token' => 'test', 'created_at' => now()->subDays(2)]);
        $limpieza = app(LimpiezaTemporales::class);
        $this->artisan('temporales:limpiar --programada')->expectsOutputToContain('Total: 1')->assertSuccessful();
        $this->artisan('temporales:estado')->expectsOutputToContain('Modo automático de simulación')->assertSuccessful();
        $this->travelTo(Carbon::parse('2027-01-11 04:59:59 UTC'));
        $this->assertFalse($limpieza->pendiente());
        $this->assertNull($limpieza->programada());
        $this->travelTo(now()->addSecond());
        $this->assertTrue($limpieza->pendiente());
        $this->assertSame(1, $limpieza->programada()['password_reset_tokens']);
        config(['fitnesscat.limpieza.aplicar' => true, 'fitnesscat.limpieza.tokens_dias' => 0]);
        try {
            $limpieza->programada();
            $this->fail('Se aceptó una retención inválida.');
        } catch (InvalidArgumentException) {
            $this->assertTrue($limpieza->pendiente());
        }
        config(['fitnesscat.limpieza.tokens_dias' => 1]);
        $this->artisan('temporales:limpiar')->expectsOutputToContain('Total: 1')->assertSuccessful();
        $this->assertSame(1, $limpieza->programada()['password_reset_tokens']);
        $this->assertNull($limpieza->programada());
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertDatabaseCount('limpiezas_temporales', 3);
    }

    public function test_estado_soporta_ciclos_con_totales_nulos(): void
    {
        DB::table('limpiezas_temporales')->insert([
            [
                'periodo' => '2027-01-08',
                'simulacion' => true,
                'inicio_en' => now()->subDays(2),
                'fin_en' => null,
                'totales' => null,
            ],
            [
                'periodo' => '2027-01-09',
                'simulacion' => false,
                'inicio_en' => now()->subDay(),
                'fin_en' => now()->subDay()->addMinute(),
                'totales' => null,
            ],
            [
                'periodo' => '2027-01-10',
                'simulacion' => true,
                'inicio_en' => now(),
                'fin_en' => now()->addMinute(),
                'totales' => json_encode(['password_reset_tokens' => 2], JSON_THROW_ON_ERROR),
            ],
        ]);

        $this->artisan('temporales:estado')
            ->expectsOutputToContain('Modo automático de simulación')
            ->expectsOutputToContain('2027-01-08')
            ->expectsOutputToContain('En curso')
            ->expectsOutputToContain('2027-01-09')
            ->expectsOutputToContain('Sin totales')
            ->expectsOutputToContain('2027-01-10')
            ->expectsOutputToContain('password_reset_tokens')
            ->assertSuccessful();
    }

    public function test_conserva_cierre_bitacora_y_operaciones_sin_duplicar_un_reintento(): void
    {
        $org = $this->registrarPropietario('limpieza');
        $pv = DB::table('puntos_venta')->where('organizacion_id', $org->id)->first();
        $this->post('/productos', ['nombre' => 'Agua', 'sku' => 'AGUA', 'precio' => '2.50'])->assertSessionHas('exito');
        $id = DB::table('productos')->where('organizacion_id', $org->id)->value('id');
        $mov = ['almacen_id' => $pv->almacen_id, 'producto_id' => $id, 'tipo' => 'ingreso', 'cantidad' => 10, 'clave_solicitud' => 'mov-1'];
        $this->post('/inventario/movimientos', $mov)->assertSessionHas('exito');
        $this->post('/caja/abrir', ['sede_id' => $pv->sede_id, 'punto_venta_id' => $pv->id, 'apertura' => '5.00'])->assertSessionHas('exito');
        $turno = DB::table('turnos_caja')->where('organizacion_id', $org->id)->value('id');
        $venta = ['turno_caja_id' => $turno, 'metodo' => 'Efectivo', 'items' => [['producto_id' => $id, 'cantidad' => 2]], 'clave_solicitud' => 'venta-1'];
        $this->post('/pos/vender', $venta)->assertSessionHas('exito');
        $this->post("/caja/{$turno}/cerrar", ['conteo' => '10'])->assertSessionHas('exito');
        $solicitudes = DB::table('solicitudes_idempotentes')
            ->where('organizacion_id', $org->id)
            ->where('operacion', '!=', 'producto.alta');
        $limpieza = app(LimpiezaTemporales::class);
        $this->assertSame(0, $limpieza->revisar()['solicitudes_idempotentes']);
        $solicitudes->update(['creado_en' => now()->subDays(90)]);
        $fila = (array) (clone $solicitudes)->first();
        unset($fila['id']);
        foreach (['pendiente' => ['resultado_id' => null], 'sin-respaldo' => []] as $clave => $datos) {
            DB::table('solicitudes_idempotentes')->insert($datos + ['clave' => $clave] + $fila);
        }
        $estado = fn (): array => collect(['turnos_caja', 'bitacora_auditoria', 'ventas', 'pagos', 'existencias', 'movimientos_inventario'])
            ->mapWithKeys(fn (string $tabla): array => [$tabla => DB::table($tabla)->where('organizacion_id', $org->id)->orderBy('id')->get()->all()])->all();
        $antes = $estado();
        $this->assertSame(2, $limpieza->revisar(true)['solicitudes_idempotentes']);
        $this->assertEqualsCanonicalizing(['pendiente', 'sin-respaldo'], $solicitudes->pluck('clave')->all());
        $this->post('/inventario/movimientos', $mov)->assertSessionHasErrors('clave_solicitud');
        $this->assertEquals($antes, $estado());
    }
}
