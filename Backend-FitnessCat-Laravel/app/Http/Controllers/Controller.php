<?php

namespace App\Http\Controllers;

use App\Models\Personal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

abstract class Controller
{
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
     * Devuelve un tamaño de página seguro acotado entre 1 y $max (por defecto máximo 10)
     * para prevenir agotamiento de memoria/DoS en endpoints de listado.
     */
    protected function limitePorPagina(Request $request, int $default = 10, int $max = 10): int
    {
        $solicitado = $request->filled('per_page') ? $request->integer('per_page') : $default;

        return min(max($solicitado, 1), $max);
    }
}
