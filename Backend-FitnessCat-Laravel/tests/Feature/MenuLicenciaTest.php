<?php

namespace Tests\Feature;

use App\Modules\Membresias\Services\PlanComercialService;
use App\Support\Menu;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MenuLicenciaTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    public function test_el_panel_no_consulta_el_contrato_por_cada_entrada_del_menu(): void
    {
        $this->registrarPropietario('menu');
        DB::enableQueryLog();
        $this->get('/dashboard')->assertOk()->assertSee('Gym menu');
        $consultas = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        // La licencia y las dos comprobaciones del controlador pueden buscar contrato local y nube.
        $contratos = $consultas->filter(fn (string $sql): bool => str_contains($sql, 'from "contratos_servicio"'));
        $this->assertNotEmpty($contratos);
        $this->assertLessThanOrEqual(6, $contratos->count());
    }

    public function test_al_cambiar_de_sesion_el_menu_no_conserva_el_plan_anterior(): void
    {
        $this->registrarPropietario('menu-uno');
        $this->get('/dashboard')->assertOk()->assertSee('Gym menu-uno')->assertSee('Recepción QR');
        $this->post('/logout')->assertRedirect('/login');

        $segunda = $this->registrarPropietario('menu-dos');
        DB::table('contratos_servicio')->where('organizacion_id', $segunda->id)->delete();
        $this->get('/dashboard')->assertOk()->assertSee('Gym menu-dos')
            ->assertDontSee('Gym menu-uno')->assertDontSee('Recepción QR');
    }

    public function test_solo_reutiliza_la_licencia_del_get_de_la_misma_organizacion(): void
    {
        $plan = $this->createMock(PlanComercialService::class);
        $plan->expects($this->exactly(2))->method('tieneFuncion')->willReturn(false);
        $request = Request::create('/dashboard');
        $request->attributes->set('organizacion_actual_id', 1);
        $request->attributes->set('estado_licencia_organizacion_id', 1);
        $request->attributes->set('estado_licencia', ['funciones' => ['ventas']]);
        $menu = new Menu($request, $plan);

        $this->assertTrue($menu->tieneFuncion('ventas'));
        $this->assertFalse($menu->tieneFuncion('socios'));
        $request->attributes->set('organizacion_actual_id', 2);
        $this->assertFalse($menu->tieneFuncion('ventas'));
        $request->attributes->set('organizacion_actual_id', 1);
        $request->setMethod('POST');
        $this->assertFalse($menu->tieneFuncion('ventas'));
    }
}
