<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\Usuario;
use App\Modules\Personal\Models\Invitacion;
use App\Modules\Personal\Models\Personal;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InvitacionesTest extends TestCase
{
    use DatabaseTransactions, LeeInvitaciones, RegistraGymUi;

    private const API = '/api/personal/invitaciones';

    private array $datos;

    private Personal $titular;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array']);
        $org = $this->registrarPropietario('invitaciones');
        $this->titular = Personal::where('organizacion_id', $org->id)->sole();
        $sede = $org->sedes->first()->id;
        $rol = DB::table('roles')->where('organizacion_id', $org->id)->where('nombre', 'Entrenador')->value('id');
        $this->datos = ['correo' => 'Nuevo@fitnesscat.local', 'asignaciones' => [['rol_id' => $rol, 'sede_id' => $sede]]];
    }

    private function invitacion(): Invitacion
    {
        return Invitacion::where('organizacion_id', $this->titular->organizacion_id)->sole();
    }

    private function nuevaCuenta(): array
    {
        $this->post('/personal/invitaciones', $this->datos)->assertSessionHas('exito');

        return [
            'token' => $this->token(), 'nombre' => 'Ana Ruiz',
            'contrasena' => 'ClaveNueva9!', 'contrasena_confirmation' => 'ClaveNueva9!',
        ];
    }

    public function test_aceptar_crea_cuenta_verificada_con_roles_originales_y_consumo_unico(): void
    {
        $sede = $this->datos['asignaciones'][0]['sede_id'];
        $area = DB::table('areas')->where('sede_id', $sede)->value('id');
        $this->datos['asignaciones'][0]['area_id'] = $area;
        $rol = DB::table('roles')->where('organizacion_id', $this->titular->organizacion_id)->where('nombre', 'Vendedor')->value('id');
        $this->datos['asignaciones'][] = ['rol_id' => $rol, 'sede_id' => $sede];
        $datos = $this->nuevaCuenta();
        $this->post('/logout');
        $this->get('/invitacion')->assertOk()->assertSee('Aceptar invitación')->assertSee('Rechazar');
        $this->postJson('/api/invitaciones/consultar', ['token' => $datos['token']])->assertOk()
            ->assertJsonPath('cuenta_existente', false)->assertJsonPath('asignaciones.0.rol', 'Entrenador')
            ->assertJsonPath('gimnasio', 'Gym invitaciones')->assertJsonMissingPath('correo');
        $this->postJson('/api/invitaciones/aceptar', ['contrasena_confirmation' => 'otra'] + $datos)->assertUnprocessable();
        $this->postJson('/api/invitaciones/aceptar', $datos + ['correo' => 'otro@example.test', 'asignaciones' => []])
            ->assertExactJson(['estado' => 'aceptada']);
        $usuario = Usuario::where('correo', 'nuevo@fitnesscat.local')->sole();
        $this->assertNotNull($usuario->correo_verificado_en);
        $this->assertTrue(Hash::check($datos['contrasena'], $usuario->contrasena));
        $persona = $usuario->personal()->sole();
        $this->assertCount(2, $persona->asignacionesRoles);
        $this->assertTrue($persona->tienePermiso('rutinas.gestionar', $sede, $area));
        $this->assertFalse($persona->tienePermiso('rutinas.gestionar', $sede, -1));
        $this->assertTrue($persona->tienePermiso('ventas.crear', $sede));
        $this->assertNull($this->invitacion()->huella);
        foreach (['aceptar', 'rechazar', 'consultar'] as $accion) {
            $this->postJson('/api/invitaciones/'.$accion, $datos)->assertGone();
        }
        $evento = DB::table('bitacora_auditoria')->where('organizacion_id', $this->titular->organizacion_id)->where('accion', 'invitacion.aceptada')->sole();
        $this->assertSame($persona->id, $evento->personal_id);
        $this->assertStringNotContainsString($datos['token'], $evento->detalles);
        $this->assertStringNotContainsString($datos['contrasena'], $evento->detalles);
        $this->post('/login', ['correo' => $usuario->correo, 'contrasena' => $datos['contrasena']])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
    }

    public function test_rechazar_no_crea_personal_y_permite_otra_invitacion(): void
    {
        $datos = $this->nuevaCuenta();
        $id = $this->invitacion()->id;
        $this->postJson('/api/invitaciones/rechazar', ['token' => $datos['token']])->assertExactJson(['estado' => 'rechazada']);
        $this->postJson('/api/invitaciones/aceptar', $datos)->assertGone();
        $this->postJson('/api/invitaciones/rechazar', $datos)->assertGone();
        $this->assertDatabaseMissing('usuarios', ['correo' => 'nuevo@fitnesscat.local']);
        $this->assertDatabaseHas('bitacora_auditoria', ['accion' => 'invitacion.rechazada', 'entidad_id' => $id]);
        $this->getJson(self::API)->assertJsonCount(0, 'data');
        $this->postJson(self::API."/$id/reenviar")->assertNotFound();
        $this->deleteJson(self::API."/$id")->assertNotFound();
        $this->postJson('/api/personal', $this->datos + $datos)->assertUnprocessable();
        $this->postJson(self::API, $this->datos)->assertCreated();
    }

    public function test_cambio_de_permisos_impide_el_alta_y_revierte_la_cuenta(): void
    {
        $datos = $this->nuevaCuenta();
        $this->titular->asignacionesRoles()->delete();
        $this->postJson('/api/invitaciones/aceptar', $datos)->assertForbidden();
        $this->assertDatabaseMissing('usuarios', ['correo' => 'nuevo@fitnesscat.local']);
        $this->assertSame('pendiente', $this->invitacion()->estado);
    }

    public function test_enlace_expirado_o_cancelado_no_admite_respuesta(): void
    {
        $datos = $this->nuevaCuenta();
        $this->travel(49)->hours();
        $this->postJson('/api/invitaciones/aceptar', $datos)->assertGone();
        $this->travelBack();
        $this->deleteJson(self::API.'/'.$this->invitacion()->id)->assertOk();
        $this->postJson('/api/invitaciones/aceptar', $datos)->assertGone();
        $this->postJson('/api/invitaciones/rechazar', $datos)->assertGone();
        $this->assertDatabaseMissing('usuarios', ['correo' => 'nuevo@fitnesscat.local']);
    }

    public function test_suspension_impide_aceptar_pero_permite_rechazar(): void
    {
        $datos = $this->nuevaCuenta();
        config(['fitnesscat.modalidad' => 'nube']);
        DB::table('organizaciones')->where('id', $this->titular->organizacion_id)->update(['suspendida_en' => now()]);
        $this->postJson('/api/invitaciones/aceptar', $datos)->assertForbidden();
        $this->postJson('/api/invitaciones/rechazar', $datos)->assertOk();
        $this->assertDatabaseMissing('usuarios', ['correo' => 'nuevo@fitnesscat.local']);
    }

    public function test_licencia_local_faltante_impide_aceptar(): void
    {
        $datos = $this->nuevaCuenta();
        config(['fitnesscat.modalidad' => 'local']);
        DB::table('organizaciones')->where('id', $this->titular->organizacion_id)->update(['version_licencia' => 1]);
        $this->postJson('/api/invitaciones/aceptar', $datos)->assertForbidden();
        $this->assertSame('pendiente', $this->invitacion()->estado);
    }

    public function test_limita_intentos_y_no_admite_alta_directa_con_invitacion_pendiente(): void
    {
        $datos = $this->nuevaCuenta();
        $this->postJson('/api/personal', $this->datos + $datos)->assertUnprocessable();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/invitaciones/aceptar', ['token' => $datos['token']])->assertUnprocessable();
        }
        $this->postJson('/api/invitaciones/aceptar', $datos)->assertTooManyRequests();
        $this->assertDatabaseMissing('usuarios', ['correo' => 'nuevo@fitnesscat.local']);
    }

    public function test_rol_eliminado_revierte_la_creacion_de_usuario(): void
    {
        $datos = $this->nuevaCuenta();
        $rol = $this->datos['asignaciones'][0]['rol_id'];
        DB::table('rol_permisos')->where('rol_id', $rol)->delete();
        DB::table('roles')->where('id', $rol)->delete();
        $this->postJson('/api/invitaciones/aceptar', $datos)->assertUnprocessable();
        $this->assertDatabaseMissing('usuarios', ['correo' => 'nuevo@fitnesscat.local']);
        $this->assertSame('pendiente', $this->invitacion()->estado);
    }

    public function test_web_invita_reenvia_y_cancela_sin_alta_ni_secretos(): void
    {
        $personal = Personal::count();
        $roles = DB::table('asignaciones_roles')->count();
        $this->datos['asignaciones'][0]['area_id'] = DB::table('areas')->where('sede_id', $this->datos['asignaciones'][0]['sede_id'])->value('id');
        $this->datos['asignaciones'][] = $this->datos['asignaciones'][0];
        $this->post('/personal/invitaciones', $this->datos)->assertSessionHas('exito');
        $i = $this->invitacion();
        $token = $this->token();
        $this->assertSame(hash('sha256', $token), $i->huella);
        $this->assertEquals([$this->datos['asignaciones'][0]], $i->asignaciones);
        $this->get('/personal')->assertOk()->assertSee('nuevo@fitnesscat.local')->assertSee('Reenviar')->assertDontSee($token)->assertDontSee($i->huella);
        $this->get('/invitacion')->assertOk();
        $this->postJson('/api/invitaciones/consultar', compact('token'))->assertOk()->assertJsonMissingPath('correo');
        $this->post("/personal/invitaciones/{$i->id}/reenviar")->assertSessionHas('exito');
        $this->postJson('/api/invitaciones/consultar', compact('token'))->assertGone();
        $nuevo = $this->token();
        $this->assertNotSame($token, $nuevo);
        $this->postJson('/api/invitaciones/consultar', ['token' => $nuevo])->assertOk();
        $this->delete("/personal/invitaciones/{$i->id}")->assertSessionHas('exito');
        $this->postJson('/api/invitaciones/consultar', ['token' => $nuevo])->assertGone();
        $this->assertNull($i->fresh()->huella);
        $this->assertSame($personal, Personal::count());
        $this->assertSame($roles, DB::table('asignaciones_roles')->count());
        $this->assertDatabaseMissing('usuarios', ['correo' => $i->correo]);
        $eventos = DB::table('bitacora_auditoria')->where('organizacion_id', $this->titular->organizacion_id)->where('entidad', 'invitaciones_personal')->orderBy('id')->get();
        $this->assertSame(['invitacion.creada', 'invitacion.reenviada', 'invitacion.cancelada'], $eventos->pluck('accion')->all());
        foreach ([$token, $nuevo, $i->huella, hash('sha256', $nuevo)] as $secreto) {
            $this->assertStringNotContainsString($secreto, $eventos->toJson());
        }
    }

    public function test_api_expiracion_duplicado_y_reenvio(): void
    {
        config(['fitnesscat.invitacion_horas' => 2]);
        $id = $this->postJson(self::API, $this->datos)->assertCreated()->assertJsonMissingPath('huella')->json('id');
        $token = $this->token();
        $this->datos['correo'] = strtolower($this->datos['correo']);
        $this->postJson(self::API, $this->datos)->assertUnprocessable();
        $this->travel(121)->minutes();
        $this->postJson('/api/invitaciones/consultar', compact('token'))->assertGone();
        $this->getJson(self::API)->assertJsonPath('data.0.estado', 'vencida')->assertJsonMissingPath('data.0.huella');
        $this->postJson(self::API."/$id/reenviar")->assertOk()->assertJsonPath('estado', 'pendiente');
        $this->deleteJson(self::API."/$id")->assertOk()->assertJsonPath('estado', 'cancelada');
        $this->postJson(self::API."/$id/reenviar")->assertNotFound();
        $this->postJson(self::API, $this->datos)->assertCreated();
    }

    public function test_otra_organizacion_no_puede_ver_o_modificar_la_invitacion(): void
    {
        $this->post('/personal/invitaciones', $this->datos)->assertSessionHas('exito');
        $id = $this->invitacion()->id;
        $this->post('/logout');
        $this->registrarPropietario('distinta');
        $this->getJson(self::API)->assertOk()->assertJsonCount(0, 'data');
        $this->postJson(self::API."/$id/reenviar")->assertNotFound();
        $this->deleteJson(self::API."/$id")->assertNotFound();
        $this->postJson(self::API, $this->datos)->assertUnprocessable()->assertJsonValidationErrors(['asignaciones.0.rol_id', 'asignaciones.0.sede_id']);
    }

    public function test_rechaza_personal_existente_claves_y_areas_sin_sede(): void
    {
        $this->postJson(self::API, ['correo' => $this->titular->usuario->correo] + $this->datos)->assertUnprocessable();
        $this->postJson(self::API, ['contrasena' => 'Secreto123!'] + $this->datos)->assertUnprocessable();
        $fila = &$this->datos['asignaciones'][0];
        $fila['area_id'] = DB::table('areas')->where('sede_id', $fila['sede_id'])->value('id');
        unset($fila['sede_id']);
        $this->postJson(self::API, $this->datos)->assertUnprocessable();
        $this->assertSame(0, Invitacion::where('organizacion_id', $this->titular->organizacion_id)->count());
    }

    public function test_entrenador_no_puede_gestionar_invitaciones(): void
    {
        $id = $this->postJson(self::API, $this->datos)->assertCreated()->json('id');
        $persona = $this->postJson('/api/personal', ['correo' => 'otro@fitnesscat.local', 'nombre' => 'Luis', 'contrasena' => 'Secreto123!'] + $this->datos)->assertCreated()->json('id');
        $this->actingAs(Personal::findOrFail($persona)->usuario);
        $this->getJson(self::API)->assertForbidden();
        $this->postJson(self::API, $this->datos)->assertForbidden();
        $this->postJson(self::API."/$id/reenviar")->assertForbidden();
        $this->deleteJson(self::API."/$id")->assertForbidden();
    }

    public function test_gestor_de_area_no_accede_a_invitacion_con_alcance_de_sede(): void
    {
        $sede = $this->datos['asignaciones'][0]['sede_id'];
        $area = DB::table('areas')->where('sede_id', $sede)->value('id');
        $admin = DB::table('roles')->where('organizacion_id', $this->titular->organizacion_id)->where('nombre', 'Administrador')->value('id');
        $id = $this->postJson(self::API, $this->datos)->assertCreated()->json('id');
        $gestor = $this->postJson('/api/personal', [
            'correo' => 'gestor@fitnesscat.local', 'nombre' => 'Gestor', 'contrasena' => 'Secreto123!',
            'asignaciones' => [['rol_id' => $admin, 'sede_id' => $sede, 'area_id' => $area]],
        ])->assertCreated()->json('id');
        $this->actingAs(Personal::findOrFail($gestor)->usuario);
        $this->getJson(self::API)->assertOk()->assertJsonCount(0, 'data');
        $this->get('/personal')->assertOk()->assertDontSee('nuevo@fitnesscat.local');
        $this->postJson(self::API."/$id/reenviar")->assertForbidden();
        $this->deleteJson(self::API."/$id")->assertForbidden();
        $this->postJson(self::API, ['correo' => 'fuera@fitnesscat.local'] + $this->datos)->assertForbidden();
    }

    public function test_cuenta_existente_puede_rechazar_y_luego_aceptar_otra_invitacion_sin_perder_sus_roles(): void
    {
        $usuario = $this->titular->usuario;
        $this->post('/logout');
        $otra = $this->registrarPropietario('otra');
        $rol = DB::table('roles')->where('organizacion_id', $otra->id)->where('nombre', 'Vendedor')->value('id');
        $invitacion = [
            'correo' => $usuario->correo,
            'asignaciones' => [['rol_id' => $rol, 'sede_id' => $otra->sedes->first()->id]],
        ];
        $this->postJson('/api/personal', ['nombre' => 'Otro'] + $invitacion)->assertUnprocessable();
        $this->postJson(self::API, $invitacion)->assertCreated();
        $this->postJson('/api/invitaciones/rechazar', ['token' => $this->token($usuario->correo)])->assertOk();
        $this->assertSame($usuario->contrasena, $usuario->fresh()->contrasena);
        $this->assertSame($this->titular->id, $usuario->personal()->sole()->id);
        $this->postJson(self::API, $invitacion)->assertCreated();
        $token = $this->token($usuario->correo);
        $this->postJson('/api/invitaciones/consultar', compact('token'))->assertJsonPath('cuenta_existente', true);
        $this->postJson('/api/invitaciones/aceptar', ['token' => $token, 'contrasena_actual' => 'incorrecta'])->assertUnprocessable();
        $this->assertSame(1, $usuario->personal()->count());
        $this->postJson('/api/invitaciones/aceptar', ['token' => $token, 'contrasena_actual' => 'Secreto123!'])->assertOk();
        $this->assertSame($usuario->contrasena, $usuario->fresh()->contrasena);
        $this->assertTrue($this->titular->fresh()->esPropietario());
        $this->assertSame($rol, $usuario->personal()->where('organizacion_id', $otra->id)->sole()->asignacionesRoles()->sole()->rol_id);
    }

    public function test_fallo_de_correo_invalida_enlace_y_permite_reintentar(): void
    {
        $id = $this->postJson(self::API, $this->datos)->assertCreated()->json('id');
        $token = $this->token();
        config(['mail.default' => 'no_disponible']);
        $this->postJson(self::API."/$id/reenviar")->assertUnprocessable()->assertJsonValidationErrors('correo');
        $this->assertSame('sin enviar', $this->invitacion()->estado);
        $this->postJson('/api/invitaciones/consultar', compact('token'))->assertGone();
        config(['mail.default' => 'alias_registro', 'mail.mailers.alias_registro.transport' => 'log']);
        $this->postJson(self::API."/$id/reenviar")->assertUnprocessable()->assertJsonValidationErrors('correo');
        $this->assertNull($this->invitacion()->huella);
        config(['mail.default' => 'array']);
        $this->postJson(self::API."/$id/reenviar")->assertOk();
        $this->postJson('/api/invitaciones/consultar', ['token' => $this->token()])->assertOk();
    }

    public function test_web_refleja_cambios_de_estado_al_enviar_reenviar_fallar_vencer_y_cancelar(): void
    {
        $this->post('/personal/invitaciones', $this->datos)
            ->assertSessionHas('exito')
            ->assertSessionHas('vista_personal', 'invitaciones');
        $inv = Invitacion::where('organizacion_id', $this->titular->organizacion_id)->sole();
        $this->assertSame($inv->id, session('invitacion_actualizada_id'));
        $this->get('/personal')->assertOk()
            ->assertSee('Enviada')
            ->assertSee('Recién enviada');

        $this->post("/personal/invitaciones/{$inv->id}/reenviar")
            ->assertSessionHas('exito')
            ->assertSessionHas('vista_personal', 'invitaciones')
            ->assertSessionHas('invitacion_actualizada_id', $inv->id);
        $this->get('/personal')->assertOk()
            ->assertSee('Reenviada (1)')
            ->assertSee('Enlace renovado');

        $this->post("/personal/invitaciones/{$inv->id}/reenviar")->assertSessionHas('exito');
        $this->get('/personal')->assertOk()->assertSee('Reenviada (2)');

        config(['mail.default' => 'no_disponible']);
        $this->post("/personal/invitaciones/{$inv->id}/reenviar")->assertSessionHasErrors('correo');
        $this->get('/personal')->assertOk()
            ->assertSee('Sin enviar')
            ->assertSee('Reintentar envío');

        config(['mail.default' => 'array', 'fitnesscat.invitacion_horas' => 2]);
        $this->post("/personal/invitaciones/{$inv->id}/reenviar")->assertSessionHas('exito');
        $this->travel(121)->minutes();
        $this->get('/personal')->assertOk()
            ->assertSee('Vencida')
            ->assertSee('Renovar y reenviar');
        $this->travelBack();

        $this->delete("/personal/invitaciones/{$inv->id}")
            ->assertSessionHas('exito')
            ->assertSessionHas('vista_personal', 'invitaciones')
            ->assertSessionHas('invitacion_actualizada_id', $inv->id);
        $this->get('/personal')->assertOk()
            ->assertSee('Historial reciente')
            ->assertSee('Cancelada')
            ->assertSee('Invitar de nuevo');

        $sede = $this->datos['asignaciones'][0]['sede_id'];
        $area = DB::table('areas')->where('sede_id', $sede)->value('id');
        $admin = DB::table('roles')->where('organizacion_id', $this->titular->organizacion_id)->where('nombre', 'Administrador')->value('id');
        $gestor = $this->postJson('/api/personal', [
            'correo' => 'gestor.hist@fitnesscat.local', 'nombre' => 'Gestor Hist', 'contrasena' => 'Secreto123!',
            'asignaciones' => [['rol_id' => $admin, 'sede_id' => $sede, 'area_id' => $area]],
        ])->assertCreated()->json('id');
        $this->actingAs(Personal::findOrFail($gestor)->usuario);
        $this->get('/personal')->assertOk()
            ->assertDontSee('nuevo@fitnesscat.local');
    }
}
