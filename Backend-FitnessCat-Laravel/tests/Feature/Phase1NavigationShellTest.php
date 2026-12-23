<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\Rol;
use App\Modules\Membresias\Services\LicenciaFirmaService;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class Phase1NavigationShellTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private function crearStaffYEntrar(Organizacion $org, string $rolNombre, string $correo): void
    {
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $rol = Rol::where('organizacion_id', $org->id)->where('nombre', $rolNombre)->firstOrFail();

        $this->post('/personal', [
            'nombre' => "{$rolNombre} Demo",
            'correo' => $correo,
            'contrasena' => 'Secreto123!',
            'rol_id' => $rol->id,
            'sede_ids' => [$sede->id],
        ])->assertRedirect()->assertSessionHas('exito');

        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', [
            'correo' => $correo,
            'contrasena' => 'Secreto123!',
        ])->assertRedirect('/dashboard');
    }

    public function test_owner_sees_four_role_aligned_groups_unified_equipo_and_config_subnavs(): void
    {
        config(['fitnesscat.modalidad' => 'nube']);
        $this->registrarPropietario('p1-nav');

        $dashboard = $this->get('/dashboard')->assertOk();
        $dashboard->assertSee('Operación')
            ->assertSee('Gestión')
            ->assertSee('Equipo')
            ->assertSee('Configuración')
            ->assertSee('Reportes')
            ->assertSee('Suscripción')
            ->assertDontSee('Estado de licencia')
            ->assertDontSee('Administración')
            ->assertDontSee('Mi gimnasio');

        $asistenciaHtml = $this->get('/asistencia')->assertOk()
            ->assertSee('Secciones de equipo')
            ->assertSee('Asistencia')
            ->assertSee('Horarios')
            ->assertSee('Personal')
            ->getContent();

        $this->assertSame(1, preg_match('/<nav aria-label="Secciones de equipo".*?<\/nav>/s', $asistenciaHtml, $m));
        $this->assertStringNotContainsString('Roles y permisos', $m[0]);
        $this->assertStringNotContainsString('Sedes', $m[0]);
        $this->assertStringNotContainsString('Almacenes', $m[0]);
        $this->assertStringNotContainsString('Puntos de venta', $m[0]);

        $this->get('/horarios')->assertOk()->assertSee('Secciones de equipo');
        $this->get('/personal')->assertOk()->assertSee('Secciones de equipo');

        foreach (['/organizacion', '/sedes', '/almacenes', '/puntos-venta'] as $ruta) {
            $this->get($ruta)->assertOk()
                ->assertSee('Secciones de sedes e infraestructura')
                ->assertSee('Organización')
                ->assertSee('Sedes')
                ->assertSee('Almacenes')
                ->assertSee('Puntos de venta');
        }

        $this->get('/roles')->assertOk()
            ->assertDontSee('Secciones de equipo')
            ->assertDontSee('Secciones de sedes e infraestructura');

        $this->get('/reportes/ventas')->assertOk()
            ->assertDontSee('Secciones de mi gimnasio');

        $this->get('/suscripcion')->assertOk()
            ->assertDontSee('Secciones de mi gimnasio');
    }

    public function test_local_modality_surfaces_licencia_and_hides_suscripcion(): void
    {
        config(['fitnesscat.modalidad' => 'local']);
        $this->registrarPropietario('p1-local');

        $this->get('/dashboard')->assertOk()
            ->assertSee('Licencia')
            ->assertDontSee(route('suscripcion.index'));

        $this->get('/licencia')->assertOk()
            ->assertDontSee('Secciones de mi gimnasio');
    }

    public function test_admin_and_receptionist_see_role_aligned_navigation(): void
    {
        config(['fitnesscat.modalidad' => 'nube']);
        $org = $this->registrarPropietario('p1-roles');

        $this->crearStaffYEntrar($org, 'Administrador', 'admin.p1@fitnesscat.local');
        $adminDash = $this->get('/dashboard')->assertOk();
        $adminDash->assertSee('Sedes e infraestructura')
            ->assertSee(route('sedes.index'))
            ->assertSee('Reportes')
            ->assertSee('Equipo')
            ->assertDontSee('Roles y permisos')
            ->assertDontSee('Suscripción');

        $this->get('/sedes')->assertOk()->assertSee('Secciones de sedes e infraestructura');
        $this->get('/asistencia')->assertOk()->assertSee('Secciones de equipo');

        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', [
            'correo' => 'owner.p1-roles@fitnesscat.local',
            'contrasena' => 'Secreto123!',
        ])->assertRedirect('/dashboard');

        $this->crearStaffYEntrar($org, 'Recepcionista', 'recep.p1@fitnesscat.local');
        $recepDash = $this->get('/dashboard')->assertOk();
        $recepDash->assertSee('Operación')
            ->assertSee('Gestión')
            ->assertSee('Socios')
            ->assertSee('Caja y cobros')
            ->assertSee('Equipo')
            ->assertSee(route('asistencia.index'))
            ->assertDontSee('Configuración')
            ->assertDontSee('Reportes');

        $this->get('/asistencia')->assertOk()->assertDontSee('Secciones de equipo');
    }

    public function test_simplified_subnavs_and_discrete_refund_history_links_preserve_secondary_routes(): void
    {
        $this->registrarPropietario('p1-subnav');

        $productos = $this->get('/productos')->assertOk();
        $productos->assertSee('Secciones de inventario')
            ->assertSee('Productos y stock')
            ->assertSee('Compras')
            ->assertSee('Movimientos')
            ->assertDontSee('Registrar movimiento')
            ->assertDontSee('Existencias');

        $this->get('/categorias')->assertOk()
            ->assertSee('Secciones de inventario');

        $pagos = $this->get('/pagos')->assertOk();
        $pagos->assertSee('Secciones de caja y cobros')
            ->assertSee('Caja y turnos')
            ->assertSee('Cobros y pagos')
            ->assertSee('Ventas')
            ->assertSee('Historial de devoluciones')
            ->assertSee(route('devoluciones.index'));

        $this->get('/caja')->assertOk()
            ->assertSee('Historial de devoluciones')
            ->assertSee(route('devoluciones.index'));

        $this->get('/devoluciones')->assertOk()
            ->assertSee('Secciones de caja y cobros');
    }

    public function test_expiring_license_pill_is_not_duplicated_by_top_yellow_banner_and_solo_lectura_remains(): void
    {
        config(['fitnesscat.modalidad' => 'local']);
        $org = $this->registrarPropietario('p1-lic');
        $firmaService = app(LicenciaFirmaService::class);
        $funciones = ['socios', 'membresias', 'acceso', 'ventas', 'pagos', 'cierre_caja', 'inventario'];

        config(['fitnesscat.modalidad' => 'nube']);
        $clavePorVencer = $firmaService->firmar([
            'organizacion_id' => $org->id,
            'organizacion_identificador' => $org->identificador,
            'identificador_instalacion' => 'PC-P1-01',
            'numero_version' => 1,
            'nivel' => 'profesional',
            'funciones' => $funciones,
            'emitida_en' => Carbon::now('America/Lima')->toDateTimeString(),
            'expira_en' => Carbon::now('America/Lima')->addDays(5)->toDateString(),
        ]);
        config(['fitnesscat.modalidad' => 'local']);

        $this->post('/licencia', ['clave_licencia' => $clavePorVencer])
            ->assertRedirect('/licencia');

        $this->get('/dashboard')->assertOk()
            ->assertSee('5d')
            ->assertDontSee('Tu licencia local vence pronto');

        $this->get('/licencia')->assertOk()
            ->assertSee('Tu licencia local vence pronto');

        config(['fitnesscat.modalidad' => 'nube']);
        $claveVencida = $firmaService->firmar([
            'organizacion_id' => $org->id,
            'organizacion_identificador' => $org->identificador,
            'identificador_instalacion' => 'PC-P1-01',
            'numero_version' => 2,
            'nivel' => 'profesional',
            'funciones' => $funciones,
            'emitida_en' => Carbon::now('America/Lima')->subDays(30)->toDateTimeString(),
            'expira_en' => Carbon::now('America/Lima')->subDays(2)->toDateString(),
        ]);
        config(['fitnesscat.modalidad' => 'local']);

        $this->post('/licencia', ['clave_licencia' => $claveVencida])
            ->assertRedirect('/licencia');

        $this->get('/dashboard')->assertOk()
            ->assertSee('Modo solo lectura');
    }

    public function test_defensive_404_and_plan_requerido_local_mode_fixes(): void
    {
        $this->get('/reportes')
            ->assertStatus(404)
            ->assertSee('Página no encontrada');

        $this->registrarPropietario('p1-err');

        $this->get('/reportes')
            ->assertStatus(404)
            ->assertSee('Página no encontrada');

        config(['fitnesscat.modalidad' => 'local']);

        $html = view('errors.plan-requerido', [
            'funcion' => 'exportacion',
            'mensaje' => 'Función no incluida en este plan.',
        ])->render();

        $this->assertStringContainsString(route('licencia.index'), $html);
        $this->assertStringContainsString('Gestionar licencia', $html);
        $this->assertStringContainsString(route('dashboard'), $html);
        $this->assertStringNotContainsString(route('planes.saas'), $html);
    }

    public function test_mobile_bottom_nav_resolves_role_slots_and_hides_when_fewer_than_two_destinations(): void
    {
        config(['fitnesscat.modalidad' => 'nube']);
        $org = $this->registrarPropietario('p1-mob');

        $dash = $this->get('/dashboard')->assertOk();
        $dash->assertSee('id="nav-inferior-movil"', false)
            ->assertSee('viewport-fit=cover', false)
            ->assertSee('mobile:pb-24', false)
            ->assertSee('aria-controls="sidebar-drawer"', false)
            ->assertSee('Inicio')
            ->assertSee('Acceso')
            ->assertSee('Cobros')
            ->assertDontSee('aria-label="Alternar menú"', false);

        $pagosHtml = $this->get('/pagos')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<nav id="nav-inferior-movil".*?<\/nav>/s', $pagosHtml, $navPagos));
        $this->assertStringContainsString('href="'.route('pagos.index').'"', $navPagos[0]);
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('pagos.index'), '/').'"[^>]*aria-current="page"/', $navPagos[0]);

        $rolSoloSocios = Rol::create([
            'organizacion_id' => $org->id,
            'nombre' => 'Solo Socios',
        ]);
        $permisoSociosId = \Illuminate\Support\Facades\DB::table('permisos')->where('codigo', 'socios.asignados')->value('id');
        \Illuminate\Support\Facades\DB::table('rol_permisos')->insert([
            'organizacion_id' => $org->id,
            'rol_id' => $rolSoloSocios->id,
            'permiso_id' => $permisoSociosId,
        ]);

        $this->crearStaffYEntrar($org, 'Solo Socios', 'ent.mob@fitnesscat.local');
        $entHtml = $this->get('/dashboard')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<nav id="nav-inferior-movil".*?<\/nav>/s', $entHtml, $navEnt));
        $this->assertStringContainsString(route('dashboard'), $navEnt[0]);
        $this->assertStringContainsString(route('socios.index'), $navEnt[0]);
        $this->assertStringNotContainsString(route('acceso.index'), $navEnt[0]);
        $this->assertStringNotContainsString(route('pagos.index'), $navEnt[0]);

        \Illuminate\Support\Facades\DB::table('contratos_servicio')->where('organizacion_id', $org->id)->delete();
        $this->get('/dashboard')->assertOk()
            ->assertDontSee('id="nav-inferior-movil"', false)
            ->assertSee('aria-label="Alternar menú"', false);
    }
}
