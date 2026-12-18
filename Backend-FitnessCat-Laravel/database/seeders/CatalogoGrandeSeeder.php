<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CatalogoGrandeSeeder extends Seeder
{
    public function run(int $organizacionId): void
    {
        $sede = DB::table('sedes')->where('organizacion_id', $organizacionId)->firstOrFail();
        DB::insert("INSERT INTO almacenes (organizacion_id, sede_id, nombre)
            SELECT ?, ?, 'Bodega ' || n FROM generate_series(2,5) n", [$organizacionId, $sede->id]);
        DB::insert("INSERT INTO categorias (organizacion_id, nombre)
            SELECT ?, 'Grupo ' || n FROM generate_series(1,40) n", [$organizacionId]);
        DB::insert("INSERT INTO productos (organizacion_id, sku, nombre, precio_centimos, categoria_id)
            SELECT ?, 'SKU-' || n, 'Producto ' || lpad(n::text, 4, '0'), 250, c.id
            FROM generate_series(1,5000) n JOIN categorias c ON c.nombre = 'Grupo ' || (1 + n % 40)
            WHERE c.organizacion_id = ?", [$organizacionId, $organizacionId]);
        DB::insert("INSERT INTO socios (organizacion_id, numero_socio, nombre_completo, fecha_alta)
            SELECT ?, 'SOC-' || n, 'Socio ' || lpad(n::text, 4, '0'), CURRENT_DATE FROM generate_series(1,2000) n", [$organizacionId]);
    }
}
