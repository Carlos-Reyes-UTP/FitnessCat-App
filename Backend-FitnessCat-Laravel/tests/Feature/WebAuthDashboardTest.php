<?php

namespace Tests\Feature;

use App\Modules\Membresias\Models\OfertaComercial;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WebAuthDashboardTest extends TestCase
{
    use DatabaseTransactions;

    private function registrarOrganizacion(): void
    {
        $oferta = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'profesional')->firstOrFail();

        $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Web Propietario',
            'correo' => 'web.test@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'organizacion_nombre' => 'Gym Web',
            'organizacion_identificador' => 'gym-web-test',
            'oferta_id' => $oferta->id,
        ])->assertCreated();
    }

    public function test_login_se_muestra_a_invitados_y_dashboard_redirige_a_login(): void
    {
        $this->get('/login')->assertOk()->assertSee('Iniciar sesión');
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_credenciales_invalidas_muestran_error(): void
    {
        $this->registrarOrganizacion();

        $this->from('/login')->post('/login', [
            'correo' => 'web.test@fitnesscat.local',
            'contrasena' => 'incorrecta',
        ])->assertRedirect('/login')->assertSessionHasErrors('correo');

        $this->assertGuest();
    }

    public function test_login_web_con_sesion_y_acceso_al_dashboard(): void
    {
        $this->registrarOrganizacion();

        $this->post('/login', [
            'correo' => 'web.test@fitnesscat.local',
            'contrasena' => 'Secreto123!',
        ])->assertRedirect('/dashboard');

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Socios activos')
            ->assertSee('Gym Web');

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_la_api_sigue_respondiendo_json_sin_sesion(): void
    {
        $this->getJson('/api/organizacion')->assertStatus(401);
    }
}
