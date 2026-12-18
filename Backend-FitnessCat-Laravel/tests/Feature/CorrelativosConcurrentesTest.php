<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CorrelativosConcurrentesTest extends TestCase
{
    public function test_dos_ventas_simultaneas_esperan_y_confirman_numeros_consecutivos(): void
    {
        if (! extension_loaded('pgsql')) {
            $this->markTestSkipped('La segunda conexión asíncrona requiere pgsql.');
        }
        $config = DB::connection()->getConfig();
        $parametros = [];
        foreach (['host' => 'host', 'port' => 'port', 'dbname' => 'database', 'user' => 'username', 'password' => 'password', 'sslmode' => 'sslmode'] as $nombre => $campo) {
            $parametros[] = $nombre."='".addcslashes((string) $config[$campo], "\\'")."'";
        }
        $segunda = pg_connect(implode(' ', $parametros), PGSQL_CONNECT_FORCE_NEW);
        $this->assertNotFalse($segunda);
        $esquema = 'prueba_tickets_'.bin2hex(random_bytes(8));
        $ruta = DB::scalar('show search_path');
        DB::statement("CREATE SCHEMA $esquema");
        try {
            DB::statement("CREATE TABLE $esquema.ventas AS SELECT id, organizacion_id, sede_id, punto_venta_id,
                personal_id, socio_id, vendido_en FROM ventas ORDER BY id LIMIT 1");
            DB::statement("CREATE TABLE $esquema.detalles_venta (producto_id bigint)");
            DB::statement("SET search_path TO $esquema, $ruta");
            $this->assertSame($esquema, DB::scalar('select current_schema()'));
            $migracion = require database_path('migrations/2027_01_02_000001_tickets_venta.php');
            DB::transaction(fn () => $migracion->up());
            $this->assertSame(1, DB::table('ventas')->value('correlativo_ticket'));
            $sql = "INSERT INTO $esquema.ventas (id, organizacion_id, sede_id, punto_venta_id, personal_id, socio_id, vendido_en)
                    SELECT %d, organizacion_id, sede_id, punto_venta_id, personal_id, socio_id, now()
                    FROM $esquema.ventas ORDER BY id LIMIT 1 RETURNING correlativo_ticket";
            pg_query($segunda, "SET statement_timeout = '10s'");
            DB::transaction(function () use ($segunda, $sql): void {
                $this->assertSame(2, DB::scalar(sprintf($sql, -1)));
                $this->assertTrue(pg_send_query($segunda, sprintf($sql, -2)));
                $pid = pg_get_pid($segunda);
                $limite = microtime(true) + 4;
                do {
                    $esperando = DB::scalar('select pg_backend_pid() = any(pg_blocking_pids(?))', [$pid]);
                    if (! $esperando) {
                        usleep(10000);
                    }
                } while (! $esperando && microtime(true) < $limite);
                $this->assertTrue($esperando);
            });
            $resultado = pg_get_result($segunda);
            $this->assertSame(PGSQL_TUPLES_OK, pg_result_status($resultado), pg_result_error($resultado));
            $this->assertSame('3', pg_fetch_result($resultado, 0, 0));
            $this->assertSame([1, 2, 3], DB::table('ventas')->orderBy('correlativo_ticket')->pluck('correlativo_ticket')->all());
        } finally {
            pg_close($segunda);
            DB::statement("SET search_path TO $ruta");
            DB::statement("DROP SCHEMA $esquema CASCADE");
        }
    }
}
