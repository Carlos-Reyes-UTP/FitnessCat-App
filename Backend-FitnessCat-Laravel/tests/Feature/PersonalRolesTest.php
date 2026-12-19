<?php

namespace Tests\Feature;

use App\Modules\Personal\Models\Personal;
use App\Modules\Personal\Services\PersonalService;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Services\TurnoCajaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PersonalRolesTest extends TestCase
{
    use DatabaseTransactions, LeeInvitaciones, RegistraGymUi;

    private Personal $titular;

    private array $roles;

    private int $sede;

    private array $datos = ['nombre' => 'Ana Ruiz', 'correo' => 'ana.roles@fitnesscat.local', 'contrasena' => 'Secreto123!'];

    protected function setUp(): void
    {
        parent::setUp();
        $org = $this->registrarPropietario('multiroles');
        $this->titular = Personal::where('organizacion_id', $org->id)->firstOrFail();
        $this->roles = DB::table('roles')->where('organizacion_id', $org->id)->pluck('id', 'nombre')->all();
        $this->sede = DB::table('sedes')->where('organizacion_id', $org->id)->value('id');
    }

    private function rol(string $nombre): array
    {
        return ['rol_id' => $this->roles[$nombre], 'sede_id' => $this->sede];
    }

    private function alta(array $roles): Personal
    {
        $id = $this->postJson('/api/personal', $this->datos + ['asignaciones' => $roles])->assertCreated()->json('id');

        return Personal::findOrFail($id);
    }

    public function test_web_combina_roles_y_edita_sin_perder_alcances(): void
    {
        $ventas = $this->rol('Vendedor') + ['area_id' => DB::table('areas')->where('sede_id', $this->sede)->value('id')];
        $this->assertNotNull($ventas['area_id']);
        $this->post('/personal', $this->datos + ['asignaciones' => [$this->rol('Recepcionista'), $ventas, $ventas]])->assertSessionHas('exito');
        $ana = Personal::where('organizacion_id', $this->titular->organizacion_id)->where('id', '!=', $this->titular->id)->firstOrFail();
        $this->assertCount(2, $ana->asignacionesRoles);
        $this->assertTrue($ana->tienePermiso('membresias.cobrar', $this->sede));
        $this->assertTrue($ana->tienePermiso('ventas.crear', $this->sede, $ventas['area_id']));
        $this->assertFalse($ana->tienePermiso('ventas.crear', $this->sede, -1));
        $this->get('/personal')->assertOk()->assertSee('Agregar rol');
        $this->put("/personal/{$ana->id}", ['asignaciones' => [$this->rol('Entrenador'), $ventas]])->assertSessionHas('exito');
        $ana->refresh();
        $this->assertFalse($ana->tienePermiso('membresias.cobrar'));
        $this->assertTrue($ana->tienePermiso('rutinas.gestionar'));
        $this->assertTrue($ana->tienePermiso('ventas.crear', $this->sede, $ventas['area_id']));
        $this->putJson("/api/personal/{$ana->id}", ['sede_ids' => []])->assertOk();
        $this->assertCount(2, $ana->refresh()->asignacionesRoles);
    }

    public function test_no_se_puede_quitar_al_ultimo_propietario(): void
    {
        $this->putJson("/api/personal/{$this->titular->id}", ['asignaciones' => [$this->rol('Administrador')]])->assertUnprocessable();
        $this->assertTrue($this->titular->refresh()->esPropietario());
    }

    public function test_baja_web_revoca_tokens_sin_eliminar_roles(): void
    {
        $ana = $this->alta([$this->rol('Entrenador')]);
        $ana->usuario->createToken('movil');
        $this->patch("/personal/{$ana->id}/estado")->assertSessionHas('exito');
        $this->assertFalse($ana->refresh()->estaActivo());
        $this->assertCount(1, $ana->asignacionesRoles);
        $this->assertFalse($ana->usuario->tokens()->exists());
    }

    public function test_baja_parcial_limpia_el_contexto_web_y_conserva_el_otro_gimnasio(): void
    {
        $ana = $this->alta([$this->rol('Entrenador')]);
        $this->app['auth']->shouldUse('web');
        $this->post('/logout')->assertRedirect('/login');
        $otra = $this->registrarPropietario('segunda');
        $titular = Personal::where('organizacion_id', $otra->id)->sole();
        $rol = DB::table('roles')->where('organizacion_id', $otra->id)->where('nombre', 'Vendedor')->value('id');
        $servicio = app(PersonalService::class);
        $this->post('/personal/invitaciones', [
            'correo' => $this->datos['correo'], 'asignaciones' => [['rol_id' => $rol]],
        ])->assertSessionHas('exito');
        $this->postJson('/api/invitaciones/aceptar', [
            'token' => $this->token($this->datos['correo']), 'contrasena_actual' => $this->datos['contrasena'],
        ])->assertOk();
        $otroVinculo = $ana->usuario->personal()->where('organizacion_id', $otra->id)->sole();
        $this->post('/logout');
        $this->actingAs($ana->usuario)->withSession([
            'organizacion_id' => $ana->organizacion_id, 'sede_activa_id' => $this->sede,
        ]);
        $token = $ana->usuario->createToken('movil')->plainTextToken;
        $servicio->cambiarEstado($this->titular, $ana->id, false);

        $this->get('/dashboard')->assertRedirect(route('organizaciones.seleccionar'))
            ->assertSessionMissing('organizacion_id')->assertSessionMissing('sede_activa_id');
        $this->get('/organizaciones/seleccionar')->assertRedirect('/dashboard')
            ->assertSessionHas('organizacion_id', $otra->id);
        $this->get('/dashboard')->assertOk();
        $this->post('/logout');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/organizacion', ['X-Organizacion-Id' => $ana->organizacion_id])->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/organizacion', ['X-Organizacion-Id' => $otra->id])->assertOk()->assertJsonPath('id', $otra->id);
        $servicio->cambiarEstado($titular, $otroVinculo->id, false);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_ultima_baja_cierra_la_sesion_web_y_revoca_recordarme(): void
    {
        $ana = $this->alta([$this->rol('Entrenador')]);
        $this->app['auth']->shouldUse('web');
        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', $this->datos + ['recordar' => true])->assertRedirect('/dashboard');
        $this->assertNotEmpty($ana->usuario->fresh()->getRememberToken());
        app(PersonalService::class)->cambiarEstado($this->titular, $ana->id, false);
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNull($ana->usuario->fresh()->token_recuerdo);
    }

    public function test_turno_abierto_impide_baja_y_perdida_de_caja(): void
    {
        $ana = $this->alta([$this->rol('Cajero'), $this->rol('Entrenador')]);
        $pv = PuntoVenta::where('sede_id', $this->sede)->firstOrFail();
        app(TurnoCajaService::class)->abrir($ana, $pv, 0, true);
        $this->patchJson("/api/personal/{$ana->id}/estado", ['activo' => false])->assertUnprocessable();
        $this->putJson("/api/personal/{$ana->id}", ['asignaciones' => [$this->rol('Entrenador')]])->assertUnprocessable();
        $this->assertTrue($ana->refresh()->tienePermiso('caja.operar'));
        $this->assertTrue($ana->estaActivo());
    }

    public function test_rol_global_sin_gestion_no_amplia_administracion_de_sede(): void
    {
        $ana = $this->alta([$this->rol('Administrador'), ['rol_id' => $this->roles['Entrenador']]]);
        $this->actingAs($ana->usuario);
        $this->postJson('/api/personal', ['correo' => 'otro@fitnesscat.local', 'asignaciones' => [['rol_id' => $this->roles['Recepcionista']]]] + $this->datos)->assertForbidden();
    }

    public function test_editar_permisos_del_rol_no_deja_turnos_sin_operador(): void
    {
        $ana = $this->alta([$this->rol('Cajero')]);
        app(TurnoCajaService::class)->abrir($ana, PuntoVenta::where('sede_id', $this->sede)->firstOrFail(), 0, true);
        $this->putJson('/api/roles/'.$this->roles['Cajero'].'/permisos', ['permisos' => ['ventas.cobrar']])->assertUnprocessable();
        $this->assertTrue($ana->refresh()->tienePermiso('caja.operar'));
    }

    public function test_administrador_de_sede_no_modifica_la_politica_global(): void
    {
        $ana = $this->alta([$this->rol('Administrador')]);
        $this->actingAs($ana->usuario);
        $this->putJson('/api/membresias/politica', [])->assertForbidden();
        $this->getJson('/api/membresias/politica')->assertForbidden();
        $this->get('/membresias')->assertOk()->assertDontSee('Guardar reglas');
    }

    public function test_entrenador_no_ve_importes_del_dashboard(): void
    {
        $ana = $this->alta([$this->rol('Entrenador')]);
        $this->actingAs($ana->usuario);
        $this->getJson('/api/dashboard/resumen')->assertOk()->assertJsonMissingPath('ventas_hoy.total_centimos');
        $this->get('/dashboard')->assertOk()->assertDontSee('Ventas hoy')->assertDontSee('Ventas recientes del turno');
    }

    public function test_mismo_rol_en_dos_sedes_y_area_invalida_no_altera_asignaciones(): void
    {
        $otra = $this->postJson('/api/sedes', ['nombre' => 'Norte', 'codigo' => 'NOR', 'zona_horaria' => 'America/Lima'])->assertCreated()->json('id');
        $norte = ['sede_id' => $otra] + $this->rol('Vendedor');
        $ana = $this->alta([$this->rol('Vendedor'), $norte]);
        $this->assertCount(2, $ana->asignacionesRoles);
        $this->putJson("/api/personal/{$ana->id}", ['asignaciones' => [$norte + ['area_id' => DB::table('areas')->where('sede_id', $this->sede)->value('id')]]])->assertUnprocessable();
        $this->assertCount(2, $ana->refresh()->asignacionesRoles);
    }

    public function test_gestion_por_area_no_expone_equipo_ni_reporte_de_toda_la_sede(): void
    {
        $area = DB::table('areas')->where('sede_id', $this->sede)->value('id');
        $ana = $this->alta([$this->rol('Administrador') + ['area_id' => $area]]);
        $this->postJson('/api/personal', ['correo' => 'equipo@fitnesscat.local', 'asignaciones' => [$this->rol('Entrenador')]] + $this->datos)->assertCreated();
        $this->actingAs($ana->usuario);
        $this->getJson('/api/personal')->assertOk()->assertJsonMissing(['correo' => 'equipo@fitnesscat.local']);
        $this->get('/personal')->assertOk()->assertDontSee('equipo@fitnesscat.local');
        $this->getJson('/api/reportes/ventas?sede_id='.$this->sede)->assertForbidden();
        $this->get('/reportes/ventas')->assertForbidden();
    }

    public function test_permiso_de_ingresos_por_area_no_autoriza_reporte_de_sede(): void
    {
        $area = DB::table('areas')->where('sede_id', $this->sede)->value('id');
        $ana = $this->alta([$this->rol('Administrador') + ['area_id' => $area]]);
        $this->actingAs($ana->usuario);
        $this->getJson('/api/reportes/ventas')->assertForbidden();
        $this->get('/reportes/ventas/exportar?sede_id='.$this->sede)->assertForbidden();
    }
}
