<?php

namespace Tests\Feature;

use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Services\AlertasCajaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AlertasCajaTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private object $punto;

    private int $turno;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fitnesscat.turno_alerta_horas' => 12, 'fitnesscat.turno_inactividad_minutos' => 60]);
        $this->travelTo(Carbon::parse('2027-01-31 23:00:00 UTC'));
        $org = $this->registrarPropietario('alertacaja');
        $this->punto = DB::table('puntos_venta')->where('organizacion_id', $org->id)->first();
        $this->turno = $this->abrir();
    }

    private function abrir(): int
    {
        return $this->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $this->punto->sede_id, 'punto_venta_id' => $this->punto->id, 'apertura_centimos' => 500,
        ])->assertCreated()->json('id');
    }

    private function empleado(string $nombreRol): Personal
    {
        $rol = DB::table('roles')->where('organizacion_id', $this->punto->organizacion_id)
            ->where('nombre', $nombreRol)->value('id');
        $id = $this->postJson('/api/personal', ['nombre' => $nombreRol, 'correo' => strtolower($nombreRol).'@example.test',
            'contrasena' => 'Secreto123!', 'asignaciones' => [['rol_id' => $rol, 'sede_id' => $this->punto->sede_id]],
        ])->assertCreated()->json('id');

        return Personal::findOrFail($id);
    }

    private function revisar(): void
    {
        $this->artisan('caja:revisar-turnos')->assertSuccessful();
    }

    private function turnoActual(): object
    {
        return DB::table('turnos_caja')->find($this->turno);
    }

    public function test_cruza_medianoche_y_alerta_una_vez_sin_tocar_el_arqueo(): void
    {
        $antes = (array) $this->turnoActual();
        $this->travel(12 * 3600 - 1)->seconds();
        $this->revisar();
        $this->assertNull($this->turnoActual()->alertado_en);
        $this->travel(1)->second();
        $this->revisar();
        $antes['alertado_en'] = '2027-02-01 11:00:00';
        $this->assertSame($antes, (array) $this->turnoActual());
        $this->get('/dashboard')->assertOk()->assertSee('Revisión de caja pendiente')->assertSee('Revisar caja');
        $this->get('/caja')->assertOk()->assertSee('Turno prolongado')->assertSee('01/02/2027 06:00')
            ->assertSee('Si terminaste tu turno')->assertDontSee('Efectivo esperado');
        $this->getJson('/caja/alertas')->assertOk()->assertExactJson([
            'organizacion' => $this->punto->organizacion_id, 'turnos' => [$this->turno => '01/02/2027 06:00'],
        ]);
        $this->getJson('/api/caja/turnos?alertas=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->turno)->assertJsonPath('data.0.conteo_centimos', null);
        $this->travel(2)->days();
        $this->assertSame(0, app(AlertasCajaService::class)->revisar());
        $this->assertSame($antes, (array) $this->turnoActual());
        $this->assertDatabaseMissing('bitacora_auditoria', ['turno_caja_id' => $this->turno, 'accion' => 'caja.cierre']);
    }

    public function test_actividad_reciente_aplaza_el_aviso_hasta_el_limite_configurado(): void
    {
        config(['fitnesscat.turno_alerta_horas' => 3, 'fitnesscat.turno_inactividad_minutos' => 20]);
        $this->travel(175)->minutes();
        $this->postJson("/api/caja/turnos/{$this->turno}/movimientos", [
            'tipo' => 'ingreso', 'motivo' => 'Fondo', 'importe_centimos' => 100, 'clave_solicitud' => 'fondo',
        ])->assertCreated();
        $this->travel(19)->minutes();
        $this->revisar();
        $this->assertNull($this->turnoActual()->alertado_en);
        $this->travel(1)->minute();
        $this->revisar();
        $this->assertNotNull($this->turnoActual()->alertado_en);
        $this->postJson("/api/caja/turnos/{$this->turno}/cerrar", ['conteo_centimos' => 600])
            ->assertOk()->assertJsonPath('resumen.diferencia_centimos', 0);
    }

    public function test_cierre_real_resuelve_la_alerta_y_una_nueva_apertura_tiene_su_propio_plazo(): void
    {
        $this->travel(18)->hours();
        $this->revisar();
        $fecha = $this->turnoActual()->alertado_en;
        $this->assertNotNull($fecha);
        $ruta = "/api/caja/turnos/{$this->turno}/cerrar";
        $this->postJson($ruta, ['conteo_centimos' => 400])->assertUnprocessable();
        $this->getJson('/api/dashboard/resumen')->assertJsonPath('alertas_caja', 1);
        $this->postJson($ruta, ['conteo_centimos' => 400, 'observacion' => 'Faltante al contar'])
            ->assertOk()->assertJsonPath('resumen.estado', 'pendiente');
        $this->getJson('/api/dashboard/resumen')->assertJsonPath('alertas_caja', 0);
        $this->getJson('/caja/alertas')->assertOk()->assertJsonCount(0, 'turnos');
        $this->get('/caja')->assertOk()->assertSee('Alerta resuelta al cierre')->assertDontSee('Turno prolongado');
        $this->getJson('/api/caja/turnos?alertas=1')->assertJsonCount(0, 'data');
        $nuevo = $this->abrir();
        $this->revisar();
        $this->assertDatabaseHas('turnos_caja', ['id' => $nuevo, 'alertado_en' => null]);
        $this->travel(12)->hours();
        $this->revisar();
        $this->assertNotNull(DB::table('turnos_caja')->find($nuevo)->alertado_en);
        $this->assertDatabaseHas('turnos_caja', ['id' => $this->turno, 'alertado_en' => $fecha,
            'conteo_centimos' => 400, 'diferencia_centimos' => -100]);
    }

    public function test_cierre_antes_de_la_revision_no_produce_alerta_retroactiva(): void
    {
        $this->travel(16)->hours();
        $this->postJson("/api/caja/turnos/{$this->turno}/cerrar", ['conteo_centimos' => 500])->assertOk();
        $antes = (array) $this->turnoActual();
        $this->travel(1)->day();
        $this->revisar();
        $this->assertNull($this->turnoActual()->alertado_en);
        $this->assertSame($antes, (array) $this->turnoActual());
    }

    public function test_otro_cajero_no_ve_el_aviso_y_el_supervisor_no_puede_cerrar_el_turno_ajeno(): void
    {
        $supervisor = $this->empleado('Administrador');
        $cajero = $this->empleado('Cajero');
        $this->travel(12)->hours();
        $this->revisar();
        auth()->forgetGuards();
        $this->actingAs($cajero->usuario, 'web');
        $this->get('/dashboard')->assertOk()->assertDontSee('Revisión de caja pendiente');
        $this->get('/caja')->assertOk()->assertDontSee('Turno prolongado');
        $this->getJson('/caja/alertas')->assertOk()->assertJsonCount(0, 'turnos');
        $this->getJson('/api/caja/turnos?alertas=1')->assertOk()->assertJsonCount(0, 'data');
        auth()->forgetGuards();
        $this->actingAs($supervisor->usuario, 'web');
        $this->get('/dashboard')->assertOk()->assertSee('Revisión de caja pendiente');
        $this->get('/caja')->assertOk()->assertSee('Confirma con el cajero')->assertDontSee('Efectivo esperado');
        $this->getJson('/caja/alertas')->assertOk()->assertJsonCount(1, 'turnos');
        $this->post("/caja/{$this->turno}/cerrar", ['conteo' => '5'])->assertForbidden();
        $this->assertNull($this->turnoActual()->cerrado_en);
    }

    public function test_no_comparte_alertas_entre_organizaciones(): void
    {
        $this->travel(13)->hours();
        $this->revisar();
        $this->assertNotNull($this->turnoActual()->alertado_en);
        auth()->shouldUse('web');
        $this->post('/logout')->assertRedirect('/login');
        auth()->forgetGuards();
        $this->registrarPropietario('otracaja');
        $this->get('/dashboard')->assertOk()->assertDontSee('Revisión de caja pendiente');
        $this->getJson('/api/caja/turnos?alertas=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/dashboard/resumen')->assertOk()->assertJsonPath('alertas_caja', 0);
    }
}
