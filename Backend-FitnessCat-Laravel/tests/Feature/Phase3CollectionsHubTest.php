<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\Rol;
use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\Pago;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase3CollectionsHubTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private function crearStaffYEntrar(Organizacion $org, string $rolNombre, string $correo): void
    {
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $rol = Rol::where('organizacion_id', $org->id)->where('nombre', $rolNombre)->firstOrFail();

        $this->post('/personal', [
            'nombre' => "{$rolNombre} P3",
            'correo' => $correo,
            'contrasena' => 'Secreto123!',
            'rol_id' => $rol->id,
            'sede_ids' => [$sede->id],
        ])->assertRedirect()->assertSessionHas('exito');

        $personalId = (int) DB::table('personal')
            ->join('usuarios', 'usuarios.id', '=', 'personal.usuario_id')
            ->where('personal.organizacion_id', $org->id)
            ->where('usuarios.correo', $correo)
            ->value('personal.id');

        $this->actingAs(Personal::findOrFail($personalId)->usuario);
    }

    public function test_empty_por_cobrar_collapses_to_calm_strip(): void
    {
        $this->registrarPropietario('p3-empty');

        $this->get('/pagos')->assertOk()
            ->assertSee('Sin cobros pendientes')
            ->assertDontSee('Cobros pendientes');
    }

    public function test_por_cobrar_queue_and_volver_redirects_avoid_cobrar_loop(): void
    {
        $org = $this->registrarPropietario('p3-queue');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $almacen = Almacen::where('organizacion_id', $org->id)->where('sede_id', $sede->id)->firstOrFail();
        $pvId = (int) DB::table('puntos_venta')->where('organizacion_id', $org->id)->value('id');

        $this->post('/planes', [
            'nombre' => 'Plan Mensual P3',
            'precio' => '90.00',
            'duracion' => 1,
            'unidad' => 'mes',
        ])->assertRedirect();
        $planId = (int) DB::table('planes')->where('organizacion_id', $org->id)->value('id');

        $this->post('/socios', ['numero_socio' => 'P3-01', 'nombre_completo' => 'Aaron Risco'])->assertRedirect();
        $this->post('/socios', ['numero_socio' => 'P3-02', 'nombre_completo' => 'Lucía Vega'])->assertRedirect();
        $socio1 = (int) DB::table('socios')->where('organizacion_id', $org->id)->where('numero_socio', 'P3-01')->value('id');
        $socio2 = (int) DB::table('socios')->where('organizacion_id', $org->id)->where('numero_socio', 'P3-02')->value('id');

        foreach ([$socio1, $socio2] as $sid) {
            $this->post('/membresias', [
                'sede_id' => $sede->id,
                'socio_id' => $sid,
                'plan_id' => $planId,
                'fecha_inicio' => now('America/Lima')->toDateString(),
            ])->assertRedirect()->assertSessionHas('exito');
        }
        $m1 = (int) DB::table('membresias')->where('socio_id', $socio1)->value('id');
        $m2 = (int) DB::table('membresias')->where('socio_id', $socio2)->value('id');

        $this->post('/productos', ['sku' => 'BARRA-P3', 'nombre' => 'Barra Proteica', 'precio' => '15.00'])->assertRedirect();
        $prodId = (int) DB::table('productos')->where('organizacion_id', $org->id)->where('sku', 'BARRA-P3')->value('id');
        Existencia::create([
            'organizacion_id' => $org->id,
            'sede_id' => $sede->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $prodId,
            'cantidad' => 10,
            'minimo' => 1,
        ]);

        // Crear venta sin pago (ej. Vendedor sin ventas.cobrar o API) para verificar cola de ventas pendientes
        $this->post('/caja/abrir', ['sede_id' => $sede->id, 'punto_venta_id' => $pvId, 'apertura' => '0'])->assertRedirect();
        $turnoId = (int) DB::table('turnos_caja')->where('organizacion_id', $org->id)->value('id');
        $ventaId = (int) $this->postJson('/api/ventas', [
            'sede_id' => $sede->id,
            'turno_caja_id' => $turnoId,
            'items' => [['producto_id' => $prodId, 'cantidad' => 1]],
        ])->assertCreated()->json('id');

        $pagosHtml = $this->get('/pagos')->assertOk();
        $pagosHtml->assertSee('Por cobrar')
            ->assertSee('Aaron Risco')
            ->assertSee("Venta #{$ventaId}")
            ->assertSee("seleccionar-cobro', 'membresia:{$m1}'", false)
            ->assertSee("seleccionar-cobro', 'venta:{$ventaId}'", false)
            ->assertSee('Historial de devoluciones');

        // Cobrar desde /pagos?cobrar=membresia:m1 sin volver -> redirige limpio a /pagos (sin ?cobrar=)
        $this->from("/pagos?cobrar=membresia:{$m1}")
            ->post('/pagos', [
                'turno_caja_id' => $turnoId,
                'documento' => "membresia:{$m1}",
                'metodo' => 'Efectivo',
            ])
            ->assertRedirect('/pagos')
            ->assertSessionHas('exito');

        // Cobrar con volver=acceso, volver=membresias y volver=socio:ID
        $this->post('/pagos', [
            'turno_caja_id' => $turnoId,
            'documento' => "venta:{$ventaId}",
            'metodo' => 'Yape',
            'volver' => 'acceso',
        ])->assertRedirect('/acceso');

        $this->post('/pagos', [
            'turno_caja_id' => $turnoId,
            'documento' => "membresia:{$m2}",
            'importe_centimos' => 4500,
            'metodo' => 'Efectivo',
            'volver' => 'membresias',
        ])->assertRedirect('/membresias');

        $this->post('/pagos', [
            'turno_caja_id' => $turnoId,
            'documento' => "membresia:{$m2}",
            'importe_centimos' => 4500,
            'metodo' => 'Plin',
            'volver' => "socio:{$socio2}",
        ])->assertRedirect("/socios/{$socio2}");

        // Volver inválido o de otra org cae de forma segura en /pagos
        $otraOrg = Organizacion::create(['nombre' => 'Org Ajena P3', 'identificador' => 'org-ajena-p3', 'moneda' => 'PEN']);
        $socioAjeno = (int) DB::table('socios')->insertGetId([
            'organizacion_id' => $otraOrg->id,
            'numero_socio' => 'AJ-1',
            'nombre_completo' => 'Socio Ajeno',
            'fecha_alta' => now('America/Lima')->toDateString(),
        ]);

        $this->post('/socios', ['numero_socio' => 'P3-03', 'nombre_completo' => 'Sofía Paz'])->assertRedirect();
        $socio3 = (int) DB::table('socios')->where('organizacion_id', $org->id)->where('numero_socio', 'P3-03')->value('id');

        $this->post('/planes', [
            'nombre' => 'Plan Extra P3',
            'precio' => '50.00',
            'duracion' => 1,
            'unidad' => 'mes',
        ])->assertRedirect();
        $planExtra = (int) DB::table('planes')->where('organizacion_id', $org->id)->where('nombre', 'Plan Extra P3')->value('id');
        $this->post('/membresias', [
            'sede_id' => $sede->id,
            'socio_id' => $socio3,
            'plan_id' => $planExtra,
            'fecha_inicio' => now('America/Lima')->toDateString(),
        ])->assertRedirect()->assertSessionHas('exito');
        $m3 = (int) DB::table('membresias')->where('organizacion_id', $org->id)->where('plan_id', $planExtra)->value('id');

        $this->post('/pagos', [
            'turno_caja_id' => $turnoId,
            'documento' => "membresia:{$m3}",
            'metodo' => 'Efectivo',
            'volver' => "socio:{$socioAjeno}",
        ])->assertRedirect('/pagos');
    }

    public function test_split_payment_and_inline_refund_permissions_and_flow(): void
    {
        $org = $this->registrarPropietario('p3-refund');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $pvId = (int) DB::table('puntos_venta')->where('organizacion_id', $org->id)->value('id');

        $this->post('/planes', [
            'nombre' => 'Plan Split P3',
            'precio' => '100.00',
            'duracion' => 1,
            'unidad' => 'mes',
        ])->assertRedirect();
        $planId = (int) DB::table('planes')->where('organizacion_id', $org->id)->value('id');
        $this->post('/socios', ['numero_socio' => 'P3-SPLIT', 'nombre_completo' => 'Mateo Silva'])->assertRedirect();
        $socioId = (int) DB::table('socios')->where('organizacion_id', $org->id)->where('numero_socio', 'P3-SPLIT')->value('id');

        $this->post('/membresias', [
            'sede_id' => $sede->id,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'fecha_inicio' => now('America/Lima')->toDateString(),
        ])->assertRedirect();
        $membresiaId = (int) DB::table('membresias')->where('socio_id', $socioId)->value('id');

        $this->post('/caja/abrir', ['sede_id' => $sede->id, 'punto_venta_id' => $pvId, 'apertura' => '100.00'])->assertRedirect();
        $turnoId = (int) DB::table('turnos_caja')->where('organizacion_id', $org->id)->value('id');

        // Pago dividido 50/50
        $this->post('/pagos', [
            'turno_caja_id' => $turnoId,
            'documento' => "membresia:{$membresiaId}",
            'pagos' => [
                ['metodo' => 'Efectivo', 'importe_centimos' => 5000],
                ['metodo' => 'Yape', 'importe_centimos' => 5000],
            ],
        ])->assertRedirect('/pagos')->assertSessionHas('exito');

        $pagoEfectivo = Pago::where('organizacion_id', $org->id)->where('metodo', 'Efectivo')->firstOrFail();

        // Owner con ventas.anular ve Devolver
        $this->get('/pagos')->assertOk()
            ->assertSee("Devolver pago #{$pagoEfectivo->id}")
            ->assertSee('preparar-devolucion');

        // Devolución parcial desde /pagos redirige limpio a /pagos y muestra Neto
        $this->from('/pagos?cobrar=membresia:999')
            ->post('/devoluciones', [
                'turno_caja_id' => $turnoId,
                'pago_id' => $pagoEfectivo->id,
                'importe' => '20.00',
                'motivo' => 'Ajuste parcial',
            ])
            ->assertRedirect('/pagos')
            ->assertSessionHas('exito');

        $this->get('/pagos')->assertOk()
            ->assertSee('Neto S/ 30.00')
            ->assertSee("Devolver pago #{$pagoEfectivo->id}");

        // Devolución del saldo restante -> estado Devuelto y sin botón Devolver en ese pago
        $this->from('/pagos')
            ->post('/devoluciones', [
                'turno_caja_id' => $turnoId,
                'pago_id' => $pagoEfectivo->id,
                'motivo' => 'Cierre total',
            ])
            ->assertRedirect('/pagos');

        $this->get('/pagos')->assertOk()
            ->assertSee('Devuelto')
            ->assertDontSee("Devolver pago #{$pagoEfectivo->id}");

        // Cajero sin ventas.anular no ve el botón Devolver
        $this->crearStaffYEntrar($org, 'Cajero', 'cajero.p3@fitnesscat.local');
        $this->get('/pagos')->assertOk()->assertDontSee('preparar-devolucion');
    }
}
