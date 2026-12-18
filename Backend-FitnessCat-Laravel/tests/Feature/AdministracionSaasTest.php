<?php

namespace Tests\Feature;

use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Services\LicenciaFirmaService;
use App\Modules\Membresias\Services\PlanComercialService;
use App\Modules\Membresias\Services\SuscripcionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdministracionSaasTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['fitnesscat.modalidad' => 'nube', 'fitnesscat.administradores' => []]);
    }

    public function test_propietario_no_administra_la_plataforma_ni_autoriza_sus_pagos(): void
    {
        $org = $this->registrarPropietario('privilegios');
        $id = $org->contratosServicio()->firstOrFail()->id;
        $this->postJson("/api/suscripcion/contratos/$id/periodos", [])->assertForbidden();
        $this->post('/suscripcion/contratos', [])->assertForbidden();
        $this->get('/plataforma')->assertForbidden();
        $this->get('/suscripcion')->assertOk();
        $this->postJson("/api/suscripcion/contratos/$id/licencia-local", [])->assertForbidden();
    }

    public function test_suspension_y_reactivacion_sin_cambiar_el_contrato(): void
    {
        $org = $this->registrarPropietario('plataforma');
        config(['fitnesscat.administradores' => [auth()->id()]]);
        $this->get('/plataforma')->assertOk()->assertSee($org->nombre);
        $this->patch("/plataforma/{$org->id}", ['suspender' => 1])->assertSessionHas('exito');
        $this->getJson('/api/organizacion')->assertForbidden();
        $this->get('/suscripcion')->assertOk();
        $this->patch("/plataforma/{$org->id}", ['suspender' => 0])->assertSessionHas('exito');
        $this->getJson('/api/organizacion')->assertOk();
    }

    public function test_contrato_local_no_amplia_funciones_de_nube(): void
    {
        $org = $this->registrarPropietario('aislamiento');
        $this->local($org);
        $this->assertSame('nube', app(PlanComercialService::class)->resumen($org->id)['modalidad']);
    }

    private function local($org)
    {
        return app(SuscripcionService::class)->crearContrato($org->id, ['modalidad' => 'local', 'sede_id' => $org->sedes()->firstOrFail()->id,
            'oferta_inicial_id' => OfertaComercial::where('modalidad', 'local')->where('nivel', 'basico')->firstOrFail()->id], now('America/Lima')->toDateString());
    }

    private function clave($org, int $version = 2, string $pc = 'PC-01', int $dias = 5): string
    {
        config(['fitnesscat.modalidad' => 'nube']);
        try {
            return app(LicenciaFirmaService::class)->firmar(['organizacion_identificador' => $org->identificador, 'identificador_instalacion' => $pc,
                'numero_version' => $version, 'nivel' => 'basico', 'funciones' => ['socios'], 'expira_en' => now('America/Lima')->addDays($dias)->toDateString()]);
        } finally {
            config(['fitnesscat.modalidad' => 'local']);
        }
    }

    public function test_licencia_limita_funciones_y_rechaza_retroceso_y_otra_instalacion(): void
    {
        $org = $this->registrarPropietario('instalacion');
        config(['fitnesscat.modalidad' => 'local', 'fitnesscat.instalacion' => 'PC-01']);
        $this->post('/licencia', ['clave_licencia' => $this->clave($org)])->assertSessionHas('exito');
        $this->assertSame(['socios'], app(PlanComercialService::class)->funcionesActivas($org->id));
        $this->post('/licencia', ['clave_licencia' => $this->clave($org, 1)])->assertSessionHas('error');
        $this->post('/licencia', ['clave_licencia' => $this->clave($org, 3, 'PC-02')])->assertSessionHas('error');
        $this->get('/plataforma')->assertNotFound();
    }

    public function test_vencimiento_local_bloquea_api_y_admite_renovacion(): void
    {
        $org = $this->registrarPropietario('caducidad');
        config(['fitnesscat.modalidad' => 'local', 'fitnesscat.instalacion' => 'PC-01']);
        $this->post('/licencia', ['clave_licencia' => $this->clave($org, 2, 'PC-01', -1)])->assertSessionHas('exito');
        $this->postJson('/api/socios', [])->assertForbidden();
        $this->getJson('/api/socios')->assertOk();
        $this->post('/licencia', ['clave_licencia' => $this->clave($org, 3)])->assertSessionHas('exito');
        $this->postJson('/api/socios', [])->assertUnprocessable();
    }

    public function test_prueba_vencida_no_permite_escritura_en_nube(): void
    {
        $this->registrarPropietario('finprueba');
        $this->travel(15)->days();
        $this->putJson('/api/organizacion', ['nombre' => 'Cambio'])->assertForbidden();
        $this->get('/suscripcion')->assertOk();
    }

    public function test_periodo_futuro_no_se_activa_antes_de_tiempo(): void
    {
        $org = $this->registrarPropietario('futuro');
        $contrato = $this->local($org);
        $servicio = app(SuscripcionService::class);
        $servicio->registrarPeriodo($contrato, ['oferta_id' => OfertaComercial::where('modalidad', 'local')->where('nivel', 'profesional')->firstOrFail()->id,
            'fecha_inicio' => now()->addDays(30)->toDateString(), 'fin_exclusivo' => now()->addDays(60)->toDateString(), 'dia_facturacion' => 1, 'comprobante' => 'FUTURO-1'], auth()->id());
        $resultado = $servicio->emitirLicenciaLocal($contrato, 'PC-01', 1);
        $this->assertSame('basico', $resultado['payload']['nivel']);
        $this->assertSame($contrato->fin_prueba_exclusivo->copy()->subDay()->toDateString(), $resultado['expira_en']);
    }

    public function test_ciclo_pagado_gracia_lectura_suspension_y_renovacion(): void
    {
        $org = $this->registrarPropietario('renovacion');
        config(['fitnesscat.administradores' => [auth()->id()], 'fitnesscat.gracia_dias' => 3, 'fitnesscat.lectura_dias' => 7]);
        $contrato = $org->contratosServicio()->firstOrFail();
        $ruta = "/plataforma/{$org->id}/{$contrato->id}/periodos";
        $inicio = now('America/Lima')->startOfDay();
        $datos = ['oferta_id' => $contrato->oferta_inicial_id, 'fecha_inicio' => $inicio->toDateString(), 'fin_exclusivo' => $inicio->copy()->addMonth()->toDateString(), 'comprobante' => 'CICLO-01'];
        $this->post($ruta, $datos)->assertSessionHas('exito');
        $this->post($ruta, ['comprobante' => 'CICLO-02'] + $datos)->assertSessionHas('error');
        $this->assertSame(1, $contrato->periodos()->count());
        $plan = app(PlanComercialService::class);
        $this->travelTo($inicio->copy()->addMonth());
        $this->assertSame('gracia', $plan->resumen($org->id)['estado']);
        $this->travel(3)->days();
        $this->assertSame('solo_lectura', $plan->resumen($org->id)['estado']);
        $this->getJson('/api/organizacion')->assertOk();
        $this->putJson('/api/organizacion', [])->assertForbidden();
        $this->travel(7)->days();
        $this->getJson('/api/organizacion')->assertForbidden();
        $this->post($ruta, ['comprobante' => 'CICLO-03', 'fecha_inicio' => now('America/Lima')->toDateString(),
            'fin_exclusivo' => now('America/Lima')->addMonth()->toDateString()] + $datos)->assertSessionHas('exito');
        $this->assertSame('vigente', $plan->resumen($org->id)['estado']);
        $this->getJson('/api/organizacion')->assertOk();
    }

    public function test_emision_revocacion_y_separacion_de_organizaciones(): void
    {
        $org = $this->registrarPropietario('control');
        config(['fitnesscat.administradores' => [auth()->id()]]);
        $contrato = $this->local($org);
        $ruta = "/plataforma/{$org->id}/{$contrato->id}/licencia";
        $datos = ['instalacion' => 'PC-SUC-01', 'version' => 1];
        $this->post('/plataforma/'.($org->id + 10000)."/{$contrato->id}/licencia", $datos)->assertNotFound();
        $archivo = $this->post($ruta, $datos)->assertOk()->streamedContent();
        $this->assertTrue(app(LicenciaFirmaService::class)->verificar($archivo)['valida']);
        $this->post($ruta, $datos)->assertSessionHas('error');
        $this->delete($ruta)->assertSessionHas('exito');
        $this->assertNull(app(SuscripcionService::class)->generarClaveFirmadaParaContrato($contrato->fresh()));
        $this->post($ruta, ['version' => 2] + $datos)->assertOk();
    }

    public function test_revision_conserva_precio_y_funciones_del_contrato(): void
    {
        $org = $this->registrarPropietario('tarifas');
        config(['fitnesscat.administradores' => [auth()->id()]]);
        $original = $org->contratosServicio()->firstOrFail()->ofertaInicial;
        $precio = $original->mensualidad_centimos;
        $this->post("/plataforma/ofertas/{$original->id}/revision", ['alta_centimos' => 0, 'mensualidad_centimos' => $precio + 100])->assertSessionHas('exito');
        $nueva = OfertaComercial::where('modalidad', 'nube')->where('nivel', $original->nivel)->orderByDesc('revision')->firstOrFail();
        $this->assertSame($precio + 100, $nueva->mensualidad_centimos);
        $this->assertSame($precio, $original->fresh()->mensualidad_centimos);
        $this->assertEqualsCanonicalizing($original->funciones->pluck('funcion')->all(), $nueva->funciones->pluck('funcion')->all());
    }

    public function test_retroceso_del_reloj_y_perdida_del_archivo_bloquean_escritura(): void
    {
        $org = $this->registrarPropietario('reloj');
        config(['fitnesscat.modalidad' => 'local', 'fitnesscat.instalacion' => 'PC-01']);
        $this->post('/licencia', ['clave_licencia' => $this->clave($org)])->assertSessionHas('exito');
        $this->travel(-1)->days();
        $this->putJson('/api/organizacion', [])->assertForbidden();
        $this->travelBack();
        Storage::disk('local')->delete("licencias/org_{$org->id}.json");
        $this->putJson('/api/organizacion', [])->assertForbidden();
    }

    public function test_instalacion_local_no_firma_licencias(): void
    {
        config(['fitnesscat.modalidad' => 'local']);
        $this->expectException(\InvalidArgumentException::class);
        app(LicenciaFirmaService::class)->firmar([]);
    }
}
