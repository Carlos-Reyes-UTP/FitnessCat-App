<?php

namespace App\Http\Controllers;

use App\Modules\Personal\Models\Personal;
use App\Modules\Membresias\Services\PlanComercialService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Zona horaria de negocio (Lima, UTC-5, sin horario de verano).
     * Los instantes se guardan en UTC; los días de calendario se calculan en esta zona.
     */
    protected const ZONA_HORARIA_NEGOCIO = 'America/Lima';

    /**
     * Verifica que el personal autenticado tenga acceso a la sede indicada.
     */
    protected function autorizarSede(Request $request, int $sedeId): void
    {
        /** @var Personal $personal */
        $personal = $request->attributes->get('personal_actual');

        if (! $personal->tieneAccesoASede($sedeId)) {
            abort(403, 'No tienes acceso a la sede seleccionada.');
        }
    }

    /**
     * Verifica que el personal autenticado posea el permiso en el alcance indicado (organización/sede/área).
     */
    protected function autorizarPermiso(Request $request, string $codigo, ?int $sedeId = null, ?int $areaId = null): void
    {
        /** @var Personal $personal */
        $personal = $request->attributes->get('personal_actual');

        if (! $personal->tienePermiso($codigo, $sedeId, $areaId)) {
            abort(403, 'No tienes permisos suficientes en esta sede o área.');
        }
    }

    /**
     * Verifica que el personal autenticado posea al menos uno de los permisos en el alcance indicado.
     *
     * @param  list<string>  $codigos
     */
    protected function autorizarAlgunPermiso(Request $request, array $codigos, ?int $sedeId = null, ?int $areaId = null): void
    {
        /** @var Personal $personal */
        $personal = $request->attributes->get('personal_actual');

        if (! $personal->tieneAlgunPermiso($codigos, $sedeId, $areaId)) {
            abort(403, 'No tienes permisos suficientes en esta sede o área.');
        }
    }

    /**
     * Verifica si la organización cuenta con una función habilitada en su plan comercial vigente.
     */
    protected function planTieneFuncion(Request $request, string $funcion): bool
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');

        return app(PlanComercialService::class)->tieneFuncion($organizacionId, $funcion);
    }

    /**
     * Exige que el plan comercial vigente de la organización incluya la función indicada.
     */
    protected function autorizarFuncionPlan(Request $request, string $funcion, ?string $mensaje = null): void
    {
        if (! $this->planTieneFuncion($request, $funcion)) {
            abort(403, $mensaje ?? "Tu plan comercial actual no incluye la funcionalidad requerida ({$funcion}).");
        }
    }

    /**
     * Restringe una consulta a las sedes permitidas para el personal autenticado
     * y valida el filtro opcional `sede_id` cuando el cliente lo envía.
     */
    protected function aplicarFiltroSedesPermitidas(Request $request, Builder $query, string $columna = 'sede_id'): void
    {
        /** @var Personal $personal */
        $personal = $request->attributes->get('personal_actual');

        if ($request->filled('sede_id')) {
            $sedeId = $request->integer('sede_id');
            $this->autorizarSede($request, $sedeId);
            $query->where($columna, $sedeId);

            return;
        }

        if (! $personal->tieneAccesoATodasLasSedes()) {
            $query->whereIn($columna, $personal->sedeIdsPermitidas());
        }
    }

    /**
     * Día de calendario actual en Lima (Y-m-d).
     */
    protected function hoyLima(): string
    {
        return now(self::ZONA_HORARIA_NEGOCIO)->toDateString();
    }

    /**
     * Devuelve un tamaño de página seguro acotado entre 1 y $max (por defecto máximo 10)
     * para prevenir agotamiento de memoria/DoS en endpoints de listado.
     */
    protected function limitePorPagina(Request $request, int $default = 10, int $max = 10): int
    {
        $solicitado = $request->filled('per_page') ? $request->integer('per_page') : $default;

        return min(max($solicitado, 1), $max);
    }
}
