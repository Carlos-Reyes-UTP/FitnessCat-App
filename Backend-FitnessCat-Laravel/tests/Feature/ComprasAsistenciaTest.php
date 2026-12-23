<?php

namespace Tests\Feature;

use App\Modules\Personal\Models\Personal;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ComprasAsistenciaTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private object $pv;

    private int $empleado;

    private int $producto;

    private array $sede;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('America/Lima')->setDate(2027, 2, 1)->setTime(8, 0)->utc());
        $gym = $this->registrarPropietario('compras8');
        $this->pv = DB::table('puntos_venta')->where('organizacion_id', $gym->id)->firstOrFail();
        $this->empleado = DB::table('personal')->where('organizacion_id', $gym->id)->sole()->id;
        $this->sede = ['sede_id' => $this->pv->sede_id];
        $this->post('/productos', ['nombre' => 'Agua', 'sku' => 'AG8', 'precio' => '2.50'])->assertSessionHas('exito');
        $this->producto = DB::table('productos')->where('organizacion_id', $gym->id)->sole()->id;
    }

    private function compra(string $clave, int $costo, int $cantidad = 10): array
    {
        return $this->sede + ['clave_solicitud' => $clave, 'almacen_id' => $this->pv->almacen_id, 'items' => [
            ['producto_id' => $this->producto, 'cantidad' => $cantidad, 'costo_unitario_centimos' => $costo],
        ]];
    }

    public function test_compra_promedio_ponderado_reintento_venta_y_anulacion(): void
    {
        $proveedor = $this->postJson('/api/proveedores', $this->sede + ['nombre' => 'Agua Sur', 'ruc' => '20123456789'])->assertCreated()->json('id');
        $datos = $this->compra('primera', 100) + ['proveedor_id' => $proveedor];
        $this->postJson('/api/compras', $datos)->assertCreated()->assertJsonPath('total_centimos', 1000);
        $this->postJson('/api/compras', $datos)->assertOk();
        $this->postJson('/api/compras', $this->compra('primera', 150))->assertUnprocessable();
        $this->postJson('/api/compras', $this->compra('segunda', 130, 5))->assertCreated();
        $this->assertDatabaseHas('existencias', ['producto_id' => $this->producto, 'cantidad' => 15, 'costo_promedio_centimos' => 110]);
        $this->post('/caja/abrir', $this->sede + ['punto_venta_id' => $this->pv->id, 'apertura' => '0'])->assertSessionHas('exito');
        $turno = DB::table('turnos_caja')->where('punto_venta_id', $this->pv->id)->value('id');
        $venta = $this->postJson('/api/ventas', $this->sede + ['turno_caja_id' => $turno, 'items' => [['producto_id' => $this->producto, 'cantidad' => 2]]])->assertCreated()->json('id');
        $this->postJson('/api/compras', $this->compra('tercera', 210, 13))->assertCreated();
        $this->getJson('/api/compras?sede_id='.$this->pv->sede_id)->assertOk()->assertJsonPath('rentabilidad.0.ganancia_centimos', 280)
            ->assertJsonPath('rentabilidad.0.margen', 56);
        $this->get('/compras')->assertOk()->assertSee('Agua Sur');
        $this->patchJson("/api/ventas/$venta/anular")->assertOk();
        $this->getJson('/api/compras')->assertJsonCount(0, 'rentabilidad');
        $this->assertDatabaseHas('existencias', ['producto_id' => $this->producto, 'cantidad' => 28, 'costo_promedio_centimos' => '156.428571']);
        $this->assertDatabaseHas('bitacora_auditoria', ['accion' => 'inventario.compra', 'personal_id' => $this->empleado]);
    }

    public function test_compra_atomica_y_salidas_no_comerciales(): void
    {
        $datos = $this->compra('fallida', 120);
        $datos['items'][] = ['producto_id' => 999999999, 'cantidad' => 1, 'costo_unitario_centimos' => 2];
        $this->postJson('/api/compras', $datos)->assertUnprocessable();
        $this->assertDatabaseMissing('existencias', ['producto_id' => $this->producto]);
        $this->post('/compras', $this->compra('web', 120))->assertSessionHas('exito');
        foreach (['consumo', 'cortesia', 'vencimiento', 'dano', 'perdida'] as $tipo) {
            $mov = $this->sede + ['producto_id' => $this->producto, 'tipo' => $tipo, 'cantidad' => 1, 'nota' => 'Control'];
            $this->post('/inventario/movimientos', $mov)->assertSessionHas('exito');
            $this->assertDatabaseHas('movimientos_inventario', ['producto_id' => $this->producto, 'variacion' => -1, 'tipo' => $tipo]);
        }
        $this->assertDatabaseHas('existencias', ['producto_id' => $this->producto, 'cantidad' => 5]);
        $this->assertDatabaseMissing('ventas', ['sede_id' => $this->pv->sede_id]);
    }

    public function test_stock_previo_requiere_valoracion_y_proveedor_activo(): void
    {
        $this->post('/inventario/movimientos', $this->sede + ['producto_id' => $this->producto, 'tipo' => 'apertura', 'cantidad' => 10])->assertSessionHas('exito');
        $id = $this->postJson('/api/proveedores', $this->sede + ['nombre' => 'Sur'])->assertCreated()->json('id');
        $datos = $this->compra('inicio', 200) + ['proveedor_id' => $id];
        $this->postJson('/api/compras', $datos)->assertUnprocessable()->assertJsonValidationErrors('items');
        $datos['items'][0]['inicial'] = '1.10';
        $datos['items'][0]['costo'] = '2.00';
        unset($datos['items'][0]['costo_unitario_centimos']);
        $this->post('/compras', $datos)->assertSessionHas('exito');
        $this->assertDatabaseHas('existencias', ['producto_id' => $this->producto, 'cantidad' => 20, 'costo_promedio_centimos' => 155]);
        $this->putJson("/api/proveedores/$id", $this->sede + ['nombre' => 'Sur', 'activo' => false])->assertOk()->assertJsonPath('activo', false);
        $this->postJson('/api/compras', $this->compra('inactivo', 200) + ['proveedor_id' => $id])->assertJsonValidationErrors('proveedor_id');
    }

    public function test_personal_sin_gestion_solo_consulta_su_jornada(): void
    {
        $this->horario();
        $rol = DB::table('roles')->where('organizacion_id', $this->pv->organizacion_id)->where('nombre', 'Entrenador')->value('id');
        $id = $this->postJson('/api/personal', ['nombre' => 'Ana Ruiz', 'correo' => 'anagym@fitnesscat.local', 'contrasena' => 'Secreto123!',
            'asignaciones' => [$this->sede + ['rol_id' => $rol]]])->assertCreated()->json('id');
        $this->postJson('/api/asistencia/horarios', $this->sede + ['personal_id' => $id, 'desde' => '2027-02-01', 'hasta' => '2027-02-01', 'inicio' => '08:00', 'fin' => '13:00'])->assertCreated();
        $this->terminal();
        $this->actingAs(Personal::findOrFail($id)->usuario);
        $this->getJson('/api/asistencia')->assertOk()->assertJsonCount(1, 'jornadas')->assertJsonPath('gestiona', false);
        $this->postJson('/api/asistencia/terminal', $this->sede)->assertForbidden();
        $this->postJson('/api/asistencia/marcar', $this->sede + ['tipo' => 'entrada'])->assertOk()->assertJsonPath('personal_id', $id);
        $this->getJson('/api/compras')->assertForbidden();
        $this->postJson('/api/compras', $this->compra('sinpermiso', 100))->assertForbidden();
    }

    public function test_horario_futuro_cancelable_y_salida_revisada_una_vez(): void
    {
        $id = $this->horario('22:00', '06:00');
        $this->postJson('/api/asistencia/horarios', $this->sede + ['personal_id' => $this->empleado, 'desde' => '2027-02-02', 'hasta' => '2027-02-02', 'inicio' => '05:00', 'fin' => '13:00'])->assertUnprocessable();
        $this->deleteJson("/api/asistencia/horarios/$id")->assertOk();
        $id = $this->horario();
        $this->terminal();
        $this->postJson('/api/asistencia/marcar', $this->sede + ['tipo' => 'entrada'])->assertOk();
        $this->deleteJson("/api/asistencia/horarios/$id")->assertUnprocessable();
        $this->travel(16)->hours();
        $this->postJson('/api/asistencia/marcar', $this->sede + ['tipo' => 'salida'])->assertUnprocessable();
        $url = "/api/asistencia/$id/justificar";
        $datos = ['motivo' => 'Olvidó marcar', 'salida' => '2027-02-01T16:30'];
        $this->postJson($url, $datos)->assertOk()->assertJsonPath('trabajados_minutos', 510);
        $this->postJson($url, $datos)->assertUnprocessable();
    }

    private function horario(string $inicio = '07:50', string $fin = '16:00'): int
    {
        return $this->postJson('/api/asistencia/horarios', $this->sede + ['personal_id' => $this->empleado, 'desde' => '2027-02-01', 'hasta' => '2027-02-01', 'inicio' => $inicio, 'fin' => $fin])->assertCreated()->json('id');
    }

    private function terminal(): void
    {
        $token = $this->postJson('/api/asistencia/terminal', $this->sede)->assertCreated()->json('token');
        $this->withHeader('X-Terminal', $token);
    }

    public function test_marcacion_exige_terminal_respeta_identidad_y_no_afecta_aforo(): void
    {
        $this->horario();
        $entrada = $this->sede + ['tipo' => 'entrada', 'personal_id' => 999999];
        $this->postJson('/api/asistencia/marcar', $entrada)->assertForbidden();
        $this->terminal();
        $this->postJson('/api/asistencia/marcar', $entrada)->assertOk()->assertJsonPath('personal_id', $this->empleado)->assertJsonPath('tardanza_minutos', 10);
        $this->postJson('/api/asistencia/marcar', $entrada)->assertUnprocessable();
        $this->travel(7)->hours();
        $this->postJson('/api/asistencia/marcar', $this->sede + ['tipo' => 'salida'])->assertOk()->assertJsonPath('trabajados_minutos', 420)->assertJsonPath('anticipada_minutos', 60);
        $this->assertDatabaseMissing('registros_acceso', $this->sede);
        $this->get('/asistencia')->assertOk()->assertSee('07:50')
            ->assertSee('Completada con tardanza')->assertSee('Tardanza 10 min')
            ->assertDontSee('Corregir salida');
        $this->deleteJson('/api/asistencia/terminal', $this->sede)->assertOk();
        $this->postJson('/api/asistencia/marcar', $entrada)->assertForbidden();
    }

    public function test_ausencia_justificada_y_reporte_mensual(): void
    {
        $id = $this->horario();
        $this->travel(9)->hours();
        $this->getJson('/api/asistencia')->assertOk()->assertJsonPath('jornadas.0.estado', 'ausente');
        $this->postJson("/api/asistencia/$id/justificar", ['motivo' => 'Permiso'])->assertOk();
        $this->getJson('/api/asistencia?mes=2027-02')->assertJsonPath('jornadas.0.estado', 'justificada');
        $this->getJson('/api/asistencia?mes=2027-03')->assertJsonCount(0, 'jornadas');
    }

    public function test_turno_nocturno_y_salida_olvidada(): void
    {
        $this->horario('22:00', '06:00');
        $this->travel(14)->hours();
        $this->terminal();
        $this->postJson('/api/asistencia/marcar', $this->sede + ['tipo' => 'entrada'])->assertOk();
        $this->travel(9)->hours();
        $this->getJson('/api/asistencia')->assertJsonPath('jornadas.0.estado', 'sin salida');
        $this->postJson('/api/asistencia/marcar', $this->sede + ['tipo' => 'salida'])->assertOk()->assertJsonPath('trabajados_minutos', 540);
    }

    public function test_programacion_masiva_para_varios_trabajadores_y_omision_de_conflictos(): void
    {
        $rol = DB::table('roles')->where('organizacion_id', $this->pv->organizacion_id)->where('nombre', 'Entrenador')->value('id');
        $emp2 = $this->postJson('/api/personal', [
            'nombre' => 'Luis Prado',
            'correo' => 'luis.prado@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'asignaciones' => [$this->sede + ['rol_id' => $rol]],
        ])->assertCreated()->json('id');

        // Jornada previa para el primer trabajador el 2027-02-02
        $this->postJson('/api/asistencia/horarios', $this->sede + [
            'personal_id' => $this->empleado,
            'desde' => '2027-02-02',
            'hasta' => '2027-02-02',
            'inicio' => '06:00',
            'fin' => '14:00',
        ])->assertCreated();

        $lote = $this->sede + [
            'personal_ids' => [$this->empleado, $emp2],
            'desde' => '2027-02-02',
            'hasta' => '2027-02-04',
            'inicio' => '06:00',
            'fin' => '14:00',
            'omitir_conflictos' => false,
        ];

        // Sin omitir_conflictos, falla atómicamente y no crea jornadas para el segundo trabajador
        $this->postJson('/api/asistencia/horarios', $lote)->assertUnprocessable()->assertJsonValidationErrors('desde');
        $this->assertSame(0, DB::table('jornadas_personal')->where('personal_id', $emp2)->count());

        // Con omitir_conflictos, crea las 5 jornadas disponibles (2 para emp1 + 3 para emp2) y omite 1
        $this->post('/asistencia/horarios', array_replace($lote, ['omitir_conflictos' => 1]))
            ->assertRedirect()
            ->assertSessionHas('exito');

        $this->assertSame(3, DB::table('jornadas_personal')->where('personal_id', $this->empleado)->count());
        $this->assertSame(3, DB::table('jornadas_personal')->where('personal_id', $emp2)->count());
        $this->assertDatabaseHas('bitacora_auditoria', [
            'accion' => 'personal.horario',
            'sede_id' => $this->pv->sede_id,
        ]);

        $dia = array_replace($lote, ['desde' => '2027-02-05', 'hasta' => '2027-02-05', 'omitir_conflictos' => true]);
        $this->postJson('/api/asistencia/horarios', array_replace($dia, ['personal_ids' => [$this->empleado]]))->assertCreated();
        $this->postJson('/api/asistencia/horarios', $dia)->assertCreated()
            ->assertJsonPath('seleccionados', 2)->assertJsonPath('trabajadores', 1)
            ->assertJsonPath('creadas', 1)->assertJsonPath('omitidas', 1);
        $dia['desde'] = $dia['hasta'] = '2027-02-06';
        $this->postJson('/api/asistencia/horarios', array_replace($dia, ['personal_ids' => [$this->empleado]]))->assertCreated();
        $this->post('/asistencia/horarios', $dia)->assertSessionHas('exito', fn ($mensaje) => str_contains($mensaje, '1 jornada para 1 trabajador'));

        // Reintentar con todo ocupado devuelve error de validación
        $this->postJson('/api/asistencia/horarios', array_replace($lote, ['omitir_conflictos' => true]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('desde');
    }

    public function test_reparto_con_plantilla_conserva_dias_personalizados_tras_un_conflicto(): void
    {
        $this->horario();
        $plantilla = $this->postJson('/api/asistencia/plantillas', $this->sede + [
            'nombre' => 'Mañana', 'inicio' => '08:00', 'fin' => '16:00', 'dias' => [1, 2, 3, 4, 5],
        ])->assertCreated()->json('id');

        $this->from('/horarios')->post('/asistencia/horarios', $this->sede + [
            'plantilla_horario_id' => $plantilla, 'personal_ids' => [$this->empleado],
            'desde' => '2027-02-01', 'hasta' => '2027-02-05', 'omitir_conflictos' => '0',
            'seleccion_dias' => '1', 'dias' => ['1', '3'],
        ])->assertRedirect('/horarios')->assertSessionHasErrors('desde');

        $this->get('/horarios')->assertOk()->assertSee('[1,3]', false);
    }

    public function test_crud_plantillas_horario_y_reparto_en_lote(): void
    {
        $rol = DB::table('roles')->where('organizacion_id', $this->pv->organizacion_id)->where('nombre', 'Entrenador')->value('id');
        $emp2 = $this->postJson('/api/personal', [
            'nombre' => 'Ana Torres',
            'correo' => 'ana.torres@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'asignaciones' => [$this->sede + ['rol_id' => $rol]],
        ])->assertCreated()->json('id');

        $payload = $this->sede + [
            'nombre' => 'Apertura 5:30',
            'inicio' => '05:30',
            'fin' => '13:30',
            'dias' => [1, 2, 3, 4, 5, 6],
        ];

        // Crear plantilla y verificar vista /horarios
        $plantillaId = $this->postJson('/api/asistencia/plantillas', $payload)->assertCreated()->json('id');
        $this->get('/horarios')->assertOk()->assertSee('Apertura 5:30')->assertSee('05:30 a 13:30');

        // Nombre duplicado en misma sede (case-insensitive)
        $this->postJson('/api/asistencia/plantillas', array_replace($payload, ['nombre' => 'apertura 5:30']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nombre');

        // Editar plantilla
        $this->putJson("/api/asistencia/plantillas/{$plantillaId}", array_replace($payload, ['fin' => '14:00']))
            ->assertOk()
            ->assertJsonPath('fin', '14:00');

        // Repartir usando la plantilla guardada (sin enviar inicio/fin explícitos)
        $this->post('/asistencia/horarios', $this->sede + [
            'plantilla_horario_id' => $plantillaId,
            'personal_ids' => [$this->empleado, $emp2],
            'desde' => '2027-02-01',
            'hasta' => '2027-02-03',
            'omitir_conflictos' => 1,
        ])->assertRedirect()->assertSessionHas('exito');

        $this->assertSame(6, DB::table('jornadas_personal')->where('sede_id', $this->pv->sede_id)->count());
        $this->get('/asistencia')->assertOk()->assertSee('05:30')->assertSee('14:00');

        // Eliminar plantilla conserva las jornadas ya creadas
        $this->deleteJson("/api/asistencia/plantillas/{$plantillaId}")->assertOk();
        $this->assertDatabaseMissing('plantillas_horario', ['id' => $plantillaId]);
        $this->assertSame(6, DB::table('jornadas_personal')->where('sede_id', $this->pv->sede_id)->count());

        // Personal sin permiso personal.gestionar no accede a /horarios ni puede crear plantillas
        $this->actingAs(Personal::findOrFail($emp2)->usuario);
        $this->get('/horarios')->assertForbidden();
        $this->postJson('/api/asistencia/plantillas', $payload)->assertForbidden();
    }

    public function test_guardar_plantilla_y_repartir_en_un_solo_paso(): void
    {
        $payload = $this->sede + [
            'personal_ids' => [$this->empleado],
            'desde' => '2027-02-01',
            'hasta' => '2027-02-03',
            'inicio' => '14:00',
            'fin' => '20:00',
            'dias' => [1, 2, 3, 4, 5],
            'omitir_conflictos' => 1,
            'guardar_plantilla' => 1,
            'nombre_plantilla' => 'Tarde Express',
        ];

        $this->post('/asistencia/horarios', $payload)
            ->assertRedirect()
            ->assertSessionHas('exito', fn ($mensaje) => str_contains($mensaje, 'Tarde Express'))
            ->assertSessionHas('plantilla_seleccionada_id');

        $this->assertDatabaseHas('plantillas_horario', [
            'sede_id' => $this->pv->sede_id,
            'nombre' => 'Tarde Express',
        ]);
        $this->assertSame(3, DB::table('jornadas_personal')->where('sede_id', $this->pv->sede_id)->count());

        // Nombre duplicado debe reportarse bajo nombre_plantilla sin crear nuevas jornadas
        $this->postJson('/api/asistencia/horarios', array_replace($payload, [
            'desde' => '2027-02-08',
            'hasta' => '2027-02-08',
            'nombre_plantilla' => 'tarde express',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nombre_plantilla');

        $this->assertSame(3, DB::table('jornadas_personal')->where('sede_id', $this->pv->sede_id)->count());
    }

    public function test_horarios_muestra_resumen_por_sede_y_jornadas_en_otra_sede(): void
    {
        $rolEntrenador = DB::table('roles')->where('organizacion_id', $this->pv->organizacion_id)->where('nombre', 'Entrenador')->value('id');
        $sede2 = $this->postJson('/api/sedes', [
            'nombre' => 'Sede Norte',
            'codigo' => 'NOR',
            'zona_horaria' => 'America/Lima',
        ])->assertCreated()->json('id');

        $empMulti = $this->postJson('/api/personal', [
            'nombre' => 'Carlos Multisede',
            'correo' => 'carlos.multi@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'asignaciones' => [
                ['sede_id' => $this->pv->sede_id, 'rol_id' => $rolEntrenador],
                ['sede_id' => $sede2, 'rol_id' => $rolEntrenador],
            ],
        ])->assertCreated()->json('id');

        $empExclusivo = $this->postJson('/api/personal', [
            'nombre' => 'Lucía Centro',
            'correo' => 'lucia.centro@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'asignaciones' => [
                ['sede_id' => $this->pv->sede_id, 'rol_id' => $rolEntrenador],
            ],
        ])->assertCreated()->json('id');

        // Jornada en Sede Norte para el empleado multisede
        $this->postJson('/api/asistencia/horarios', [
            'sede_id' => $sede2,
            'personal_ids' => [$empMulti],
            'desde' => '2027-02-02',
            'hasta' => '2027-02-03',
            'inicio' => '08:00',
            'fin' => '14:00',
        ])->assertCreated();

        $resp = $this->getJson("/api/asistencia/plantillas?sede_id={$this->pv->sede_id}&mes=2027-02")->assertOk();
        $resumenSedes = collect($resp->json('resumenSedes'));
        $equipo = collect($resp->json('equipo'));

        $this->assertSame(2, $resumenSedes->count());
        $this->assertSame(3, $resumenSedes->firstWhere('id', $this->pv->sede_id)['equipo_count']);
        $this->assertSame(2, $resumenSedes->firstWhere('id', $sede2)['equipo_count']);
        $this->assertSame(1, $resumenSedes->firstWhere('id', $sede2)['sin_horario_count']);

        $multi = $equipo->firstWhere('id', $empMulti);
        $this->assertSame('multisede', $multi['alcance']);
        $this->assertSame(2, $multi['sedes_count']);
        $this->assertSame(0, $multi['jornadas_mes']);
        $this->assertSame(2, $multi['jornadas_otras_sedes']);

        $excl = $equipo->firstWhere('id', $empExclusivo);
        $this->assertSame('exclusivo', $excl['alcance']);
        $this->assertSame(1, $excl['sedes_count']);
        $this->assertSame(0, $excl['jornadas_otras_sedes']);

        $this->get("/horarios?sede_id={$this->pv->sede_id}&mes=2027-02")
            ->assertOk()
            ->assertSee('Sede Centro')
            ->assertSee('Sede Norte')
            ->assertSee('Equipo de Sede Centro')
            ->assertSee('Carlos Multisede');
    }
}
