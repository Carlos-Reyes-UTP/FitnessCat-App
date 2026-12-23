<?php

namespace Tests\Feature;

use App\Modules\Membresias\Models\Membresia;
use App\Modules\Membresias\Models\Plan;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Socios\Models\Socio;
use App\Modules\Ventas\Models\Pago;
use App\Modules\Ventas\Models\TurnoCaja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase4MembershipSaleCollectionTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private function prepararEscenario(string $slug): array
    {
        $org = $this->registrarPropietario($slug);
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $pvId = (int) DB::table('puntos_venta')->where('organizacion_id', $org->id)->value('id');

        $this->post('/planes', [
            'nombre' => 'Plan Mensual P4',
            'precio' => '120.00',
            'duracion' => 1,
            'unidad' => 'mes',
        ])->assertRedirect()->assertSessionHas('exito');

        $plan = Plan::where('organizacion_id', $org->id)->firstOrFail();

        $this->post('/socios', [
            'numero_socio' => strtoupper($slug).'-01',
            'nombre_completo' => 'Lucia Torres',
            'telefono' => '999888777',
            'correo' => "{$slug}-socio@example.com",
        ])->assertRedirect()->assertSessionHas('exito');

        $socio = Socio::where('organizacion_id', $org->id)->firstOrFail();

        $this->post('/caja/abrir', [
            'sede_id' => $sede->id,
            'punto_venta_id' => $pvId,
            'apertura' => '50',
        ])->assertRedirect()->assertSessionHas('exito');

        $turno = TurnoCaja::where('organizacion_id', $org->id)->whereNull('cerrado_en')->firstOrFail();

        return [$org, $sede, $plan, $socio, $turno];
    }

    public function test_atomic_membership_sale_and_partial_collection_succeeds(): void
    {
        [$org, $sede, $plan, $socio, $turno] = $this->prepararEscenario('p4-atomic');

        $this->from('/membresias')->post('/membresias', [
            'sede_id' => $sede->id,
            'socio_id' => $socio->id,
            'plan_id' => $plan->id,
            'periodos' => 1,
            'clave_solicitud' => 'p4-atomic-001',
            'cobrar_ahora' => '1',
            'turno_caja_id' => $turno->id,
            'metodo_pago' => 'Yape',
            'monto_abono' => '50.00',
            'referencia_pago' => 'YP-1234',
        ])->assertRedirect('/membresias')->assertSessionHas('exito');

        $membresia = Membresia::conSaldo()->where('organizacion_id', $org->id)->firstOrFail();
        $this->assertSame(12000, (int) $membresia->precio_centimos);
        $this->assertSame(7000, (int) $membresia->saldo_centimos);

        $pago = Pago::where('organizacion_id', $org->id)->where('membresia_id', $membresia->id)->firstOrFail();
        $this->assertSame(5000, (int) $pago->importe_centimos);
        $this->assertSame('Yape', $pago->metodo);
        $this->assertSame('YP-1234', $pago->referencia);
    }

    public function test_payment_failure_rolls_back_membership_creation_completely(): void
    {
        [$org, $sede, $plan, $socio, $turno] = $this->prepararEscenario('p4-rollback');

        // Abono exceeds plan price (120.00 -> 200.00) so PagoService throws OperacionRechazada.
        $this->from('/membresias')->post('/membresias', [
            'sede_id' => $sede->id,
            'socio_id' => $socio->id,
            'plan_id' => $plan->id,
            'periodos' => 1,
            'clave_solicitud' => 'p4-rollback-001',
            'cobrar_ahora' => '1',
            'turno_caja_id' => $turno->id,
            'metodo_pago' => 'Efectivo',
            'monto_abono' => '200.00',
        ])->assertRedirect('/membresias')->assertSessionHas('error');

        $this->assertSame(0, Membresia::where('organizacion_id', $org->id)->count());
        $this->assertSame(0, Pago::where('organizacion_id', $org->id)->count());
    }

    public function test_closed_shift_rolls_back_membership_creation_completely(): void
    {
        [$org, $sede, $plan, $socio, $turno] = $this->prepararEscenario('p4-closed-shift');

        $this->post("/caja/{$turno->id}/cerrar", [
            'conteo' => '50',
        ])->assertRedirect()->assertSessionHas('exito');

        $this->from('/membresias')->post('/membresias', [
            'sede_id' => $sede->id,
            'socio_id' => $socio->id,
            'plan_id' => $plan->id,
            'periodos' => 1,
            'clave_solicitud' => 'p4-closed-shift-001',
            'cobrar_ahora' => '1',
            'turno_caja_id' => $turno->id,
            'metodo_pago' => 'Efectivo',
        ])->assertRedirect('/membresias')->assertSessionHas('error');

        $this->assertSame(0, Membresia::where('organizacion_id', $org->id)->count());
        $this->assertSame(0, Pago::where('organizacion_id', $org->id)->count());
    }

    public function test_idempotent_retry_does_not_duplicate_membership_or_payment(): void
    {
        [$org, $sede, $plan, $socio, $turno] = $this->prepararEscenario('p4-idemp');

        $payload = [
            'sede_id' => $sede->id,
            'socio_id' => $socio->id,
            'plan_id' => $plan->id,
            'periodos' => 1,
            'clave_solicitud' => 'p4-idemp-fixed-key',
            'cobrar_ahora' => '1',
            'turno_caja_id' => $turno->id,
            'metodo_pago' => 'Efectivo',
        ];

        $this->from('/membresias')->post('/membresias', $payload)
            ->assertRedirect('/membresias')
            ->assertSessionHas('exito');

        $this->from('/membresias')->post('/membresias', $payload)
            ->assertRedirect('/membresias')
            ->assertSessionHas('exito');

        $this->assertSame(1, Membresia::where('organizacion_id', $org->id)->count());
        $this->assertSame(1, Pago::where('organizacion_id', $org->id)->count());

        $membresia = Membresia::conSaldo()->where('organizacion_id', $org->id)->firstOrFail();
        $this->assertSame(0, (int) $membresia->saldo_centimos);
    }

    public function test_membresias_con_saldo_filter_and_socios_ui_changes(): void
    {
        [$org, $sede, $plan, $socio, $turno] = $this->prepararEscenario('p4-ui');

        $this->post('/membresias', [
            'sede_id' => $sede->id,
            'socio_id' => $socio->id,
            'plan_id' => $plan->id,
            'periodos' => 1,
            'clave_solicitud' => 'p4-ui-partial',
            'cobrar_ahora' => '1',
            'turno_caja_id' => $turno->id,
            'metodo_pago' => 'Efectivo',
            'monto_abono' => '40.00',
        ])->assertRedirect()->assertSessionHas('exito');

        $this->get('/membresias?estado=con_saldo')
            ->assertOk()
            ->assertSee('Con saldo')
            ->assertSee('Lucia Torres')
            ->assertSee('Cobrar saldo')
            ->assertSee('Planes y reglas');

        $this->get('/socios')
            ->assertOk()
            ->assertSee('Lucia Torres')
            ->assertSee('Cobrar saldo')
            ->assertDontSee('title="Ver carnet QR y detalle"', false);
    }
}
