<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class RespaldoPostgres
{
    private function directorio(): string
    {
        $ruta = config('fitnesscat.respaldos.directorio');
        $dir = $ruta ? realpath($ruta) : false;
        if (! $dir || ! is_dir($dir) || ! is_writable($dir) ||
            str_starts_with(strtolower($dir.DIRECTORY_SEPARATOR), strtolower(realpath(base_path()).DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('Configura una carpeta privada existente y escribible fuera del proyecto.');
        }

        return $dir.DIRECTORY_SEPARATOR;
    }

    private function ejecutar(string $utilidad, array $opciones): void
    {
        $cfg = DB::connection()->getConfig();
        if ($cfg['driver'] !== 'pgsql' || ! is_string($cfg['host'])) {
            throw new RuntimeException('Se requiere una conexión PostgreSQL con un servidor definido.');
        }
        $bin = config('fitnesscat.respaldos.bin');
        $programa = $bin ? rtrim($bin, '/\\').DIRECTORY_SEPARATOR.$utilidad : $utilidad;
        $proceso = new Process([$programa, '--no-password', ...$opciones], null, [
            'PGHOST' => $cfg['host'], 'PGPORT' => (string) $cfg['port'], 'PGUSER' => $cfg['username'],
            'PGPASSWORD' => (string) $cfg['password'], 'PGDATABASE' => $cfg['database'], 'PGSSLMODE' => $cfg['sslmode'] ?? 'prefer',
        ]);
        $proceso->setTimeout(3600);
        $proceso->run();
        if (! $proceso->isSuccessful()) {
            throw new RuntimeException("Falló $utilidad (código ".$proceso->getExitCode().'). Comprueba utilidades, versión, permisos, espacio y conexión.');
        }
    }

    private function verificarCopia(string $ruta): void
    {
        clearstatcache(true, $ruta);
        if (! is_file($ruta) || ! filesize($ruta) || ! is_file($ruta.'.sha256')) {
            throw new RuntimeException('Falta la copia, está vacía o no tiene suma de control.');
        }
        $suma = file_get_contents($ruta.'.sha256');
        $hash = hash_file('sha256', $ruta);
        if ($suma === false || $hash === false || ! hash_equals(trim($suma), $hash)) {
            throw new RuntimeException('No coincide la suma de control de la copia.');
        }
        $this->ejecutar('pg_restore', ['--list', $ruta]);
    }

    public function crear(bool $diario): string
    {
        $dir = $this->directorio();
        $instancia = substr(hash('sha256', json_encode([DB::connection()->getConfig('host'), DB::connection()->getConfig('port'), DB::connection()->getDatabaseName()])), 0, 12);
        $base = 'fitnesscat-'.config('fitnesscat.modalidad').'-'.$instancia;
        $hora = now('America/Lima');
        $archivo = $base.'-'.$hora->format('Ymd').($diario ? '-diario' : '-'.$hora->format('His').'-'.Str::random(8)).'.dump';
        $lock = fopen($dir.$base.'.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Hay otra copia en curso o no se pudo reservar la carpeta.');
        }
        $temporal = $dir.$archivo.'.'.Str::random(12).'.part';
        try {
            if (file_exists($dir.$archivo)) {
                $this->verificarCopia($dir.$archivo);

                return $archivo;
            }
            $this->ejecutar('pg_dump', ['--format=custom', '--file='.$temporal]);
            chmod($temporal, 0600);
            $this->ejecutar('pg_restore', ['--list', $temporal]);
            $hash = hash_file('sha256', $temporal);
            if (! $hash || ! file_put_contents($temporal.'.sha256', $hash) || ! rename($temporal.'.sha256', $dir.$archivo.'.sha256') || ! rename($temporal, $dir.$archivo)) {
                throw new RuntimeException('No se pudo publicar la copia completa.');
            }

            return $archivo;
        } finally {
            foreach ([$temporal, $temporal.'.sha256'] as $ruta) {
                if (is_file($ruta)) {
                    unlink($ruta);
                }
            }
            fclose($lock);
        }
    }

    public function restaurar(string $archivo, string $destino): void
    {
        if (! preg_match('/^fitnesscat-[a-z0-9-]+\.dump$/iD', $archivo) || ! preg_match('/^[a-z][a-z0-9_]{0,62}$/D', $destino)
            || $destino === DB::connection()->getDatabaseName()) {
            throw new RuntimeException('Usa el nombre de la copia y una base nueva con nombre distinto al origen.');
        }
        $ruta = $this->directorio().$archivo;
        $this->verificarCopia($ruta);
        // createdb falla si el destino existe. No borrar ni reutilizar bases, incluso tras un fallo.
        $this->ejecutar('createdb', ['--maintenance-db='.DB::connection()->getDatabaseName(), '--template=template0', $destino]);
        $this->ejecutar('pg_restore', ['--single-transaction', '--no-owner', '--no-privileges', '--dbname='.$destino, $ruta]);
    }
}
