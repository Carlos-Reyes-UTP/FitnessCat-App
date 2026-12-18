<?php

namespace App\Modules\Membresias\Services;

use App\Modules\Ventas\Models\PuntoVenta;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CuotasService
{
    public const RECURSOS = ['sedes' => 'Sedes', 'personal' => 'Personal activo', 'puntos_venta' => 'Puntos de venta activos'];

    public function __construct(private readonly LicenciaLocalService $licencias) {}

    /** @return array{sedes:int, personal:int, puntos_venta:int} */
    public function uso(int $organizacionId): array
    {
        $uso = DB::table('organizaciones')->where('id', $organizacionId)
            ->selectSub(DB::table('sedes')->whereColumn('organizacion_id', 'organizaciones.id')->selectRaw('count(*)'), 'sedes')
            ->selectSub(DB::table('personal')->whereColumn('organizacion_id', 'organizaciones.id')->whereNull('desactivado_en')->selectRaw('count(*)'), 'personal')
            ->selectSub(DB::table('puntos_venta')->whereColumn('organizacion_id', 'organizaciones.id')->where('activo', true)->selectRaw('count(*)'), 'puntos_venta')
            ->firstOrFail();

        return (array) $uso;
    }

    /** El bloqueo se conserva hasta confirmar el alta o la reactivación. */
    public function exigirCupo(int $organizacionId, string ...$recursos): void
    {
        DB::table('organizaciones')->where('id', $organizacionId)->lockForUpdate()->firstOrFail();
        $estado = $this->licencias->estadoOrganizacion($organizacionId);
        $limites = $estado['limites'] ?? [];
        foreach ($recursos as $recurso) {
            if (! isset($limites[$recurso])) {
                continue;
            }
            $uso ??= $this->uso($organizacionId);
            if ($uso[$recurso] >= $limites[$recurso]) {
                throw ValidationException::withMessages(['cuota' => self::RECURSOS[$recurso].' · En uso '.$uso[$recurso].', límite '.$limites[$recurso].'. No hay cupo para otra alta o reactivación.']);
            }
        }
    }

    public function crearPunto(array $datos): PuntoVenta
    {
        return DB::transaction(function () use ($datos): PuntoVenta {
            $this->exigirCupo($datos['organizacion_id'], 'puntos_venta');

            return PuntoVenta::create($datos);
        }, 3);
    }

    public function cambiarEstadoPunto(PuntoVenta $punto, ?bool $activo = null): PuntoVenta
    {
        return DB::transaction(function () use ($punto, $activo): PuntoVenta {
            DB::table('organizaciones')->where('id', $punto->organizacion_id)->lockForUpdate()->firstOrFail();
            $actual = PuntoVenta::where('organizacion_id', $punto->organizacion_id)->lockForUpdate()->findOrFail($punto->id);
            $activo ??= ! $actual->activo;
            if ($activo && ! $actual->activo) {
                $this->exigirCupo($actual->organizacion_id, 'puntos_venta');
                if (PuntoVenta::where('organizacion_id', $actual->organizacion_id)->where('sede_id', $actual->sede_id)->where('activo', true)->exists()) {
                    abort_unless(app(PlanComercialService::class)->tieneFuncion($actual->organizacion_id, 'multiples_puntos_venta'), 403);
                }
            }
            $actual->update(['activo' => $activo]);

            return $actual;
        }, 3);
    }
}
