<?php

namespace Tests\Feature;

use App\Modules\Membresias\Models\Membresia;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Models\Plan;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Socios\Models\Socio;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WebFase3Test extends TestCase
{
    use DatabaseTransactions;

    private function registrarPropietario(string $sufijo = 'f3'): Organizacion
    {
        $oferta = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'profesional')->firstOrFail();

        $this->registrarWebVerificado([
            'nombre' => "Owner {$sufijo}",
            'correo' => "owner.{$sufijo}@fitnesscat.local",
            'contrasena' => 'Secreto123!',
            'contrasena_confirmation' => 'Secreto123!',
            'organizacion_nombre' => "Gym {$sufijo}",
            'organizacion_identificador' => "gym-{$sufijo}",
            'sede_nombre' => 'Sede Centro',
            'sede_codigo' => 'CEN',
            'oferta_id' => $oferta->id,
        ])->assertRedirect('/dashboard');

        return Organizacion::where('identificador', "gym-{$sufijo}")->firstOrFail();
    }

    public function test_planes_del_gimnasio_se_crean_editan_y_retiran(): void
    {
        $org = $this->registrarPropietario('planes');

        $this->get('/planes')->assertOk()->assertSee('Planes y tarifas del gimnasio');

        $this->post('/planes', [
            'nombre' => 'Mensualidad VIP',
            'duracion' => 1,
            'unidad' => 'mes',
            'precio' => '120.50',
        ])->assertRedirect()->assertSessionHas('exito');

        $plan = Plan::where('organizacion_id', $org->id)->where('nombre', 'Mensualidad VIP')->firstOrFail();
        $this->assertSame(12050, $plan->precio_centimos);

        $this->put("/planes/{$plan->id}", [
            'nombre' => 'Mensualidad VIP Plus',
            'duracion' => 30,
            'unidad' => 'dia',
            'precio' => '130.00',
        ])->assertRedirect()->assertSessionHas('exito');

        $this->assertSame(13000, $plan->fresh()->precio_centimos);

        $this->patch("/planes/{$plan->id}/estado")->assertRedirect()->assertSessionHas('exito');
        $this->assertNotNull($plan->fresh()->retirado_en);
    }

    public function test_socios_ficha_y_carnet_qr_funcionan(): void
    {
        $org = $this->registrarPropietario('socios');

        $this->post('/socios', [
            'numero_socio' => 'SOC-100',
            'nombre_completo' => 'Valeria Torres',
            'telefono' => '999888777',
            'correo' => 'valeria@test.local',
        ])->assertRedirect();

        $socio = Socio::where('organizacion_id', $org->id)->where('numero_socio', 'SOC-100')->firstOrFail();

        $this->get('/socios')->assertOk()->assertSee('Valeria Torres');
        $this->get("/socios/{$socio->id}")->assertOk()->assertSee('Credencial QR');

        $this->get("/socios/{$socio->id}/qr")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_membresias_y_control_de_acceso_qr_funcionan(): void
    {
        $org = $this->registrarPropietario('acceso');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();

        $plan = Plan::create([
            'organizacion_id' => $org->id,
            'nombre' => 'Pase 30 días',
            'duracion' => 30,
            'unidad' => 'dia',
            'precio_centimos' => 8000,
        ]);

        $socioSinPlan = Socio::create([
            'organizacion_id' => $org->id,
            'numero_socio' => '001',
            'nombre_completo' => 'Socio Sin Plan',
            'fecha_alta' => '2026-01-01',
        ]);

        $socioConPlan = Socio::create([
            'organizacion_id' => $org->id,
            'numero_socio' => '002',
            'nombre_completo' => 'Lucía Vega',
            'fecha_alta' => '2026-01-01',
        ]);

        // Acceso rechazado sin membresía
        $this->post('/acceso/registrar', [
            'sede_id' => $sede->id,
            'busqueda' => '001',
        ])->assertRedirect()->assertSessionHas('ultimo_acceso', fn ($u) => $u['resultado'] === 'rechazado');

        // Asignar membresía al socio 002
        $this->post('/membresias', [
            'sede_id' => $sede->id,
            'socio_id' => $socioConPlan->id,
            'plan_id' => $plan->id,
            'periodos' => 1,
        ])->assertRedirect()->assertSessionHas('exito');

        $this->get('/membresias')->assertOk()->assertSee('Lucía Vega')->assertSee('Vigente');
        $this->abonarParaIngreso(Membresia::where('socio_id', $socioConPlan->id)->sole()->id);
        $this->get('/socios')->assertOk()->assertSee('Pase 30 días')->assertSee('Vigente');
        $this->get("/socios/{$socioConPlan->id}")->assertOk()->assertSee('Pase 30 días');

        // Acceso permitido usando formato QR
        $this->post('/acceso/registrar', [
            'sede_id' => $sede->id,
            'busqueda' => "FITNESSCAT:SOCIO:{$org->id}:002",
        ])->assertRedirect()->assertSessionHas('ultimo_acceso', fn ($u) => $u['resultado'] === 'permitido');

        $this->get('/acceso')->assertOk()->assertSee('Lucía Vega');
        $this->get('/accesos')->assertOk()->assertSee('Lucía Vega');

        $membresia = Membresia::where('organizacion_id', $org->id)->where('socio_id', $socioConPlan->id)->firstOrFail();
        $this->patch("/membresias/{$membresia->id}/cancelar")->assertRedirect()->assertSessionHas('exito');
        $this->assertNotNull($membresia->fresh()->cancelado_en);
        // Simular flujo real: abrir /socios, cargar imagen /qr y luego asignar membresía
        $this->get('/socios')->assertOk();
        $this->get("/socios/{$socioSinPlan->id}/qr")->assertOk();
        $this->post('/membresias', [
            'sede_id' => $sede->id,
            'socio_id' => $socioSinPlan->id,
            'plan_id' => $plan->id,
            'periodos' => 1,
        ])->assertRedirect(route('socios.index'))->assertSessionHas('exito');
    }
}
