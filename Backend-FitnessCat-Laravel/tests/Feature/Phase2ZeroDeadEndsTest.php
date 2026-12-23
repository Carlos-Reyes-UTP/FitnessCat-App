<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\Rol;
use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase2ZeroDeadEndsTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private function crearStaffYEntrar(Organizacion $org, string $rolNombre, string $correo): int
    {
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $rol = Rol::where('organizacion_id', $org->id)->where('nombre', $rolNombre)->firstOrFail();

        $this->post('/personal', [
            'nombre' => "{$rolNombre} P2",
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

        $this->app['auth']->forgetGuards();
        $this->actingAs(Personal::findOrFail($personalId)->usuario);

        return $personalId;
    }

    public function test_pos_inline_shift_open_and_continuous_checkout_flow(): void
    {
        $org = $this->registrarPropietario('p2-pos');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $almacen = Almacen::where('organizacion_id', $org->id)->where('sede_id', $sede->id)->firstOrFail();

        $this->post('/productos', [
            'sku' => 'AGUA01',
            'nombre' => 'Agua 600ml',
            'precio' => '4.00',
        ])->assertRedirect();

        $prod = Producto::where('organizacion_id', $org->id)->where('sku', 'AGUA01')->firstOrFail();
        Existencia::create([
            'organizacion_id' => $org->id,
            'sede_id' => $sede->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $prod->id,
            'cantidad' => 15,
            'minimo' => 2,
        ]);

        $posCerrado = $this->get('/pos')->assertOk();
        $posCerrado->assertSee('No hay turno de caja abierto')
            ->assertSee('Abrir turno y empezar')
            ->assertDontSee('animate-pulse');

        $this->post('/caja/abrir', [
            'sede_id' => $sede->id,
            'apertura' => '50.00',
            'volver' => 'pos',
        ])->assertRedirectContains('/pos?turno_id=')
            ->assertSessionHas('exito');

        $turno = TurnoCaja::where('organizacion_id', $org->id)->whereNull('cerrado_en')->firstOrFail();

        $this->followingRedirects()
            ->post('/pos/vender', [
                'turno_caja_id' => $turno->id,
                'metodo' => 'Efectivo',
                'items' => [['producto_id' => $prod->id, 'cantidad' => 2]],
            ])
            ->assertOk()
            ->assertSee('Imprimir ticket')
            ->assertSee('Ver venta');

        $venta = Venta::where('organizacion_id', $org->id)->firstOrFail();
        $this->assertSame(800, $venta->total_centimos);
    }

    public function test_acceso_recovery_ctas_inline_salida_and_access_only_typeahead(): void
    {
        $org = $this->registrarPropietario('p2-acc');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();

        $this->post('/planes', [
            'nombre' => 'Plan Mensual P2',
            'precio' => '80.00',
            'duracion' => 1,
            'unidad' => 'mes',
            'sedes' => [$sede->id],
        ])->assertRedirect()->assertSessionHas('exito');
        $planId = (int) DB::table('planes')->where('organizacion_id', $org->id)->value('id');

        $this->post('/socios', ['numero_socio' => 'SOC-DEUDA', 'nombre_completo' => 'Aaron Risco'])->assertRedirect();
        $this->post('/socios', ['numero_socio' => 'SOC-SINPLAN', 'nombre_completo' => 'Bruno Paz'])->assertRedirect();
        $this->post('/socios', ['numero_socio' => 'SOC-OK', 'nombre_completo' => 'Carla Mendoza'])->assertRedirect();

        $socioDeuda = (int) DB::table('socios')->where('organizacion_id', $org->id)->where('numero_socio', 'SOC-DEUDA')->value('id');
        $socioSinPlan = (int) DB::table('socios')->where('organizacion_id', $org->id)->where('numero_socio', 'SOC-SINPLAN')->value('id');
        $socioOk = (int) DB::table('socios')->where('organizacion_id', $org->id)->where('numero_socio', 'SOC-OK')->value('id');

        $this->post('/membresias', [
            'sede_id' => $sede->id,
            'socio_id' => $socioDeuda,
            'plan_id' => $planId,
            'fecha_inicio' => now('America/Lima')->toDateString(),
        ])->assertRedirect()->assertSessionHas('exito');
        $membresiaDeudaId = (int) DB::table('membresias')->where('socio_id', $socioDeuda)->value('id');

        $this->post('/membresias', [
            'sede_id' => $sede->id,
            'socio_id' => $socioOk,
            'plan_id' => $planId,
            'fecha_inicio' => now('America/Lima')->toDateString(),
        ])->assertRedirect()->assertSessionHas('exito');
        $membresiaOkId = (int) DB::table('membresias')->where('socio_id', $socioOk)->value('id');

        $this->post('/caja/abrir', ['sede_id' => $sede->id, 'apertura' => '0'])->assertRedirect();
        $turnoId = (int) DB::table('turnos_caja')->where('organizacion_id', $org->id)->value('id');
        $this->post('/pagos', [
            'turno_caja_id' => $turnoId,
            'documento' => "membresia:{$membresiaOkId}",
            'metodo' => 'Efectivo',
        ])->assertRedirect();

        // Rechazo por saldo pendiente -> muestra Cobrar saldo + Ver ficha
        $this->from('/acceso')
            ->post('/acceso/registrar', ['sede_id' => $sede->id, 'busqueda' => 'SOC-DEUDA'])
            ->assertRedirect('/acceso')
            ->assertSessionHas('ultimo_acceso', fn (array $u): bool => $u['resultado'] === 'rechazado'
                && $u['socio_id'] === $socioDeuda
                && $u['membresia_id'] === $membresiaDeudaId
                && $u['saldo_centimos'] === 8000
                && $u['motivo_codigo'] === 'saldo_pendiente');

        $this->get('/acceso')->assertOk()
            ->assertSee('Cobrar saldo (S/ 80.00)')
            ->assertSee("cobrar=membresia%3A{$membresiaDeudaId}")
            ->assertSee(route('socios.show', $socioDeuda));

        // Rechazo sin membresía -> muestra Renovar plan + Ver ficha
        $this->from('/acceso')
            ->post('/acceso/registrar', ['sede_id' => $sede->id, 'busqueda' => 'SOC-SINPLAN'])
            ->assertRedirect('/acceso')
            ->assertSessionHas('ultimo_acceso', fn (array $u): bool => $u['resultado'] === 'rechazado'
                && $u['socio_id'] === $socioSinPlan
                && $u['motivo_codigo'] === 'sin_membresia');

        $this->get('/acceso')->assertOk()
            ->assertSee('Renovar plan')
            ->assertSee('abrir=asignar-membresia')
            ->assertSee(route('socios.show', $socioSinPlan));

        // Entrada permitida -> fila activa tiene botón Salida y 1-click registra salida
        $this->from('/acceso')
            ->post('/acceso/registrar', ['sede_id' => $sede->id, 'busqueda' => 'SOC-OK'])
            ->assertRedirect('/acceso')
            ->assertSessionHas('ultimo_acceso.resultado', 'permitido');

        $this->get('/acceso')->assertOk()
            ->assertSee('Registrar salida de Carla Mendoza');

        $this->from('/acceso')
            ->post('/acceso/registrar', [
                'sede_id' => $sede->id,
                'tipo' => 'salida',
                'busqueda' => 'SOC-OK',
            ])
            ->assertRedirect('/acceso')
            ->assertSessionHas('ultimo_acceso.resultado', 'salida');

        // Rol solo-acceso (Entrenador) puede usar GET /buscar/socios
        $this->crearStaffYEntrar($org, 'Entrenador', 'coach.p2@fitnesscat.local');
        $this->getJson('/buscar/socios?q=Carla')
            ->assertOk()
            ->assertJsonPath('data.0.numero_socio', 'SOC-OK');
    }

    public function test_asistencia_single_terminal_banner_and_smart_clock_in_out(): void
    {
        $this->travelTo(now('America/Lima')->setDate(2027, 2, 1)->setTime(9, 0)->utc());
        $org = $this->registrarPropietario('p2-asist');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $ownerId = (int) DB::table('personal')->where('organizacion_id', $org->id)->value('id');

        $this->post('/asistencia/horarios', [
            'sede_id' => $sede->id,
            'personal_id' => $ownerId,
            'desde' => '2027-02-01',
            'hasta' => '2027-02-01',
            'inicio' => '08:30',
            'fin' => '17:00',
        ])->assertRedirect();

        // Sin terminal autorizada: un solo aviso + CTA directo para manager, sin <details> de terminal
        $sinTerminal = $this->get('/asistencia')->assertOk();
        $sinTerminal->assertSee('Esta terminal no está autorizada para marcar asistencia.')
            ->assertSee('Autorizar esta terminal')
            ->assertDontSee('Administrar terminal de esta sede')
            ->assertDontSee('Marcar entrada');

        // Autorizar terminal y conservar cookie
        $resp = $this->post('/asistencia/terminal', ['sede_id' => $sede->id])->assertRedirect();
        $cookie = collect($resp->headers->getCookies())->first(fn ($c): bool => $c->getName() === 'fc_terminal_'.$sede->id);
        $this->assertNotNull($cookie);

        $conTerminal = $this->withUnencryptedCookie($cookie->getName(), (string) $cookie->getValue())
            ->get('/asistencia')
            ->assertOk();
        $conTerminal->assertSee('Terminal autorizada')
            ->assertSee('Sin entrada activa')
            ->assertSee('Marcar entrada')
            ->assertDontSee('Marcar salida');

        // Marcar entrada -> cambia a En turno desde ... y muestra solo Marcar salida
        $this->withUnencryptedCookie($cookie->getName(), (string) $cookie->getValue())
            ->post('/asistencia/marcar', ['sede_id' => $sede->id, 'tipo' => 'entrada'])
            ->assertRedirect()
            ->assertSessionHas('exito');

        $enTurno = $this->withUnencryptedCookie($cookie->getName(), (string) $cookie->getValue())
            ->get('/asistencia')
            ->assertOk();
        $enTurno->assertSee('En turno desde 09:00')
            ->assertSee('Marcar salida')
            ->assertDontSee('Marcar entrada');

        $this->withUnencryptedCookie($cookie->getName(), (string) $cookie->getValue())
            ->getJson('/api/asistencia')
            ->assertOk()
            ->assertJsonPath('sinSalidaCount', 0)
            ->assertJsonPath('miAsistenciaAbierta.entrada', '2027-02-01 09:00:00');

        // Revocar terminal y validar que staff sin personal.gestionar no ve Autorizar esta terminal
        $this->delete('/asistencia/terminal', ['sede_id' => $sede->id])->assertRedirect();
        $this->crearStaffYEntrar($org, 'Entrenador', 'staff.p2@fitnesscat.local');
        $this->withUnencryptedCookie('fc_terminal_'.$sede->id, '')
            ->get('/asistencia')
            ->assertOk()
            ->assertSee('Esta terminal no está autorizada para marcar asistencia.')
            ->assertDontSee('Autorizar esta terminal');
    }
}
