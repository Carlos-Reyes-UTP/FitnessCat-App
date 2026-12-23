<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\Rol;
use App\Modules\Inventario\Models\Almacen;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Organizacion\Models\Area;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\PuntoVenta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WebFase2Test extends TestCase
{
    use DatabaseTransactions;

    private function registrarPropietario(string $nivel = 'profesional', string $sufijo = 'f2'): Organizacion
    {
        $oferta = OfertaComercial::where('modalidad', 'nube')->where('nivel', $nivel)->firstOrFail();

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

    public function test_organizacion_puede_verse_y_actualizarse(): void
    {
        $this->registrarPropietario('profesional', 'org');

        $this->get('/organizacion')->assertOk()->assertSee('Gym org');

        $this->put('/organizacion', [
            'nombre' => 'Gym Renovado',
            'identificador' => 'gym-renovado',
            'moneda' => 'USD',
        ])->assertRedirect()->assertSessionHas('exito');

        $this->assertDatabaseHas('organizaciones', [
            'nombre' => 'Gym Renovado',
            'moneda' => 'USD',
        ]);
    }

    public function test_sedes_y_areas_funcionan_segun_plan(): void
    {
        $org = $this->registrarPropietario('profesional', 'sedes');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();

        $this->get('/sedes')->assertOk()->assertSee('Sede Centro');

        $this->post('/sedes', [
            'nombre' => 'Sede Norte',
            'codigo' => 'NOR',
            'zona_horaria' => 'America/Lima',
        ])->assertRedirect()->assertSessionHas('exito');

        $this->assertDatabaseHas('sedes', ['organizacion_id' => $org->id, 'codigo' => 'NOR']);

        $this->get('/areas')->assertOk();
        $this->post('/areas', [
            'sede_id' => $sede->id,
            'nombre' => 'Cafetería',
            'ubicacion' => 'Piso 1',
        ])->assertRedirect()->assertSessionHas('exito');

        $this->assertDatabaseHas('areas', ['organizacion_id' => $org->id, 'nombre' => 'Cafetería']);
    }

    public function test_personal_puede_crearse_y_cambiar_estado(): void
    {
        $org = $this->registrarPropietario('profesional', 'staff');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $rolRecep = Rol::where('organizacion_id', $org->id)->where('nombre', 'Recepcionista')->firstOrFail();

        $this->get('/personal')->assertOk()->assertSee('Owner staff');

        $this->post('/personal', [
            'nombre' => 'Lucía Staff',
            'correo' => 'lucia.staff@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'rol_id' => $rolRecep->id,
            'sede_ids' => [$sede->id],
        ])->assertRedirect()->assertSessionHas('exito');

        $this->get('/personal')->assertOk()->assertSee('Lucía Staff');

        $nuevoPersonal = Personal::where('organizacion_id', $org->id)->orderByDesc('id')->firstOrFail();
        $this->patch("/personal/{$nuevoPersonal->id}/estado")->assertRedirect()->assertSessionHas('exito');
        $this->assertNotNull($nuevoPersonal->fresh()->desactivado_en);
    }

    public function test_roles_permite_crear_sincronizar_y_bloquea_eliminar_predeterminado(): void
    {
        $org = $this->registrarPropietario('profesional', 'rbac');

        $this->get('/roles')->assertOk()->assertSee('Propietario');

        $this->post('/roles', [
            'nombre' => 'Supervisor Nocturno',
            'permisos' => ['socios.registrar', 'accesos.registrar'],
        ])->assertRedirect()->assertSessionHas('exito');

        $rolCustom = Rol::where('organizacion_id', $org->id)->where('nombre', 'Supervisor Nocturno')->firstOrFail();

        $this->put("/roles/{$rolCustom->id}/permisos", [
            'permisos' => ['socios.registrar', 'accesos.registrar', 'ventas.crear'],
        ])->assertRedirect()->assertSessionHas('exito');

        $this->delete("/roles/{$rolCustom->id}")->assertRedirect()->assertSessionHas('exito');
        $this->assertDatabaseMissing('roles', ['id' => $rolCustom->id]);

        $rolDefault = Rol::where('organizacion_id', $org->id)->where('predeterminado', 1)->firstOrFail();
        $this->delete("/roles/{$rolDefault->id}")->assertRedirect()->assertSessionHas('error');
    }

    public function test_puntos_venta_y_almacenes_funcionan(): void
    {
        $org = $this->registrarPropietario('profesional', 'pv');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $area = Area::where('organizacion_id', $org->id)->where('sede_id', $sede->id)->firstOrFail();

        $this->get('/almacenes')->assertOk();
        $this->post('/almacenes', [
            'sede_id' => $sede->id,
            'nombre' => 'Almacén Barra',
        ])->assertRedirect()->assertSessionHas('exito');

        $this->get('/puntos-venta')->assertOk();
        $this->post('/puntos-venta', [
            'sede_id' => $sede->id,
            'area_id' => $area->id,
            'nombre' => 'Caja Membresías',
            'vende_membresias' => '1',
        ])->assertRedirect()->assertSessionHas('exito');

        $pv = PuntoVenta::where('organizacion_id', $org->id)->where('nombre', 'Caja Membresías')->firstOrFail();
        $this->patch("/puntos-venta/{$pv->id}/estado")->assertRedirect()->assertSessionHas('exito');
        $this->assertFalse($pv->fresh()->activo);
    }

    public function test_roles_permite_renombrar_rol_personalizado_y_muestra_acciones(): void
    {
        $org = $this->registrarPropietario('profesional', 'rolren');

        $this->post('/roles', [
            'nombre' => 'Coordinador Mañana',
            'permisos' => ['socios.registrar'],
        ])->assertRedirect()->assertSessionHas('exito');

        $rol = Rol::where('organizacion_id', $org->id)->where('nombre', 'Coordinador Mañana')->firstOrFail();

        $this->get('/roles')->assertOk()
            ->assertSee('Coordinador Mañana')
            ->assertSee('Renombrar')
            ->assertSee('Permisos');

        $this->put("/roles/{$rol->id}", [
            'nombre' => 'Coordinador General',
        ])->assertRedirect()->assertSessionHas('exito');

        $this->get('/roles')->assertOk()
            ->assertSee('Coordinador General')
            ->assertDontSee('Coordinador Mañana');
    }

    public function test_puntos_venta_edita_y_rechaza_area_o_almacen_de_otra_sede(): void
    {
        $org = $this->registrarPropietario('profesional', 'pvsede');
        $sedeA = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $areaA = Area::where('organizacion_id', $org->id)->where('sede_id', $sedeA->id)->firstOrFail();
        $almacenA = Almacen::where('organizacion_id', $org->id)->where('sede_id', $sedeA->id)->firstOrFail();

        $this->post('/sedes', [
            'nombre' => 'Sede Sur',
            'codigo' => 'SUR',
            'zona_horaria' => 'America/Lima',
        ])->assertRedirect()->assertSessionHas('exito');
        $sedeB = Sede::where('organizacion_id', $org->id)->where('codigo', 'SUR')->firstOrFail();
        $areaB = Area::where('organizacion_id', $org->id)->where('sede_id', $sedeB->id)->firstOrFail();
        $almacenB = Almacen::where('organizacion_id', $org->id)->where('sede_id', $sedeB->id)->firstOrFail();

        $this->post('/puntos-venta', [
            'sede_id' => $sedeA->id,
            'area_id' => $areaA->id,
            'almacen_id' => $almacenA->id,
            'nombre' => 'Caja Principal',
            'vende_membresias' => '1',
            'vende_productos' => '1',
        ])->assertRedirect()->assertSessionHas('exito');

        $pv = PuntoVenta::where('organizacion_id', $org->id)->where('nombre', 'Caja Principal')->firstOrFail();

        $this->put("/puntos-venta/{$pv->id}", [
            'nombre' => 'Caja Central',
            'area_id' => $areaA->id,
            'almacen_id' => $almacenA->id,
            'vende_membresias' => '1',
            'vende_productos' => '1',
        ])->assertRedirect()->assertSessionHas('exito');
        $this->assertSame('Caja Central', $pv->fresh()->nombre);

        $this->put("/puntos-venta/{$pv->id}", [
            'nombre' => 'Caja Central',
            'area_id' => $areaB->id,
            'almacen_id' => $almacenA->id,
            'vende_membresias' => '1',
            'vende_productos' => '1',
        ])->assertSessionHasErrors('area_id');

        $this->put("/puntos-venta/{$pv->id}", [
            'nombre' => 'Caja Central',
            'area_id' => $areaA->id,
            'almacen_id' => $almacenB->id,
            'vende_membresias' => '1',
            'vende_productos' => '1',
        ])->assertSessionHasErrors('almacen_id');
    }

    public function test_filtros_funcionan_en_sedes_areas_puntos_venta_y_almacenes(): void
    {
        $org = $this->registrarPropietario('profesional', 'filtros');
        $sedeA = Sede::where('organizacion_id', $org->id)->firstOrFail();

        $this->post('/sedes', [
            'nombre' => 'Sede Norte',
            'codigo' => 'NOR',
            'zona_horaria' => 'America/Lima',
        ])->assertRedirect()->assertSessionHas('exito');
        $sedeB = Sede::where('organizacion_id', $org->id)->where('codigo', 'NOR')->firstOrFail();

        $this->post('/areas', ['sede_id' => $sedeA->id, 'nombre' => 'Sala Spinning', 'ubicacion' => 'Piso 2'])->assertRedirect();
        $this->post('/areas', ['sede_id' => $sedeB->id, 'nombre' => 'Piscina Norte', 'ubicacion' => 'Piso 1'])->assertRedirect();

        $this->post('/almacenes', ['sede_id' => $sedeA->id, 'nombre' => 'Bodega Suplementos'])->assertRedirect();
        $this->post('/almacenes', ['sede_id' => $sedeB->id, 'nombre' => 'Bodega Toallas'])->assertRedirect();

        $areaA = Area::where('organizacion_id', $org->id)->where('nombre', 'Sala Spinning')->firstOrFail();
        $this->post('/puntos-venta', [
            'sede_id' => $sedeA->id,
            'area_id' => $areaA->id,
            'nombre' => 'Mostrador Spinning',
            'vende_membresias' => '1',
        ])->assertRedirect();
        $pvInactivo = PuntoVenta::where('organizacion_id', $org->id)->where('nombre', 'Mostrador Spinning')->firstOrFail();
        $this->patch("/puntos-venta/{$pvInactivo->id}/estado")->assertRedirect();

        $this->get('/sedes?q=NOR')->assertOk()->assertSee('Sede Norte')->assertDontSee('Sede Centro');
        $this->get('/areas?sede_id='.$sedeA->id.'&q=Spinning')->assertOk()->assertSee('Sala Spinning')->assertDontSee('Piscina Norte');
        $this->get('/almacenes?sede_id='.$sedeB->id.'&q=Toallas')->assertOk()->assertSee('Bodega Toallas')->assertDontSee('Bodega Suplementos');
        $this->get('/puntos-venta?estado=inactivos&q=Spinning')->assertOk()->assertSee('Mostrador Spinning');
        $this->get('/puntos-venta?estado=activos&q=Spinning')->assertOk()->assertDontSee('Mostrador Spinning');
    }
}
