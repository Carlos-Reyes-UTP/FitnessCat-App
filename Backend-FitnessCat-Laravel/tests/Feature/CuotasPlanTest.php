<?php

namespace Tests\Feature;

use App\Modules\Membresias\Models\ContratoServicio;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Services\CuotasService;
use App\Modules\Membresias\Services\LicenciaLocalService;
use App\Modules\Membresias\Services\PlanComercialService;
use App\Modules\Membresias\Services\SuscripcionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CuotasPlanTest extends TestCase
{
    use DatabaseTransactions, LeeInvitaciones, RegistraGymUi;

    private ContratoServicio $contrato;

    private string $ruta;

    private int $org;

    private array $empleado;

    private array $punto;

    private array $sede = ['codigo' => 'SUR', 'nombre' => 'Sur', 'zona_horaria' => 'America/Lima'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['fitnesscat.modalidad' => 'nube', 'mail.default' => 'array']);
        $this->travelTo(Carbon::parse('2027-01-01 12:00:00 UTC'));
        $gym = $this->registrarPropietario('cuotas');
        $this->org = $gym->id;
        $this->contrato = $gym->contratosServicio()->sole();
        $this->ruta = "/plataforma/{$this->org}/{$this->contrato->id}";
        config(['fitnesscat.administradores' => [auth()->id()]]);
        $rol = DB::table('roles')->where('organizacion_id', $this->org)->where('nombre', 'Entrenador')->value('id');
        $pv = DB::table('puntos_venta')->where('organizacion_id', $this->org)->sole();
        $this->empleado = ['nombre' => 'Ana Ruiz', 'correo' => 'ana.cuota@example.test', 'contrasena' => 'Secreto123!',
            'asignaciones' => [['rol_id' => $rol, 'sede_id' => $pv->sede_id]]];
        $this->punto = ['sede_id' => $pv->sede_id, 'area_id' => $pv->area_id, 'nombre' => 'Otra caja',
            'vende_productos' => false, 'vende_membresias' => true];
    }

    private function revision(array $limites, string $nivel = 'profesional', string $modalidad = 'nube'): OfertaComercial
    {
        $ofertas = OfertaComercial::where('modalidad', $modalidad)->where('nivel', $nivel)->orderByDesc('revision');
        $actual = $ofertas->firstOrFail();
        $this->post("/plataforma/ofertas/{$actual->id}/revision", $limites + [
            'alta_centimos' => 2000, 'mensualidad_centimos' => 9900,
        ])->assertSessionHas('exito');

        return $ofertas->firstOrFail();
    }

    private function pagar(int $oferta, string $inicio, string $fin, string $codigo): void
    {
        $this->post($this->ruta.'/periodos', ['oferta_id' => $oferta, 'fecha_inicio' => $inicio,
            'fin_exclusivo' => $fin, 'comprobante' => $codigo, 'cuota_centimos' => 1])->assertSessionHas('exito');
    }

    private function plan(): array
    {
        return app(PlanComercialService::class)->resumen($this->org);
    }

    public function test_reduccion_al_renovar_con_excesos_preserva_datos_y_precios(): void
    {
        $inicial = $this->contrato->ofertaInicial;
        $this->assertSame(['sedes' => null, 'personal' => null, 'puntos_venta' => null], $this->plan()['limites']);
        $this->pagar($inicial->id, '2027-01-01', '2027-02-01', 'PER-1');
        $this->postJson('/api/sedes', $this->sede)->assertCreated();
        $this->postJson('/api/personal', $this->empleado)->assertCreated();
        $destino = $this->revision(['limite_sedes' => 1, 'limite_personal' => 1, 'limite_puntos_venta' => 1], 'basico');
        $this->post($this->ruta.'/cambio-plan', ['oferta_id' => $destino->id])->assertSessionHas('exito');
        $this->get('/plataforma')->assertOk()->assertSee('Retirar cambio')->assertSee('Exceso de 1');
        $this->get('/suscripcion')->assertOk()->assertSee('Pendiente de renovación');
        $this->post($this->ruta.'/periodos', ['oferta_id' => $destino->id, 'fecha_inicio' => '2027-01-20',
            'fin_exclusivo' => '2027-02-20', 'comprobante' => 'ANTES'])->assertSessionHas('error');
        $this->post($this->ruta.'/periodos', ['oferta_id' => $inicial->id, 'fecha_inicio' => '2027-02-01',
            'fin_exclusivo' => '2027-03-01', 'comprobante' => 'OTRO'])->assertSessionHas('error');
        $this->pagar($destino->id, '2027-02-01', '2027-03-01', 'PER-2');
        $this->assertNull($this->contrato->refresh()->oferta_renovacion_id);
        $this->post($this->ruta.'/periodos', ['oferta_id' => $destino->id, 'fecha_inicio' => '2027-02-01',
            'fin_exclusivo' => '2027-03-01', 'comprobante' => 'PER-2'])->assertSessionHasErrors('comprobante');
        $this->travelTo(Carbon::parse('2027-02-01 04:59:59 UTC'));
        $this->assertSame('profesional', $this->plan()['nivel']);
        $this->get('/suscripcion')->assertOk()->assertSee('Renovación pagada');
        $this->travel(1)->second();
        $this->assertSame('basico', $this->plan()['nivel']);
        $this->assertSame(1, $this->plan()['limites']['personal']);
        $this->assertSame(['sedes' => 2, 'personal' => 2, 'puntos_venta' => 2], app(CuotasService::class)->uso($this->org));
        $this->assertSame(2, $this->contrato->periodos()->count());
        $this->assertDatabaseHas('periodos_servicio', ['comprobante' => 'PER-1', 'cuota_centimos' => $inicial->mensualidad_centimos]);
        $this->assertDatabaseHas('periodos_servicio', ['comprobante' => 'PER-2', 'cuota_centimos' => 9900, 'alta_centimos' => 0]);
        $this->get('/suscripcion')->assertOk()->assertSee('Exceso de 1');
        $this->postJson('/api/sedes', ['codigo' => 'OTRA'] + $this->sede)->assertForbidden();
    }

    public function test_cuotas_por_revision_controlan_altas_reactivaciones_e_invitaciones(): void
    {
        $oferta = $this->revision(['limite_sedes' => 2, 'limite_personal' => 2, 'limite_puntos_venta' => 2]);
        $this->assertNull($this->plan()['limites']['personal']);
        $this->pagar($oferta->id, '2027-01-15', '2027-02-15', 'LIM');
        $this->travel(14)->days();
        $this->post('/personal/invitaciones', ['correo' => 'invitada@example.test', 'asignaciones' => $this->empleado['asignaciones']])->assertSessionHas('exito');
        $token = $this->token('invitada@example.test');
        $ana = $this->postJson('/api/personal', $this->empleado)->assertCreated()->json('id');
        $this->postJson('/api/invitaciones/aceptar', ['token' => $token, 'nombre' => 'Invitada',
            'contrasena' => 'Secreto123!', 'contrasena_confirmation' => 'Secreto123!'])->assertUnprocessable()->assertJsonValidationErrors('cuota');
        $this->assertDatabaseMissing('usuarios', ['correo' => 'invitada@example.test']);
        $otra = ['correo' => 'otra@example.test'] + $this->empleado;
        $this->postJson('/api/personal', $otra)->assertUnprocessable()->assertJsonValidationErrors('cuota');
        $this->patchJson("/api/personal/$ana/estado", ['activo' => false])->assertOk();
        $this->postJson('/api/personal', $otra)->assertCreated();
        $this->patchJson("/api/personal/$ana/estado", ['activo' => true])->assertUnprocessable()->assertJsonValidationErrors('cuota');
        $id = $this->postJson('/api/puntos-venta', $this->punto)->assertCreated()->json('id');
        $this->post('/sedes', $this->sede)->assertSessionHasErrors('cuota');
        $this->assertDatabaseMissing('sedes', ['organizacion_id' => $this->org, 'codigo' => 'SUR']);
        $this->patchJson("/api/puntos-venta/$id/estado", ['activo' => false])->assertOk();
        $this->postJson('/api/sedes', $this->sede)->assertCreated();
        $this->patch("/puntos-venta/$id/estado")->assertSessionHasErrors('cuota');
        $this->postJson('/api/puntos-venta', ['nombre' => 'Tercera'] + $this->punto)->assertUnprocessable()->assertJsonValidationErrors('cuota');
        $this->postJson('/api/sedes', ['codigo' => 'NOR', 'nombre' => 'Norte'] + $this->sede)->assertUnprocessable()->assertJsonValidationErrors('cuota');
        $this->getJson('/api/organizacion')->assertOk()->assertJsonPath('plan.limites.personal', 2);
    }

    public function test_cambio_pendiente_no_genera_cobro_y_se_puede_retirar_solo_desde_la_central(): void
    {
        $destino = OfertaComercial::where('nivel', 'basico')->where('modalidad', 'nube')->firstOrFail();
        $ruta = $this->ruta.'/cambio-plan';
        $datos = ['oferta_id' => $destino->id];
        $admin = auth()->id();
        config(['fitnesscat.administradores' => []]);
        $this->post($ruta, $datos)->assertForbidden();
        config(['fitnesscat.administradores' => [$admin]]);
        $this->post($ruta, ['oferta_id' => OfertaComercial::where('modalidad', 'local')->value('id')])->assertSessionHas('error');
        $this->post($ruta, $datos)->assertSessionHas('exito');
        $this->post($ruta, $datos)->assertSessionHas('error');
        $this->assertSame(0, $this->contrato->periodos()->count());
        $this->delete($ruta, $datos)->assertSessionHas('exito');
        $this->assertNull($this->contrato->refresh()->oferta_renovacion_id);
        $this->post($ruta, $datos)->assertSessionHas('exito');
        $this->travel(15)->days();
        $this->assertTrue($this->plan()['modo_solo_lectura']);
        $this->assertSame('profesional', $this->plan()['nivel']);
        app(SuscripcionService::class)->cancelarContrato($this->contrato, null, '2027-01-16');
        $this->assertNull($this->contrato->refresh()->oferta_renovacion_id);
        $this->post($ruta, $datos)->assertSessionHas('error');
    }

    public function test_mejora_en_la_siguiente_renovacion_y_aislamiento_de_contratos(): void
    {
        $basico = OfertaComercial::where('nivel', 'basico')->where('modalidad', 'nube')->firstOrFail();
        $this->pagar($basico->id, '2027-01-15', '2027-02-15', 'INICIO');
        $this->travel(14)->days();
        $destino = $this->contrato->oferta_inicial_id;
        $this->post('/plataforma/1/'.$this->contrato->id.'/cambio-plan', ['oferta_id' => $destino])->assertNotFound();
        $this->post($this->ruta.'/cambio-plan', ['oferta_id' => $destino])->assertSessionHas('exito');
        $this->pagar($destino, '2027-02-15', '2027-03-15', 'MEJORA');
        $this->assertSame('basico', $this->plan()['nivel']);
        $this->assertNotContains('multiples_sedes', $this->plan()['funciones']);
        $this->travelTo(Carbon::parse('2027-02-15 05:00:00 UTC'));
        $this->assertContains('multiples_sedes', $this->plan()['funciones']);
        $this->assertDatabaseHas('periodos_servicio', ['comprobante' => 'MEJORA', 'alta_centimos' => 0,
            'cuota_centimos' => $this->contrato->ofertaInicial->mensualidad_centimos]);
    }

    public function test_api_reserva_revision_y_rechaza_cuotas_invalidas_sin_alterar_plan_actual(): void
    {
        $oferta = $this->contrato->ofertaInicial;
        $this->post("/plataforma/ofertas/{$oferta->id}/revision", ['limite_personal' => 0, 'limite_sedes' => -1,
            'alta_centimos' => 0, 'mensualidad_centimos' => 100])->assertSessionHasErrors(['limite_personal', 'limite_sedes']);
        $primera = $this->revision(['limite_personal' => 2]);
        $ruta = "/api/suscripcion/contratos/{$this->contrato->id}/cambio-plan";
        config(['fitnesscat.administradores' => []]);
        $this->postJson($ruta, ['oferta_id' => $primera->id])->assertForbidden();
        config(['fitnesscat.administradores' => [auth()->id()]]);
        $this->postJson($ruta, ['oferta_id' => $primera->id])->assertOk()->assertJsonPath('inicio_minimo', '2027-01-15');
        $segunda = $this->revision(['limite_personal' => null]);
        $this->assertNull($segunda->limite_personal);
        $this->assertNull($this->plan()['limites']['personal']);
        $this->deleteJson($ruta, ['oferta_id' => $segunda->id])->assertUnprocessable();
        $this->deleteJson($ruta, ['oferta_id' => $primera->id])->assertOk()->assertJsonPath('oferta_renovacion_id', null);
        $this->postJson($ruta, ['oferta_id' => $primera->id])->assertUnprocessable();
    }

    public function test_licencia_offline_respeta_los_limites_firmados(): void
    {
        $oferta = $this->revision(['limite_personal' => 1], 'plus', 'local');
        $servicio = app(SuscripcionService::class);
        $contrato = $servicio->crearContrato($this->org, ['modalidad' => 'local', 'sede_id' => $this->punto['sede_id'],
            'oferta_inicial_id' => $oferta->id], '2027-01-01');
        $resultado = $servicio->emitirLicenciaLocal($contrato, 'PC-TEST', 1);
        config(['fitnesscat.modalidad' => 'local', 'fitnesscat.instalacion' => 'PC-TEST']);
        app(LicenciaLocalService::class)->activarClave($this->contrato->organizacion, $resultado['clave_firmada']);
        $this->assertSame(1, $this->plan()['limites']['personal']);
        $this->get('/licencia')->assertOk()->assertSee('Sin cupo disponible');
        $this->postJson('/api/personal', $this->empleado)->assertUnprocessable()->assertJsonValidationErrors('cuota');
    }
}
