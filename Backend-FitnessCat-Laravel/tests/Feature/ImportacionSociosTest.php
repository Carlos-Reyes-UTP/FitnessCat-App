<?php

namespace Tests\Feature;

use App\Modules\Personal\Models\Personal;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImportacionSociosTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private int $sede;

    private int $plan;

    private string $csv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('America/Lima')->setDate(2027, 2, 1)->setTime(8, 0)->utc());
        $gym = $this->registrarPropietario('carga9');
        $this->sede = DB::table('sedes')->where('organizacion_id', $gym->id)->value('id');
        $this->plan = $this->postJson('/api/planes', ['nombre' => 'Mensual', 'unidad' => 'mes', 'duracion' => 1, 'precio_centimos' => 9000])->assertCreated()->json('id');
        $this->csv = "\xEF\xBB\xBFnumero_socio;nombre_completo;telefono;correo;fecha_alta;plan_id;inicio;ultimo_dia;saldo_soles;sesiones_restantes\r\n".
            "0005;Lucía Ruiz;999111222;;2027-01-01;{$this->plan};2027-01-26;2027-02-25;0;\r\n0006;José Peña;;;;;;;;";
    }

    private function revisar(string $csv)
    {
        return $this->post('/socios/importar', ['sede_id' => $this->sede, 'archivo' => UploadedFile::fake()->createWithContent('socios.csv', $csv)]);
    }

    public function test_confirma_una_vez_sin_cobros_historicos(): void
    {
        $this->get('/socios/importar')->assertOk()->assertSee('Mensual');
        $this->get('/socios/importar/plantilla')->assertDownload();
        $vista = $this->revisar($this->csv)->assertOk()->assertSee('Lucía Ruiz')->assertViewHas('token');
        $this->assertDatabaseMissing('socios', ['numero_socio' => '0005']);
        $datos = ['token' => $vista->viewData('token'), 'sede_id' => $this->sede];
        $this->post('/socios/importar/confirmar', $datos)->assertSessionHas('exito');
        $this->post('/socios/importar/confirmar', $datos)->assertSessionHasErrors();
        $this->assertSame(2, DB::table('socios')->whereIn('numero_socio', ['0005', '0006'])->count());
        $this->assertDatabaseHas('membresias', ['sede_id' => $this->sede, 'precio_centimos' => 0, 'fin_exclusivo' => '2027-02-26']);
        $this->assertDatabaseMissing('pagos', ['sede_id' => $this->sede]);
        $this->assertDatabaseHas('bitacora_auditoria', ['accion' => 'socios.importacion', 'sede_id' => $this->sede]);
    }

    public function test_rechaza_duplicados_fechas_invalidas_y_tarifa_ajena(): void
    {
        foreach ([['0006', '0005'], ['2027-02-25', '2027-02-31'], [";{$this->plan};2027-01-26", ';99999999;2027-01-26'], [';0;', ';;']] as [$a,$b]) {
            $this->revisar(str_replace($a, $b, $this->csv))->assertSessionHasErrors('archivo');
        }
        $this->assertDatabaseMissing('socios', ['numero_socio' => '0005']);
    }

    public function test_vista_previa_caduca_y_revalida_duplicados_al_confirmar(): void
    {
        $datos = ['sede_id' => $this->sede, 'token' => $this->revisar($this->csv)->viewData('token')];
        $this->travel(16)->minutes();
        $this->post('/socios/importar/confirmar', $datos)->assertSessionHasErrors('archivo');
        $datos['token'] = $this->revisar($this->csv)->viewData('token');
        $this->postJson('/api/socios', ['numero_socio' => '0006', 'nombre_completo' => 'Otra persona'])->assertCreated();
        $this->post('/socios/importar/confirmar', $datos)->assertSessionHasErrors('archivo');
        $this->assertDatabaseMissing('socios', ['numero_socio' => '0005']);
    }

    public function test_un_entrenador_no_puede_confirmar_la_carga_del_propietario(): void
    {
        $token = $this->revisar($this->csv)->viewData('token');
        $org = DB::table('sedes')->where('id', $this->sede)->value('organizacion_id');
        $rol = DB::table('roles')->where('organizacion_id', $org)->where('nombre', 'Entrenador')->value('id');
        $id = $this->postJson('/api/personal', ['nombre' => 'Luis Prado', 'correo' => 'entrena9@fitnesscat.local', 'contrasena' => 'TestSolo27!',
            'asignaciones' => [['sede_id' => $this->sede, 'rol_id' => $rol]]])->assertCreated()->json('id');
        $this->actingAs(Personal::findOrFail($id)->usuario);
        $this->get('/socios/importar')->assertForbidden();
        $this->post('/socios/importar/confirmar', ['sede_id' => $this->sede, 'token' => $token])->assertForbidden();
        $this->assertDatabaseMissing('socios', ['numero_socio' => '0005']);
    }

    public function test_saldo_de_apertura_y_confirmacion_protegida(): void
    {
        $vista = $this->revisar(str_replace(';0;', ';15,50;', $this->csv))->assertOk();
        $token = $vista->viewData('token');
        $this->post('/socios/importar/confirmar', ['token' => 'invalido', 'sede_id' => $this->sede])->assertSessionHasErrors();
        $this->post('/socios/importar/confirmar', ['token' => $token, 'sede_id' => $this->sede])->assertSessionHas('exito');
        $this->assertDatabaseHas('membresias', ['sede_id' => $this->sede, 'precio_centimos' => 1550]);
    }
}
