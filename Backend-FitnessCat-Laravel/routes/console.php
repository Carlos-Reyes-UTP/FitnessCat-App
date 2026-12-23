<?php

use App\Modules\Organizacion\Services\TareasDiariasService;
use App\Modules\Ventas\Services\AlertasCajaService;
use App\Support\CorreoOperativo;
use App\Support\LimpiezaTemporales;
use App\Support\MonitorAutomatizaciones;
use App\Support\RespaldoPostgres;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('respaldos:crear {--diario}', function (RespaldoPostgres $copias): void {
    $this->info($copias->crear((bool) $this->option('diario')));
})->purpose('Crear una copia de PostgreSQL y verificar su catálogo');

if (config('fitnesscat.respaldos.automaticos')) {
    Schedule::command('respaldos:crear --diario')->hourly()->timezone('America/Lima')->withoutOverlapping(90);
}

Artisan::command('respaldos:restaurar {archivo} {destino}', function (RespaldoPostgres $copias): void {
    $copias->restaurar($this->argument('archivo'), $this->argument('destino'));
    $this->info('Restauración terminada en una base nueva. La conexión actual se conserva.');
})->purpose('Restaurar una copia de confianza en una base PostgreSQL nueva');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('tareas:programar', function (TareasDiariasService $tareas): void {
    $this->info('Ejecuciones encoladas: '.$tareas->programar());
})->purpose('Encolar el día de Lima y recuperar periodos pendientes por organización');

Schedule::command('tareas:programar')->timezone('America/Lima')->everyMinute()
    ->onSuccess(static fn () => MonitorAutomatizaciones::programador());

Artisan::command('correo:diagnostico', function (): int {
    $problemas = CorreoOperativo::problemas();
    foreach ($problemas as $problema) {
        $this->error($problema);
    }
    $this->line('Solo se revisó la configuración. La entrega al buzón requiere una prueba autorizada.');

    return $problemas === [] ? 0 : 1;
})->purpose('Revisar remitente, transporte y URL de los enlaces sin enviar correo');

Artisan::command('tareas:salud', function (): int {
    $activos = MonitorAutomatizaciones::activos();
    $incidencias = MonitorAutomatizaciones::incidencias();
    foreach (['programador', 'trabajador'] as $proceso) {
        $this->line(ucfirst($proceso).(in_array($proceso, $activos, true) ? ' activo' : ' sin señal en los últimos tres minutos'));
    }
    foreach ($incidencias as $tipo => $cantidad) {
        $this->line($tipo.': '.$cantidad);
    }
    $this->line('Avisos de socios en '.(config('fitnesscat.avisos_socios_enviar') ? 'envío' : 'simulación'));
    $this->line('Limpieza en '.(config('fitnesscat.limpieza.aplicar') ? 'borrado' : 'simulación'));

    return array_diff(['programador', 'trabajador'], $activos) === [] && array_sum($incidencias) === 0 ? 0 : 1;
})->purpose('Comprobar las señales de automatización y las operaciones que requieren revisión');

Artisan::command('caja:revisar-turnos', function (AlertasCajaService $alertas): void {
    $this->info('Alertas de caja generadas: '.$alertas->revisar());
})->purpose('Detectar turnos prolongados sin actividad y avisar sin cerrar la caja');

Schedule::command('caja:revisar-turnos')->everyMinute();

Artisan::command('temporales:limpiar {--aplicar : Eliminar los registros elegibles} {--programada : Usar la política diaria configurada}', function (LimpiezaTemporales $limpieza): int {
    $programada = $this->option('programada');
    if ($programada && $this->option('aplicar')) {
        $this->error('Elige la ejecución programada o la aplicación manual.');

        return 1;
    }

    $aplicar = $programada ? config('fitnesscat.limpieza.aplicar') : $this->option('aplicar');
    $totales = $programada ? $limpieza->programada() : $limpieza->revisar($aplicar);
    if ($totales === null) {
        $this->info('El ciclo de hoy ya se completó.');

        return 0;
    }

    $this->table(['Tabla', $aplicar ? 'Eliminados' : 'Candidatos'], collect($totales)
        ->map(fn (int $total, string $tabla): array => [$tabla, $total])->values()->all());
    $this->info(($aplicar ? 'Total eliminado: ' : 'Simulación sin borrar registros. Total: ').array_sum($totales));

    return 0;
})->purpose('Previsualizar o depurar registros temporales vencidos');

Schedule::command('temporales:limpiar --programada')->everyMinute()
    ->when(fn (): bool => app(LimpiezaTemporales::class)->pendiente());

Artisan::command('temporales:estado', function (): void {
    $this->info(config('fitnesscat.limpieza.aplicar') ? 'Modo automático de borrado' : 'Modo automático de simulación');
    $ciclos = DB::table('limpiezas_temporales')->orderByDesc('inicio_en')->limit(10)->get();
    $filas = [];
    foreach ($ciclos as $ciclo) {
        $modo = $ciclo->simulacion ? 'Simulación' : 'Borrado';
        $totales = is_string($ciclo->totales)
            ? json_decode($ciclo->totales, true, flags: JSON_THROW_ON_ERROR)
            : (is_array($ciclo->totales) ? $ciclo->totales : null);
        if (! is_array($totales) || $totales === []) {
            $filas[] = [$ciclo->periodo, $modo, '-', ($ciclo->fin_en ?? null) === null ? 'En curso' : 'Sin totales'];

            continue;
        }
        foreach ($totales as $tabla => $cantidad) {
            $filas[] = [$ciclo->periodo, $modo, $tabla, $cantidad];
        }
    }
    $this->table(['Día de Lima', 'Modo', 'Tabla', 'Cantidad'], $filas);
})->purpose('Consultar los diez últimos ciclos programados de limpieza');

Artisan::command('tareas:estado {--organizacion= : ID de la organización} {--pendientes : Solo ejecuciones sin completar} {--historial : Incluir periodos anteriores}', function (): int {
    $organizacion = $this->option('organizacion');
    if ($organizacion !== null && ! ctype_digit((string) $organizacion)) {
        $this->error('El identificador de organización debe ser numérico.');

        return 1;
    }

    $consulta = DB::table('ejecuciones_tareas as e')
        ->select('organizacion_id', 'tarea', 'periodo', 'estado', 'intentos', 'inicio_en', 'fin_en', 'resultado', 'ultimo_error')
        ->orderBy('organizacion_id')->orderBy('tarea')->orderByDesc('periodo');
    if ($organizacion !== null) {
        $consulta->where('organizacion_id', $organizacion);
    }
    if ($this->option('pendientes')) {
        $consulta->where('estado', '!=', 'completada');
    } elseif (! $this->option('historial')) {
        $consulta->where('periodo', '=', DB::table('ejecuciones_tareas as ultima')
            ->selectRaw('max(ultima.periodo)')
            ->whereColumn('ultima.organizacion_id', 'e.organizacion_id')
            ->whereColumn('ultima.tarea', 'e.tarea'));
    }

    $this->table(
        ['Org.', 'Tarea', 'Día Lima', 'Estado', 'Intentos', 'Inicio UTC', 'Fin UTC', 'Resultado', 'Último error'],
        $consulta->get()->map(fn (object $fila): array => (array) $fila)->all()
    );

    return 0;
})->purpose('Consultar el último periodo de cada tarea o revisar pendientes e historial');
