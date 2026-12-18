<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\Rol;
use App\Modules\Auth\Models\Usuario;
use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Membresias\Models\ContratoServicio;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Services\LicenciaFirmaService;
use App\Modules\Organizacion\Models\Area;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebFase6Test extends TestCase
{
    use DatabaseTransactions;

    private function registrarPropietario(string $nivel = 'profesional', string $modalidad = 'nube', string $sufijo = 'f6'): Organizacion
    {
        $oferta = OfertaComercial::where('modalidad', $modalidad)->where('nivel', $nivel)->firstOrFail();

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

    public function test_reporte_ventas_filtra_grafica_y_exporta_csv_segun_plan(): void
    {
        config(['fitnesscat.modalidad' => 'nube']);

        // El día UTC ya cambió, pero la venta pertenece a la noche de Lima.
        $this->travelTo(Carbon::parse('2026-12-17 21:00:00', 'America/Lima')->utc());
        $org = $this->registrarPropietario('plus', 'nube', 'f6rep');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $almacen = Almacen::where('organizacion_id', $org->id)->where('sede_id', $sede->id)->firstOrFail();
        $pv = PuntoVenta::where('organizacion_id', $org->id)->where('sede_id', $sede->id)->firstOrFail();

        $this->post('/productos', [
            'sku' => 'BAR-F6',
            'nombre' => 'Barra Proteica F6',
            'precio' => '25.00',
        ])->assertRedirect();

        $prod = Producto::where('organizacion_id', $org->id)->where('sku', 'BAR-F6')->firstOrFail();

        Existencia::create([
            'organizacion_id' => $org->id,
            'sede_id' => $sede->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $prod->id,
            'cantidad' => 20,
            'minimo' => 2,
        ]);

        $this->post('/caja/abrir', [
            'sede_id' => $sede->id,
            'punto_venta_id' => $pv->id,
            'apertura' => '100.00',
        ])->assertRedirect();

        $turno = TurnoCaja::where('organizacion_id', $org->id)->whereNull('cerrado_en')->firstOrFail();

        $this->post('/pos/vender', [
            'turno_caja_id' => $turno->id,
            'metodo' => 'Efectivo',
            'items' => [
                ['producto_id' => $prod->id, 'cantidad' => 2],
            ],
        ])->assertRedirect()->assertSessionHas('exito');

        $venta = Venta::where('organizacion_id', $org->id)->firstOrFail();
        $hoy = Carbon::now('America/Lima')->toDateString();

        $this->get("/reportes/ventas?desde={$hoy}&hasta={$hoy}&sede_id={$sede->id}&metodo=Efectivo")
            ->assertOk()
            ->assertSee('Reporte de ventas')
            ->assertSee('Ventas por día')
            ->assertSee('Ventas por categoría')
            ->assertSee('Ventas por cajero')
            ->assertSee("Ticket #{$venta->id}");

        $this->get("/reportes/ventas?desde={$hoy}&hasta={$hoy}&metodo=Tarjeta")
            ->assertOk()
            ->assertDontSee("Ticket #{$venta->id}");

        $csv = $this->get("/reportes/ventas/exportar?desde={$hoy}&hasta={$hoy}&sede_id={$sede->id}&metodo=Efectivo");
        $csv->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $contenidoCsv = $csv->streamedContent();
        $this->assertStringContainsString("#{$venta->id}", $contenidoCsv);
        $this->assertStringContainsString('Efectivo', $contenidoCsv);

        // Si existen múltiples sedes en plan Plus, el consolidado exige Profesional Cloud (informes_consolidados)
        Sede::create([
            'organizacion_id' => $org->id,
            'codigo' => 'NOR',
            'nombre' => 'Sede Norte',
            'zona_horaria' => 'America/Lima',
        ]);

        $this->get('/reportes/ventas')->assertOk();
        $this->get('/reportes/ventas?sede_id=consolidado')
            ->assertStatus(403)
            ->assertSee('Mejora tu licencia');
    }

    public function test_modalidad_nube_gestiona_contratos_periodos_y_emite_licencia_local_firmada(): void
    {
        config(['fitnesscat.modalidad' => 'nube']);

        $this->travelTo(Carbon::parse('2027-06-10 12:00:00', 'America/Lima')->utc());
        $org = $this->registrarPropietario('profesional', 'nube', 'f6nube');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $ofertaLocal = OfertaComercial::where('modalidad', 'local')->where('nivel', 'profesional')->firstOrFail();

        config(['fitnesscat.administradores' => [auth()->id()]]);
        // Ruta local oculta en modalidad nube
        $this->get('/licencia')->assertStatus(404);

        $this->get('/suscripcion')
            ->assertOk()
            ->assertSee('Suscripción y contratos');

        // Crear contrato local para emisión desde central
        $this->post('/suscripcion/contratos', [
            'modalidad' => 'local',
            'sede_id' => $sede->id,
            'oferta_inicial_id' => $ofertaLocal->id,
            'dias_prueba' => 14,
        ])->assertRedirect('/suscripcion')->assertSessionHas('exito');

        $contratoLocal = ContratoServicio::where('organizacion_id', $org->id)
            ->where('modalidad', 'local')
            ->firstOrFail();

        // Registrar periodo de servicio
        $this->get("/suscripcion/{$contratoLocal->id}/periodos")
            ->assertOk()
            ->assertSee('Periodos de servicio');

        $this->post("/suscripcion/{$contratoLocal->id}/periodos", [
            'oferta_id' => $ofertaLocal->id,
            'fecha_inicio' => '2027-06-01',
            'fin_exclusivo' => '2027-07-01',
            'dia_facturacion' => 1,
            'comprobante' => 'COMP-WEB-F6-01',
        ])->assertRedirect("/suscripcion/{$contratoLocal->id}/periodos")->assertSessionHas('exito');

        // Emitir licencia local firmada
        $this->get("/suscripcion/{$contratoLocal->id}/licencia")
            ->assertOk()
            ->assertSee('Emisión de licencia local');

        $emision = $this->post("/suscripcion/{$contratoLocal->id}/licencia", [
            'identificador_instalacion' => 'PC-GYM-F6-01',
            'numero_version' => 2,
        ]);
        $emision->assertRedirect("/suscripcion/{$contratoLocal->id}/licencia")
            ->assertSessionHas('exito')
            ->assertSessionHas('clave_firmada');

        $clave = (string) session('clave_firmada');
        $this->assertStringStartsWith('FC1.', $clave);

        $verificacion = app(LicenciaFirmaService::class)->verificar($clave);
        $this->assertTrue($verificacion['valida']);
        $this->assertSame('PC-GYM-F6-01', $verificacion['payload']['identificador_instalacion']);
        $this->assertSame('2027-06-30', $verificacion['payload']['expira_en']);

        $this->get("/suscripcion/{$contratoLocal->id}/licencia")
            ->assertOk()
            ->assertSee('PC-GYM-F6-01')
            ->assertSee($clave);

        $descarga = $this->get("/suscripcion/{$contratoLocal->id}/licencia/descargar");
        $descarga->assertOk();
        $this->assertStringContainsString($clave, $descarga->streamedContent());

        // Cancelar contrato
        $this->patch("/suscripcion/contratos/{$contratoLocal->id}/cancelar")
            ->assertRedirect()
            ->assertSessionHas('exito');
        $this->assertNotNull($contratoLocal->fresh()->fecha_cancelacion);
    }

    public function test_modalidad_local_verifica_firma_offline_oculta_rutas_centrales_y_aplica_solo_lectura_al_vencer(): void
    {
        Storage::fake('local');
        config(['fitnesscat.modalidad' => 'local']);

        $org = $this->registrarPropietario('profesional', 'local', 'f6loc');

        // Rutas nube / emisión central ocultas en modalidad local
        $this->get('/suscripcion')->assertStatus(404);
        $this->get('/suscripcion/1/licencia')->assertStatus(404);

        $this->get('/licencia')
            ->assertOk()
            ->assertSee('Estado de licencia');

        // Clave adulterada o inválida debe rechazarse
        $this->from('/licencia')
            ->post('/licencia', [
                'clave_licencia' => 'FC1.claveinvalida.firmarota',
            ])
            ->assertRedirect('/licencia')
            ->assertSessionHas('error');

        $firmaService = app(LicenciaFirmaService::class);
        $funcionesPro = ['socios', 'membresias', 'acceso', 'ventas', 'pagos', 'cierre_caja', 'inventario'];

        // Clave válida próxima a vencer (5 días) muestra aviso
        $expiraPronto = Carbon::now('America/Lima')->addDays(5)->toDateString();
        config(['fitnesscat.modalidad' => 'nube']);
        $clavePorVencer = $firmaService->firmar([
            'organizacion_id' => $org->id,
            'organizacion_identificador' => $org->identificador,
            'identificador_instalacion' => 'PC-LOCAL-F6',
            'numero_version' => 1,
            'nivel' => 'profesional',
            'funciones' => $funcionesPro,
            'emitida_en' => Carbon::now('America/Lima')->toDateTimeString(),
            'expira_en' => $expiraPronto,
        ]);
        config(['fitnesscat.modalidad' => 'local']);

        $this->post('/licencia', ['clave_licencia' => $clavePorVencer])
            ->assertRedirect('/licencia')
            ->assertSessionHas('exito');

        $this->get('/licencia')
            ->assertOk()
            ->assertSee('PC-LOCAL-F6')
            ->assertSee('Tu licencia local vence pronto');

        // Clave vencida activa modo solo lectura sin bloquear consultas
        $expiraVencida = Carbon::now('America/Lima')->subDays(2)->toDateString();
        config(['fitnesscat.modalidad' => 'nube']);
        $claveVencida = $firmaService->firmar([
            'organizacion_id' => $org->id,
            'organizacion_identificador' => $org->identificador,
            'identificador_instalacion' => 'PC-LOCAL-F6',
            'numero_version' => 1,
            'nivel' => 'profesional',
            'funciones' => $funcionesPro,
            'emitida_en' => Carbon::now('America/Lima')->subDays(30)->toDateTimeString(),
            'expira_en' => $expiraVencida,
        ]);
        config(['fitnesscat.modalidad' => 'local']);

        $this->post('/licencia', ['clave_licencia' => $claveVencida])
            ->assertRedirect('/licencia')
            ->assertSessionHas('exito');

        $this->get('/socios')->assertOk()->assertSee('Modo solo lectura');
        $this->get('/reportes/ventas')->assertOk()->assertSee('Modo solo lectura');
        $this->get('/licencia')->assertOk()->assertSee('Modo solo lectura');

        $this->from('/categorias')
            ->post('/categorias', ['nombre' => 'Categoria Bloqueada'])
            ->assertRedirect('/categorias')
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('categorias', [
            'organizacion_id' => $org->id,
            'nombre' => 'Categoria Bloqueada',
        ]);

        // Cargar clave renovada restablece la operación normal
        $expiraRenovada = Carbon::now('America/Lima')->addDays(30)->toDateString();
        config(['fitnesscat.modalidad' => 'nube']);
        $claveRenovada = $firmaService->firmar([
            'organizacion_id' => $org->id,
            'organizacion_identificador' => $org->identificador,
            'identificador_instalacion' => 'PC-LOCAL-F6',
            'numero_version' => 2,
            'nivel' => 'profesional',
            'funciones' => $funcionesPro,
            'emitida_en' => Carbon::now('America/Lima')->toDateTimeString(),
            'expira_en' => $expiraRenovada,
        ]);
        config(['fitnesscat.modalidad' => 'local']);

        $this->post('/licencia', ['clave_licencia' => $claveRenovada])
            ->assertRedirect('/licencia')
            ->assertSessionHas('exito');

        $this->post('/categorias', ['nombre' => 'Suplementos Renovados'])
            ->assertRedirect()
            ->assertSessionHas('exito');

        $this->assertDatabaseHas('categorias', [
            'organizacion_id' => $org->id,
            'nombre' => 'Suplementos Renovados',
        ]);
    }

    public function test_permisos_y_aislamiento_multitenant_en_reportes_y_suscripcion(): void
    {
        config(['fitnesscat.modalidad' => 'nube']);

        // Organización externa con venta y contrato propios
        $otraOrg = Organizacion::create([
            'nombre' => 'Gym Ajeno F6',
            'identificador' => 'gym-ajeno-f6',
            'moneda' => 'PEN',
        ]);
        $otraSede = Sede::create([
            'organizacion_id' => $otraOrg->id,
            'codigo' => 'AJN',
            'nombre' => 'Sede Ajena',
            'zona_horaria' => 'America/Lima',
        ]);
        $otraArea = Area::create([
            'organizacion_id' => $otraOrg->id,
            'sede_id' => $otraSede->id,
            'nombre' => 'Recepción',
        ]);
        $otroAlmacen = Almacen::where('organizacion_id', $otraOrg->id)->where('sede_id', $otraSede->id)->firstOrFail();
        $otroPv = PuntoVenta::create([
            'organizacion_id' => $otraOrg->id,
            'sede_id' => $otraSede->id,
            'area_id' => $otraArea->id,
            'almacen_id' => $otroAlmacen->id,
            'nombre' => 'Caja Ajena',
            'vende_membresias' => true,
            'vende_productos' => true,
            'activo' => true,
        ]);
        $usuarioAjeno = Usuario::create([
            'nombre' => 'Dueño Ajeno',
            'correo' => 'ajeno.f6@fitnesscat.local',
            'contrasena' => 'Secreto123!',
        ]);
        $personalAjeno = Personal::create([
            'organizacion_id' => $otraOrg->id,
            'usuario_id' => $usuarioAjeno->id,
        ]);
        $otroTurno = TurnoCaja::create([
            'organizacion_id' => $otraOrg->id,
            'sede_id' => $otraSede->id,
            'personal_id' => $personalAjeno->id,
            'punto_venta_id' => $otroPv->id,
            'abierto_en' => now(),
            'apertura_centimos' => 1000,
        ]);
        $otraVenta = Venta::create([
            'organizacion_id' => $otraOrg->id,
            'sede_id' => $otraSede->id,
            'personal_id' => $personalAjeno->id,
            'turno_caja_id' => $otroTurno->id,
            'punto_venta_id' => $otroPv->id,
            'vendido_en' => now(),
            'total_centimos' => 9900,
            'clave_solicitud' => Str::uuid()->toString(),
        ]);
        $ofertaNube = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'plus')->firstOrFail();
        $otroContrato = ContratoServicio::create([
            'organizacion_id' => $otraOrg->id,
            'modalidad' => 'nube',
            'sede_id' => null,
            'oferta_inicial_id' => $ofertaNube->id,
            'inicio_prueba' => Carbon::now('America/Lima')->toDateString(),
            'fin_prueba_exclusivo' => Carbon::now('America/Lima')->addDays(14)->toDateString(),
            'fundador' => 0,
        ]);

        // Organización propia
        $org = $this->registrarPropietario('profesional', 'nube', 'f6sec');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();

        $rolRecep = Rol::where('organizacion_id', $org->id)->where('nombre', 'Recepcionista')->firstOrFail();
        $rolAdmin = Rol::where('organizacion_id', $org->id)->where('nombre', 'Administrador')->firstOrFail();

        $this->post('/personal', [
            'nombre' => 'Recep F6',
            'correo' => 'recep.f6@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'rol_id' => $rolRecep->id,
            'sede_ids' => [$sede->id],
        ])->assertRedirect()->assertSessionHas('exito');

        $this->post('/personal', [
            'nombre' => 'Admin F6',
            'correo' => 'admin.f6@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'rol_id' => $rolAdmin->id,
            'sede_ids' => [$sede->id],
        ])->assertRedirect()->assertSessionHas('exito');

        // Propietario no puede abrir periodos de contrato ajeno
        $this->get("/suscripcion/{$otroContrato->id}/periodos")->assertStatus(404);

        // Recepcionista sin ingresos.ver ni suscripcion.gestionar -> 403
        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', [
            'correo' => 'recep.f6@fitnesscat.local',
            'contrasena' => 'Secreto123!',
        ])->assertRedirect('/dashboard');

        $this->get('/reportes/ventas')->assertStatus(403);
        $this->get('/suscripcion')->assertStatus(403);

        // Administrador tiene ingresos.ver pero NO suscripcion.gestionar
        $this->post('/logout')->assertRedirect('/login');
        $this->post('/login', [
            'correo' => 'admin.f6@fitnesscat.local',
            'contrasena' => 'Secreto123!',
        ])->assertRedirect('/dashboard');

        $this->get('/reportes/ventas')
            ->assertOk()
            ->assertDontSee("Ticket #{$otraVenta->id}");
        $this->get('/suscripcion')->assertStatus(403);

        config(['fitnesscat.modalidad' => 'local']);
        $this->get('/licencia')->assertStatus(403);
    }
}
