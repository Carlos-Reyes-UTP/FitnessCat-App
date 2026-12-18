<?php

namespace Tests\Feature;

use Database\Seeders\CatalogoGrandeSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UiCatalogSearchTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    public function test_catalogo_grande_pagina_y_encuentra_productos_y_socios(): void
    {
        $org = $this->registrarPropietario('escala');
        (new CatalogoGrandeSeeder)->run($org->id);
        $this->getJson('/buscar/productos?page=2')->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('data.0.label', 'Producto 0021');
        $this->getJson('/buscar/socios?page=11')->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('data.0.label', 'Socio 0201');
        $this->getJson('/buscar/socios?q=SOC-201')->assertOk()->assertJsonPath('data.0.label', 'Socio 0201');
        $this->getJson('/buscar/productos?q=SKU-3000')->assertOk()->assertJsonPath('data.0.label', 'Producto 3000');
        $this->getJson('/buscar/productos?sku=SKU-30')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.sku', 'SKU-30');
        $this->getJson('/buscar/productos?q=no-existe')->assertOk()->assertJsonCount(0, 'data');
        $this->get('/inventario/movimientos/nuevo')->assertOk()->assertDontSee('SKU-3000')->assertSee('role="combobox"', false);
        $this->get('/membresias')->assertOk()->assertDontSee('Socio 0201')->assertSee('role="combobox"', false);
    }

    public function test_busqueda_aisla_organizaciones_y_valida_filtros(): void
    {
        $org = $this->registrarPropietario('aislado');
        $otro = DB::table('organizaciones')->insertGetId(['nombre' => 'Otro', 'identificador' => 'otro-ui', 'moneda' => 'PEN']);
        DB::table('productos')->insert(['organizacion_id' => $otro, 'sku' => 'OCULTO', 'nombre' => 'Privado', 'precio_centimos' => 100]);
        DB::table('socios')->insert(['organizacion_id' => $otro, 'numero_socio' => 'OCULTO', 'nombre_completo' => 'Privado', 'fecha_alta' => today()]);
        $this->getJson('/buscar/productos?q=Privado')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/buscar/socios?q=Privado')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/buscar/productos?almacen_id=9999999')->assertNotFound();
        $this->getJson('/buscar/socios?page=0')->assertUnprocessable();
        $this->getJson('/buscar/productos?q[]=a')->assertUnprocessable();
    }

    public function test_busquedas_requieren_autenticacion(): void
    {
        $this->getJson('/buscar/productos')->assertUnauthorized();
        $this->getJson('/buscar/socios')->assertUnauthorized();
    }
}
