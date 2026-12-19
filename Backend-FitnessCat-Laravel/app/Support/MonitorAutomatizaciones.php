<?php

namespace App\Support;

use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\DB;

class MonitorAutomatizaciones
{
    private const COLA = 'automatizaciones';

    public static function programador(): void
    {
        self::marcar('programador');
    }

    public static function trabajador(Looping $evento): void
    {
        if ($evento->connectionName === 'database' && in_array(self::COLA, explode(',', (string) $evento->queue), true)) {
            self::marcar('trabajador');
        }
    }

    private static function marcar(string $proceso): void
    {
        DB::statement(<<<'SQL'
            INSERT INTO estado_automatizaciones (proceso, ultima_senal) VALUES (?, ?)
            ON CONFLICT (proceso) DO UPDATE SET ultima_senal = EXCLUDED.ultima_senal
            WHERE estado_automatizaciones.ultima_senal <= EXCLUDED.ultima_senal - INTERVAL '30 seconds'
                OR estado_automatizaciones.ultima_senal > EXCLUDED.ultima_senal
        SQL, [$proceso, now()->toIso8601String()]);
    }

    /** @return array<string,int> */
    public static function incidencias(): array
    {
        $limite = now()->subMinutes(10);

        return [
            'Trabajos atrasados' => DB::table(config('queue.connections.database.table', 'jobs'))->where('queue', self::COLA)
                ->where('available_at', '<=', $limite->timestamp)->count(),
            'Ejecuciones fallidas' => DB::table('ejecuciones_tareas')->where('estado', 'fallida')->count(),
            'Avisos fallidos' => DB::table('avisos_socios')->where('estado', 'fallido')->count(),
            'Avisos pendientes de conciliación' => DB::table('avisos_socios')->where('estado', 'enviando')->where('actualizado_en', '<=', $limite)->count(),
        ];
    }

    /** @return list<string> */
    public static function activos(): array
    {
        return DB::table('estado_automatizaciones')->whereBetween('ultima_senal', [now()->subMinutes(3)->toIso8601String(), now()->toIso8601String()])
            ->pluck('proceso')->all();
    }
}
