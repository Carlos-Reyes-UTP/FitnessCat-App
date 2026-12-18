<?php

namespace App\Modules\Membresias\Services;

use App\Modules\Membresias\Models\OfertaComercial;

class PlanComercialService
{
    public const ZONA_HORARIA_NEGOCIO = 'America/Lima';

    /**
     * Devuelve la oferta por defecto para la prueba gratuita de 14 días (nube + plus).
     */
    public function ofertaPruebaPorDefecto(): ?OfertaComercial
    {
        return OfertaComercial::where('modalidad', 'nube')
            ->where('nivel', 'plus')
            ->orderByDesc('revision')
            ->first();
    }

    /**
     * Obtiene los códigos de funciones habilitadas para una organización según sus contratos vigentes
     * o su clave local verificada offline en modalidad local.
     *
     * @return list<string>
     */
    public function funcionesActivas(int $organizacionId): array
    {
        return $this->resumen($organizacionId)['funciones'];
    }

    public function tieneFuncion(int $organizacionId, string $funcion): bool
    {
        return in_array($funcion, $this->funcionesActivas($organizacionId), true);
    }

    public function resumen(int $organizacionId): array
    {
        $estado = app(LicenciaLocalService::class)->estadoOrganizacion($organizacionId);

        return [
            'nivel' => $estado['nivel'],
            'limites' => $estado['limites'],
            'modalidad' => $estado['modalidad'] ?? config('fitnesscat.modalidad'),
            'en_prueba' => $estado['estado'] === 'prueba',
            'funciones' => $estado['funciones'],
            'estado' => $estado['estado'],
            'modo_solo_lectura' => $estado['modo_solo_lectura'],
            'expira_en' => $estado['expira_en'],
        ];
    }
}
