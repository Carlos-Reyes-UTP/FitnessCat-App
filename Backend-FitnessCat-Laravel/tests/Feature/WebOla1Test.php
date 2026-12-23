<?php

namespace Tests\Feature;

use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Socios\Models\Socio;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class WebOla1Test extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    public function test_campos_repetidos_comparten_nombre_pero_conservan_etiquetas_y_errores_independientes(): void
    {
        view()->share('errors', new ViewErrorBag);
        $html = $this->blade(<<<'BLADE'
            <x-ui.input name="dias" label="Primero" />
            <x-ui.select name="dias" label="Segundo" />
            <x-ui.input name="dias" label="Tercero" id="manual" />
            <x-ui.textarea name="dias" label="Cuarto" />
            BLADE);
        $documento = HTMLDocument::createFromString((string) $html, LIBXML_NOERROR);

        foreach (['dias', 'dias-2', 'manual', 'dias-3'] as $id) {
            $this->assertCount(1, $documento->querySelectorAll("label[for='{$id}']"));
            $this->assertCount(1, $documento->querySelectorAll("#{$id}[name=dias][aria-describedby~='{$id}-error']"));
            $this->assertCount(1, $documento->querySelectorAll("#{$id}-error"));
        }
    }

    public function test_login_dashboard_y_pos_tienen_encabezado_unico_y_salto_al_contenido(): void
    {
        $this->verificarEstructura('/login');
        $this->registrarPropietario('estructura');
        $this->verificarEstructura('/dashboard');
        $this->verificarEstructura('/pos');
    }

    private function verificarEstructura(string $ruta): void
    {
        $html = $this->get($ruta)->assertOk()->getContent();
        $documento = HTMLDocument::createFromString($html, LIBXML_NOERROR);

        $this->assertCount(1, $documento->querySelectorAll('h1'), $ruta);
        $this->assertCount(1, $documento->querySelectorAll('main#contenido-principal'), $ruta);
        $this->assertNotNull($documento->querySelector('nav[aria-label]'), $ruta);
        $this->assertNotNull($documento->querySelector('a[href="#contenido-principal"]'), $ruta);
    }

    public function test_landing_planes_saas_es_publica_y_lista_ofertas(): void
    {
        $pagina = $this->get('/planes-saas')
            ->assertOk()
            ->assertSee('Elige el plan ideal para tu gimnasio')
            ->assertSee('Nube (SaaS)')
            ->assertDontSee('14 días')
            ->assertDontSee('/registro');

        preg_match_all('/href="https:\/\/wa\.me\/51935460673\?text=([^"]+)"/', $pagina->getContent(), $enlaces);
        $mensajes = array_map('rawurldecode', $enlaces[1]);
        $this->assertCount(OfertaComercial::count(), $mensajes);
        foreach (['Nube', 'Local'] as $modalidad) {
            foreach (['Básico', 'Plus', 'Profesional'] as $plan) {
                $this->assertTrue(collect($mensajes)->contains(fn ($texto) => str_contains($texto, "plan {$plan} en modalidad {$modalidad}")));
            }
        }
        $this->get('/login')->assertOk()->assertSee('Explorar planes y precios')->assertDontSee('/registro');
        $this->get('/registro?oferta_id=1')->assertRedirect('/planes-saas');
        $this->post('/registro')->assertRedirect('/planes-saas');
    }

    public function test_verificacion_web_de_alta_pendiente_autentica_al_propietario(): void
    {
        $oferta = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'plus')->firstOrFail();

        $this->registrarWebVerificado([
            'nombre' => 'Carla Propietaria',
            'correo' => 'carla.ola1@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'contrasena_confirmation' => 'Secreto123!',
            'organizacion_nombre' => 'IronCat Ola1',
            'organizacion_identificador' => 'ironcat-ola1',
            'sede_nombre' => 'Sede Norte',
            'sede_codigo' => 'NOR',
            'oferta_id' => $oferta->id,
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticated();
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('IronCat Ola1')
            ->assertSee('Sede Norte');
    }

    public function test_perfil_permite_actualizar_datos_y_cambiar_contrasena(): void
    {
        $oferta = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'profesional')->firstOrFail();

        $this->registrarWebVerificado([
            'nombre' => 'Usuario Perfil',
            'correo' => 'perfil.ola1@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'contrasena_confirmation' => 'Secreto123!',
            'organizacion_nombre' => 'Gym Perfil',
            'organizacion_identificador' => 'gym-perfil-ola1',
            'sede_nombre' => 'Central',
            'sede_codigo' => 'CEN',
            'oferta_id' => $oferta->id,
        ])->assertRedirect('/dashboard');

        $this->get('/perfil')->assertOk()->assertSee('Usuario Perfil');

        $this->put('/perfil', [
            'nombre' => 'Usuario Actualizado',
            'correo' => 'perfil.ola1@fitnesscat.local',
        ])->assertRedirect();

        $this->assertDatabaseHas('usuarios', ['nombre' => 'Usuario Actualizado']);

        $this->post('/perfil/cambiar-contrasena', [
            'contrasena_actual' => 'Secreto123!',
            'contrasena_nueva' => 'NuevaClave456!',
            'contrasena_nueva_confirmation' => 'NuevaClave456!',
        ])->assertRedirect()->assertSessionHas('exito');
    }

    public function test_selector_de_sede_actualiza_sesion_y_rechaza_sede_ajena(): void
    {
        $oferta = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'profesional')->firstOrFail();

        $this->registrarWebVerificado([
            'nombre' => 'Admin Sedes',
            'correo' => 'sedes.ola1@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'contrasena_confirmation' => 'Secreto123!',
            'organizacion_nombre' => 'Gym Sedes',
            'organizacion_identificador' => 'gym-sedes-ola1',
            'sede_nombre' => 'Sede Uno',
            'sede_codigo' => 'S01',
            'oferta_id' => $oferta->id,
        ])->assertRedirect('/dashboard');

        $org = Organizacion::where('identificador', 'gym-sedes-ola1')->firstOrFail();
        $sedePropia = Sede::where('organizacion_id', $org->id)->firstOrFail();

        $otraOrg = Organizacion::create([
            'nombre' => 'Otra Org',
            'identificador' => 'otra-org-ola1',
            'moneda' => 'PEN',
        ]);
        $sedeAjena = Sede::create([
            'organizacion_id' => $otraOrg->id,
            'codigo' => 'AJN',
            'nombre' => 'Sede Ajena',
            'zona_horaria' => 'America/Lima',
        ]);

        $this->from('/dashboard')->post('/sedes/seleccionar', [
            'sede_id' => $sedePropia->id,
        ])->assertRedirect('/dashboard')->assertSessionHas('sede_activa_id', $sedePropia->id);

        $this->from('/dashboard')->post('/sedes/seleccionar', [
            'sede_id' => $sedeAjena->id,
        ])->assertRedirect('/dashboard')->assertSessionHas('error');
    }

    public function test_funcion_de_plan_faltante_muestra_pantalla_mejora_tu_plan(): void
    {
        Route::middleware(['web', 'auth', 'organizacion', 'funcion:funcion_inexistente_demo'])
            ->get('/_test-plan-requerido', static fn () => 'ok');

        $oferta = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'basico')->firstOrFail();

        $this->registrarWebVerificado([
            'nombre' => 'Plan Basico',
            'correo' => 'plan.ola1@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'contrasena_confirmation' => 'Secreto123!',
            'organizacion_nombre' => 'Gym Basico',
            'organizacion_identificador' => 'gym-basico-ola1',
            'sede_nombre' => 'Principal',
            'sede_codigo' => 'PRI',
            'oferta_id' => $oferta->id,
        ])->assertRedirect('/dashboard');

        $this->get('/_test-plan-requerido')
            ->assertStatus(403)
            ->assertSee('Mejora tu licencia para usar esta herramienta')
            ->assertSee('Funcion inexistente demo');
    }

    public function test_aislamiento_multitenant_oculta_registros_de_otra_organizacion(): void
    {
        $otraOrg = Organizacion::create([
            'nombre' => 'Org Secreta',
            'identificador' => 'org-secreta-ola1',
            'moneda' => 'PEN',
        ]);
        Socio::create([
            'organizacion_id' => $otraOrg->id,
            'numero_socio' => 'SEC-999',
            'nombre_completo' => 'Socio Secreto Otra Org',
            'fecha_alta' => '2026-01-01',
        ]);

        $oferta = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'profesional')->firstOrFail();
        $this->registrarWebVerificado([
            'nombre' => 'Owner A',
            'correo' => 'ownera.ola1@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'contrasena_confirmation' => 'Secreto123!',
            'organizacion_nombre' => 'Org A',
            'organizacion_identificador' => 'org-a-ola1',
            'sede_nombre' => 'Central',
            'sede_codigo' => 'CEN',
            'oferta_id' => $oferta->id,
        ])->assertRedirect('/dashboard');

        Route::middleware(['web', 'auth', 'organizacion'])
            ->get('/_test-scope-socios', static fn () => response()->json(Socio::pluck('numero_socio')->all()));

        $this->getJson('/_test-scope-socios')
            ->assertOk()
            ->assertJsonMissing(['SEC-999']);
    }
}
