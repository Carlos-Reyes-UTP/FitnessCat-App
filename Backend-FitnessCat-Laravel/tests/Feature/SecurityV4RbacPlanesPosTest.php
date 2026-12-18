<?php

namespace Tests\Feature;

use App\Modules\Membresias\Models\ContratoServicio;
use App\Modules\Membresias\Models\OfertaComercial;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityV4RbacPlanesPosTest extends TestCase
{
    use DatabaseTransactions;

    public function test_prueba_gratuita_por_defecto_es_plus_y_valida_matriz_de_plan_basico_plus_y_profesional(): void
    {
        $ofertaBasico = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'basico')->firstOrFail();
        $ofertaProLocal = OfertaComercial::where('modalidad', 'local')->where('nivel', 'profesional')->firstOrFail();
        $ofertaProNube = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'profesional')->firstOrFail();

        config(['fitnesscat.modalidad' => 'nube']);
        // 1. Registro sin oferta_id -> prueba gratuita por defecto = Nube + Plus (14 días)
        $regPlus = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Plus',
            'correo' => 'dueno.plus@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Trial Plus',
            'organizacion_identificador' => 'gym-trial-plus',
        ])->assertCreated();

        $regPlus->assertJsonPath('organizaciones.0.plan.nivel', 'plus')
            ->assertJsonPath('organizaciones.0.plan.modalidad', 'nube')
            ->assertJsonPath('organizaciones.0.plan.en_prueba', true);

        $tokenPlus = $regPlus->json('token');
        $sedePlusId = $regPlus->json('organizaciones.0.sedes.0.id');
        $almacenPlusId = $regPlus->json('organizaciones.0.sedes.0.almacenes.0.id');

        // Plus SÍ permite áreas, múltiples almacenes, múltiples POS, alertas de stock mínimo y movimientos detallados
        $areaTiendaId = $this->withToken($tokenPlus)->postJson('/api/areas', [
            'sede_id' => $sedePlusId,
            'nombre' => 'Tienda',
            'ubicacion' => 'Piso 2',
        ])->assertCreated()->json('id');

        $this->withToken($tokenPlus)->postJson('/api/almacenes', [
            'sede_id' => $sedePlusId,
            'nombre' => 'Depósito Sótano',
        ])->assertCreated();

        $this->withToken($tokenPlus)->postJson('/api/puntos-venta', [
            'sede_id' => $sedePlusId,
            'area_id' => $areaTiendaId,
            'almacen_id' => $almacenPlusId,
            'nombre' => 'Tienda',
            'vende_membresias' => false,
            'vende_productos' => true,
        ])->assertCreated();

        $this->withToken($tokenPlus)->getJson('/api/inventario/existencias?bajo_minimo=1')->assertOk();
        $this->withToken($tokenPlus)->getJson('/api/inventario/movimientos')->assertOk();

        // Plus NO permite roles personalizados ni múltiples sedes (requiere Profesional) -> 403
        $this->withToken($tokenPlus)->postJson('/api/roles', [
            'nombre' => 'Supervisor Nocturno',
            'permisos' => ['accesos.registrar', 'inventario.ver'],
        ])->assertStatus(403);

        $this->withToken($tokenPlus)->postJson('/api/sedes', [
            'codigo' => 'S02',
            'nombre' => 'Segunda Sede',
            'zona_horaria' => 'America/Lima',
        ])->assertStatus(403);

        // 2. Plan Básico: operaciones diarias OK, bloquea funciones de Plus/Profesional (403)
        $this->app['auth']->forgetGuards();
        $regBasico = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Basico',
            'correo' => 'dueno.basico@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Basico',
            'organizacion_identificador' => 'gym-basico-v4',
            'oferta_id' => $ofertaBasico->id,
        ])->assertCreated();

        $tokenBasico = $regBasico->json('token');
        $sedeBasicoId = $regBasico->json('organizaciones.0.sedes.0.id');
        $areaBasicoId = $regBasico->json('organizaciones.0.sedes.0.areas.0.id');
        $almacenBasicoId = $regBasico->json('organizaciones.0.sedes.0.almacenes.0.id');
        $pvBasicoId = $regBasico->json('organizaciones.0.sedes.0.puntos_venta.0.id');

        // En Básico: producto nuevo se auto-habilita en su único POS y puede venderse con normalidad
        $prodBasicoId = $this->withToken($tokenBasico)->postJson('/api/productos', [
            'sku' => 'BAS-AGUA',
            'nombre' => 'Agua Básica',
            'precio_centimos' => 300,
        ])->assertCreated()->json('id');

        $this->withToken($tokenBasico)->postJson('/api/inventario/movimientos', [
            'sede_id' => $sedeBasicoId,
            'producto_id' => $prodBasicoId,
            'tipo' => 'apertura',
            'variacion' => 5,
            'clave_solicitud' => 'INV-BAS-1',
        ])->assertCreated();

        $turnoBasicoId = $this->withToken($tokenBasico)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeBasicoId,
            'apertura_centimos' => 1000,
        ])->assertCreated()->json('id');

        $this->withToken($tokenBasico)->postJson('/api/ventas', [
            'sede_id' => $sedeBasicoId,
            'turno_caja_id' => $turnoBasicoId,
            'clave_solicitud' => 'VTA-BAS-1',
            'items' => [['producto_id' => $prodBasicoId, 'cantidad' => 1]],
            'pago' => ['metodo' => 'efectivo', 'importe_centimos' => 300],
        ])->assertCreated();

        // Básico bloquea: 2.º POS, productos por POS, 2.º almacén, áreas, roles por área, bajo mínimo, movimientos detallados
        $this->withToken($tokenBasico)->postJson('/api/puntos-venta', [
            'sede_id' => $sedeBasicoId,
            'area_id' => $areaBasicoId,
            'almacen_id' => $almacenBasicoId,
            'nombre' => 'Caja Extra',
            'vende_membresias' => false,
            'vende_productos' => true,
        ])->assertStatus(403);

        $this->withToken($tokenBasico)->putJson("/api/puntos-venta/{$pvBasicoId}/productos", [
            'producto_ids' => [$prodBasicoId],
        ])->assertStatus(403);

        $this->withToken($tokenBasico)->postJson('/api/almacenes', [
            'sede_id' => $sedeBasicoId,
            'nombre' => 'Almacén 2',
        ])->assertStatus(403);

        $this->withToken($tokenBasico)->postJson('/api/areas', [
            'sede_id' => $sedeBasicoId,
            'nombre' => 'Cafetería',
        ])->assertStatus(403);

        $this->withToken($tokenBasico)->getJson('/api/inventario/existencias?bajo_minimo=1')->assertStatus(403);
        $this->withToken($tokenBasico)->getJson('/api/inventario/movimientos')->assertStatus(403);

        $rolVendedorBasico = collect($this->withToken($tokenBasico)->getJson('/api/roles')->assertOk()->json('data'))
            ->firstWhere('nombre', 'Vendedor');

        $this->withToken($tokenBasico)->postJson('/api/personal', [
            'nombre' => 'Vendedor Area',
            'correo' => 'vend.area.bas@fitnesscat.local',
            'contrasena' => 'Operador9!',
            'asignaciones' => [
                ['rol_id' => $rolVendedorBasico['id'], 'sede_id' => $sedeBasicoId, 'area_id' => $areaBasicoId],
            ],
        ])->assertStatus(403);

        // 3. Profesional Local: permite roles personalizados, pero NO múltiples sedes (exclusivo Cloud)
        $this->app['auth']->forgetGuards();
        config(['fitnesscat.modalidad' => 'local']);
        $regProLocal = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Pro Local',
            'correo' => 'dueno.prolocal@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Pro Local',
            'organizacion_identificador' => 'gym-pro-local',
            'oferta_id' => $ofertaProLocal->id,
        ])->assertCreated();

        $tokenProLocal = $regProLocal->json('token');

        $rolCustomId = $this->withToken($tokenProLocal)->postJson('/api/roles', [
            'nombre' => 'Supervisor Turno',
            'permisos' => ['accesos.registrar', 'inventario.ver', 'caja.operar'],
        ])->assertCreated()->json('id');

        $this->withToken($tokenProLocal)->putJson("/api/roles/{$rolCustomId}/permisos", [
            'permisos' => ['accesos.registrar', 'inventario.ver'],
        ])->assertOk();

        $this->withToken($tokenProLocal)->postJson('/api/sedes', [
            'codigo' => 'LOC2',
            'nombre' => 'Segunda Sede Local',
            'zona_horaria' => 'America/Lima',
        ])->assertStatus(403);

        // 4. Profesional Cloud: permite roles personalizados + múltiples sedes + reporte consolidado
        $this->app['auth']->forgetGuards();
        config(['fitnesscat.modalidad' => 'nube']);
        $regProNube = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Pro Nube',
            'correo' => 'dueno.pronube@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Pro Nube',
            'organizacion_identificador' => 'gym-pro-nube',
            'oferta_id' => $ofertaProNube->id,
        ])->assertCreated();

        $tokenProNube = $regProNube->json('token');

        $this->withToken($tokenProNube)->postJson('/api/sedes', [
            'codigo' => 'S02',
            'nombre' => 'Sede Dos Cloud',
            'zona_horaria' => 'America/Lima',
        ])->assertCreated();

        $this->withToken($tokenProNube)->getJson('/api/reportes/ventas')->assertOk();
    }

    public function test_casos_leeme_v4_multiples_pos_compartiendo_almacen_y_permisos_por_area(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Elena Propietaria',
            'correo' => 'elena.v4pos@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Casos V4',
            'organizacion_identificador' => 'gym-casos-v4',
        ])->assertCreated();

        $tokenProp = $registro->json('token');
        $sedeId = $registro->json('organizaciones.0.sedes.0.id');
        $areaRecepId = $registro->json('organizaciones.0.sedes.0.areas.0.id');
        $almacenId = $registro->json('organizaciones.0.sedes.0.almacenes.0.id');
        $pvRecepId = $registro->json('organizaciones.0.sedes.0.puntos_venta.0.id');

        // Crear áreas Tienda y Cafetería + sus POS compartiendo el mismo almacén Principal
        $areaTiendaId = $this->withToken($tokenProp)->postJson('/api/areas', [
            'sede_id' => $sedeId,
            'nombre' => 'Tienda',
            'ubicacion' => 'Piso 2',
        ])->assertCreated()->json('id');

        $areaCafeId = $this->withToken($tokenProp)->postJson('/api/areas', [
            'sede_id' => $sedeId,
            'nombre' => 'Cafetería',
            'ubicacion' => 'Piso 3',
        ])->assertCreated()->json('id');

        $pvTiendaId = $this->withToken($tokenProp)->postJson('/api/puntos-venta', [
            'sede_id' => $sedeId,
            'area_id' => $areaTiendaId,
            'almacen_id' => $almacenId,
            'nombre' => 'Tienda',
            'vende_membresias' => false,
            'vende_productos' => true,
        ])->assertCreated()->json('id');

        $pvCafeId = $this->withToken($tokenProp)->postJson('/api/puntos-venta', [
            'sede_id' => $sedeId,
            'area_id' => $areaCafeId,
            'almacen_id' => $almacenId,
            'nombre' => 'Cafetería',
            'vende_membresias' => false,
            'vende_productos' => true,
        ])->assertCreated()->json('id');

        // Dos productos: Agua y Proteína en almacén Principal (10 botellas, 6 proteínas)
        $aguaId = $this->withToken($tokenProp)->postJson('/api/productos', [
            'sku' => 'V4-AGUA',
            'nombre' => 'Agua 500 ml',
            'precio_centimos' => 300,
        ])->assertCreated()->json('id');

        $proteinaId = $this->withToken($tokenProp)->postJson('/api/productos', [
            'sku' => 'V4-PROT',
            'nombre' => 'Proteína 1 kg',
            'precio_centimos' => 15000,
        ])->assertCreated()->json('id');

        // Recepción solo Agua; Tienda solo Proteína; Cafetería ambos
        $this->withToken($tokenProp)->putJson("/api/puntos-venta/{$pvRecepId}/productos", [
            'producto_ids' => [$aguaId],
        ])->assertOk();
        $this->withToken($tokenProp)->putJson("/api/puntos-venta/{$pvTiendaId}/productos", [
            'producto_ids' => [$proteinaId],
        ])->assertOk();
        $this->withToken($tokenProp)->putJson("/api/puntos-venta/{$pvCafeId}/productos", [
            'producto_ids' => [$aguaId, $proteinaId],
        ])->assertOk();

        $this->withToken($tokenProp)->postJson('/api/inventario/movimientos', [
            'sede_id' => $sedeId,
            'almacen_id' => $almacenId,
            'producto_id' => $aguaId,
            'tipo' => 'apertura',
            'variacion' => 10,
            'clave_solicitud' => 'V4-INV-AGUA',
        ])->assertCreated();

        // Ana combina Recepcionista + Vendedor SOLO en el área Recepción
        $roles = collect($this->withToken($tokenProp)->getJson('/api/roles')->assertOk()->json('data'));
        $rolRecep = $roles->firstWhere('nombre', 'Recepcionista');
        $rolVendedor = $roles->firstWhere('nombre', 'Vendedor');

        $this->withToken($tokenProp)->postJson('/api/personal', [
            'nombre' => 'Ana Recepcion',
            'correo' => 'ana.v4area@fitnesscat.local',
            'contrasena' => 'Operador9!',
            'asignaciones' => [
                ['rol_id' => $rolRecep['id'], 'sede_id' => $sedeId, 'area_id' => $areaRecepId],
                ['rol_id' => $rolVendedor['id'], 'sede_id' => $sedeId, 'area_id' => $areaRecepId],
            ],
        ])->assertCreated();

        $this->app['auth']->forgetGuards();
        $tokenAna = $this->postJson('/api/auth/login', [
            'correo' => 'ana.v4area@fitnesscat.local',
            'contrasena' => 'Operador9!',
        ])->assertOk()->json('token');

        $this->app['auth']->forgetGuards();

        // Ana NO puede abrir caja en Tienda (otra área) -> 403
        $this->withToken($tokenAna)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeId,
            'punto_venta_id' => $pvTiendaId,
            'apertura_centimos' => 5000,
        ])->assertStatus(403);

        // Ana SÍ abre caja en Recepción
        $turnoRecepId = $this->withToken($tokenAna)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeId,
            'punto_venta_id' => $pvRecepId,
            'apertura_centimos' => 10000,
        ])->assertCreated()->json('id');

        // En Recepción NO puede vender Proteína (no está en punto_venta_productos de Recepción) -> 422
        $this->withToken($tokenAna)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoRecepId,
            'clave_solicitud' => 'V4-VTA-NO-HAB',
            'items' => [['producto_id' => $proteinaId, 'cantidad' => 1]],
        ])->assertStatus(422);

        // En Recepción SÍ vende 2 Aguas -> stock compartido en Principal baja a 8
        $this->withToken($tokenAna)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoRecepId,
            'clave_solicitud' => 'V4-VTA-AGUA',
            'items' => [['producto_id' => $aguaId, 'cantidad' => 2]],
            'pago' => ['metodo' => 'efectivo', 'importe_centimos' => 600],
        ])->assertCreated();

        // Propietario abre caja simultánea en Cafetería (múltiples POS abiertos en misma sede) y vende 3 Aguas -> stock baja a 5
        $this->app['auth']->forgetGuards();
        $turnoCafeId = $this->withToken($tokenProp)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeId,
            'punto_venta_id' => $pvCafeId,
            'apertura_centimos' => 5000,
        ])->assertCreated()->json('id');

        $this->withToken($tokenProp)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoCafeId,
            'clave_solicitud' => 'V4-VTA-CAFE',
            'items' => [['producto_id' => $aguaId, 'cantidad' => 3]],
            'pago' => ['metodo' => 'efectivo', 'importe_centimos' => 900],
        ])->assertCreated();

        // El inventario compartido en Principal reporta exactamente 5 botellas (no duplicadas)
        $this->withToken($tokenProp)
            ->getJson("/api/inventario/existencias?sede_id={$sedeId}&producto_id={$aguaId}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cantidad', 5);
    }

    public function test_plan_basico_bloquea_multiples_turnos_abiertos_simultaneos_tras_downgrade(): void
    {
        $ofertaBasico = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'basico')->firstOrFail();

        // 1. Arranca en prueba Plus y crea un segundo punto de venta
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Downgrade',
            'correo' => 'dueno.downgrade@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Downgrade',
            'organizacion_identificador' => 'gym-downgrade-pos',
        ])->assertCreated();

        $token = $registro->json('token');
        $orgId = $registro->json('organizaciones.0.organizacion.id');
        $sedeId = $registro->json('organizaciones.0.sedes.0.id');
        $areaRecepId = $registro->json('organizaciones.0.sedes.0.areas.0.id');
        $almacenId = $registro->json('organizaciones.0.sedes.0.almacenes.0.id');
        $pv1Id = $registro->json('organizaciones.0.sedes.0.puntos_venta.0.id');

        $pv2Id = $this->withToken($token)->postJson('/api/puntos-venta', [
            'sede_id' => $sedeId,
            'area_id' => $areaRecepId,
            'almacen_id' => $almacenId,
            'nombre' => 'Caja 2',
            'vende_membresias' => false,
            'vende_productos' => true,
        ])->assertCreated()->json('id');

        // 2. Simula downgrade del contrato a Básico
        ContratoServicio::where('organizacion_id', $orgId)->update([
            'oferta_inicial_id' => $ofertaBasico->id,
        ]);

        // Abre turno en POS 1 -> OK
        $turno1Id = $this->withToken($token)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeId,
            'punto_venta_id' => $pv1Id,
            'apertura_centimos' => 1000,
        ])->assertCreated()->json('id');

        // Intenta abrir turno simultáneo en POS 2 estando en Básico -> 403
        $this->withToken($token)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeId,
            'punto_venta_id' => $pv2Id,
            'apertura_centimos' => 1000,
        ])->assertStatus(403);

        // Al cerrar el turno 1, sí puede abrir un turno en POS 2
        $this->withToken($token)->postJson("/api/caja/turnos/{$turno1Id}/cerrar", [
            'conteo_centimos' => 1000,
        ])->assertOk();

        $this->withToken($token)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeId,
            'punto_venta_id' => $pv2Id,
            'apertura_centimos' => 1000,
        ])->assertCreated();
    }
}
