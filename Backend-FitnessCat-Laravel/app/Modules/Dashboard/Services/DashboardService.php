<?php

namespace App\Modules\Dashboard\Services;

use App\Modules\Acceso\Models\RegistroAcceso;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Membresias\Models\Membresia;
use App\Modules\Personal\Models\Personal;
use App\Modules\Socios\Models\Socio;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use Illuminate\Support\Carbon;

class DashboardService
{
    private function limitarIngresos(Personal $persona): \Closure
    {
        return static function ($consulta) use ($persona): void {
            $sedes = $persona->sedeIdsConPermiso('ingresos.ver');
            if ($sedes === null) {
                return;
            }
            $consulta->whereIn('sede_id', $sedes);
            foreach ($sedes as $sede) {
                $areas = $persona->areaIdsConPermisoEnSede('ingresos.ver', $sede);
                if ($areas !== null) {
                    $consulta->where(fn ($q) => $q->where('sede_id', '!=', $sede)
                        ->orWhereHas('puntoVenta', fn ($pv) => $pv->whereIn('area_id', $areas)));
                }
            }
        };
    }

    public function resumen(
        int $organizacionId,
        Personal $personalActual,
        ?int $sedeId,
        bool $incluyeBajoInventario,
        string $hoy,
    ): array {
        $sedesRestringidas = $sedeId === null && ! $personalActual->tieneAccesoATodasLasSedes()
            ? $personalActual->sedeIdsPermitidas()
            : null;

        $filtrarSede = static function ($query) use ($sedeId, $sedesRestringidas): void {
            if ($sedeId !== null) {
                $query->where('sede_id', $sedeId);
            } elseif ($sedesRestringidas !== null) {
                $query->whereIn('sede_id', $sedesRestringidas);
            }
        };

        $sociosActivos = Socio::where('organizacion_id', $organizacionId)
            ->whereNull('desactivado_en')
            ->count();

        $membresiasVigentes = Membresia::where('organizacion_id', $organizacionId)
            ->whereNull('cancelado_en')
            ->where('fecha_inicio', '<=', $hoy)
            ->where('fin_exclusivo', '>', $hoy)->sinPausa($hoy)
            ->tap($filtrarSede)
            ->count();

        $accesosHoy = RegistroAcceso::where('organizacion_id', $organizacionId)
            ->where('ocurrido_en', '>=', Carbon::parse($hoy, 'America/Lima')->utc())
            ->where('ocurrido_en', '<', Carbon::parse($hoy, 'America/Lima')->addDay()->utc())
            ->when($personalActual->sedeIdsConPermiso('accesos.registrar') !== null, fn ($q) => $q->whereIn('sede_id', $personalActual->sedeIdsConPermiso('accesos.registrar')))
            ->tap($filtrarSede)
            ->selectRaw("count(*) filter (where resultado = 'permitido') as permitidos, count(*) filter (where resultado = 'rechazado') as rechazados")
            ->first();

        $turnosAbiertos = TurnoCaja::where('organizacion_id', $organizacionId)
            ->whereNull('cerrado_en')
            ->tap($filtrarSede)
            ->count();

        $ventasHoy = Venta::where('organizacion_id', $organizacionId)
            ->whereNull('anulado_en')
            ->whereDate('vendido_en', $hoy)
            ->tap($this->limitarIngresos($personalActual))
            ->tap($filtrarSede)
            ->selectRaw('count(*) as cantidad, coalesce(sum(total_centimos), 0) as total_centimos')
            ->first();

        $existenciasBajoMinimo = $incluyeBajoInventario
            ? Existencia::with(['producto', 'almacen', 'sede'])
                ->where('organizacion_id', $organizacionId)
                ->whereColumn('cantidad', '<=', 'minimo')
                ->tap($filtrarSede)
                ->orderBy('cantidad')
                ->limit(10)
                ->get()
            : [];

        return [
            'fecha' => $hoy,
            'socios_activos' => $sociosActivos,
            'membresias_vigentes' => $membresiasVigentes,
            'accesos_hoy' => [
                'permitidos' => (int) ($accesosHoy->permitidos ?? 0),
                'rechazados' => (int) ($accesosHoy->rechazados ?? 0),
            ],
            'turnos_abiertos' => $turnosAbiertos,
            'ventas_hoy' => ! $personalActual->tienePermiso('ingresos.ver', $sedeId) ? null : [
                'cantidad' => (int) ($ventasHoy->cantidad ?? 0),
                'total_centimos' => (int) ($ventasHoy->total_centimos ?? 0),
            ],
            'productos_bajo_minimo' => $existenciasBajoMinimo,
        ];
    }

    public function resumenWeb(
        int $organizacionId,
        Personal $personalActual,
        ?int $sedeId,
        bool $incluyeBajoInventario,
        string $hoy,
    ): array {
        $base = $this->resumen($organizacionId, $personalActual, $sedeId, $incluyeBajoInventario, $hoy);

        $sedesRestringidas = $sedeId === null && ! $personalActual->tieneAccesoATodasLasSedes()
            ? $personalActual->sedeIdsPermitidas()
            : null;

        $filtrarSede = static function ($query) use ($sedeId, $sedesRestringidas): void {
            if ($sedeId !== null) {
                $query->where('sede_id', $sedeId);
            } elseif ($sedesRestringidas !== null) {
                $query->whereIn('sede_id', $sedesRestringidas);
            }
        };

        $hasta7Dias = Carbon::parse($hoy)->addDays(7)->toDateString();

        $membresiasPorVencer = Membresia::with(['socio', 'plan'])
            ->where('organizacion_id', $organizacionId)
            ->whereNull('cancelado_en')
            ->where('fecha_inicio', '<=', $hoy)
            ->where('fin_exclusivo', '>', $hoy)->sinPausa($hoy)
            ->where('fin_exclusivo', '<=', $hasta7Dias)
            ->tap($filtrarSede)
            ->orderBy('fin_exclusivo')
            ->limit(6)
            ->get();

        $accesosRecientes = RegistroAcceso::with(['socio', 'sede'])
            ->where('organizacion_id', $organizacionId)
            ->tap($filtrarSede)
            ->when($personalActual->sedeIdsConPermiso('accesos.registrar') !== null, fn ($q) => $q->whereIn('sede_id', $personalActual->sedeIdsConPermiso('accesos.registrar')))
            ->orderByDesc('ocurrido_en')
            ->limit(8)
            ->get();

        $ventasRecientes = Venta::with(['puntoVenta'])
            ->where('organizacion_id', $organizacionId)
            ->whereNull('anulado_en')
            ->whereDate('vendido_en', $hoy)
            ->tap($this->limitarIngresos($personalActual))
            ->tap($filtrarSede)
            ->orderByDesc('vendido_en')
            ->limit(6)
            ->get();

        $turnoAbiertoActual = TurnoCaja::where('organizacion_id', $organizacionId)
            ->whereNull('cerrado_en')
            ->tap($filtrarSede)
            ->when(! $personalActual->cubrePermiso('ingresos.ver'), fn ($q) => $q->where(fn ($grupo) => $grupo
                ->where('personal_id', $personalActual->id)
                ->orWhere(fn ($otros) => $otros->tap($this->limitarIngresos($personalActual)))))
            ->orderByDesc('abierto_en')
            ->first();

        $roles = $personalActual->asignacionesRoles
            ->pluck('rol.nombre')
            ->filter()
            ->map(fn ($r) => mb_strtolower($r));

        $esAdmin = $roles->contains(fn ($r) => in_array($r, ['propietario', 'administrador'], true));
        $esRecepcion = $roles->contains(fn ($r) => str_contains($r, 'recepcion'));

        return array_merge($base, [
            'membresias_por_vencer' => $membresiasPorVencer,
            'accesos_recientes' => $accesosRecientes,
            'ventas_recientes' => $ventasRecientes,
            'turno_abierto_actual' => $turnoAbiertoActual,
            'vista_defecto' => (! $esAdmin && $esRecepcion) ? 'recepcion' : 'admin',
        ]);
    }
}
