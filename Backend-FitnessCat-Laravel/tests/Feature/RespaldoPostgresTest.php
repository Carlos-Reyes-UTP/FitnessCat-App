<?php

namespace Tests\Feature;

use App\Support\RespaldoPostgres;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class RespaldoPostgresTest extends TestCase
{
    public static function copiasInvalidas(): array
    {
        return [
            'vacía con su propia suma' => ['', ''],
            'truncada tras la publicación' => ['datos', 'datos originales'],
        ];
    }

    #[DataProvider('copiasInvalidas')]
    public function test_no_reutiliza_ni_sobrescribe_copias_diarias_invalidas(string $contenido, string $original): void
    {
        $this->freezeTime();
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'fc-respaldo-'.bin2hex(random_bytes(12));
        mkdir($dir, 0700);
        try {
            config(['fitnesscat.respaldos.directorio' => $dir, 'fitnesscat.respaldos.bin' => $dir]);
            $db = DB::connection();
            $instancia = substr(hash('sha256', json_encode([$db->getConfig('host'), $db->getConfig('port'), $db->getDatabaseName()])), 0, 12);
            $ruta = $dir.DIRECTORY_SEPARATOR.'fitnesscat-'.config('fitnesscat.modalidad').'-'.$instancia.'-'.now('America/Lima')->format('Ymd').'-diario.dump';
            file_put_contents($ruta, $contenido);
            file_put_contents($ruta.'.sha256', hash('sha256', $original));

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('suma de control');
            try {
                (new RespaldoPostgres)->crear(true);
            } finally {
                $this->assertSame($contenido, file_get_contents($ruta));
                $this->assertSame(hash('sha256', $original), file_get_contents($ruta.'.sha256'));
            }
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
