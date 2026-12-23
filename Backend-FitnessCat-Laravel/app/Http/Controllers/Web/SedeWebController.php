<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Services\CuotasService;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Organizacion\Services\OrganizacionSetupService;
use App\Modules\Personal\Models\Personal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SedeWebController extends Controller
{
    public function __construct(private readonly OrganizacionSetupService $setupService) {}

    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $query = Sede::withCount(['areas', 'almacenes', 'puntosVenta'])
            ->where('organizacion_id', $organizacionId);

        if (! $personalActual->tieneAccesoATodasLasSedes()) {
            $query->whereIn('id', $personalActual->sedeIdsPermitidas());
        }

        if ($request->filled('q')) {
            $q = trim($request->string('q')->toString());
            $query->where(static function ($sub) use ($q): void {
                $sub->where('nombre', 'ilike', "%{$q}%")
                    ->orWhere('codigo', 'ilike', "%{$q}%")
                    ->orWhere('zona_horaria', 'ilike', "%{$q}%");
            });
        }

        $sedes = $query->orderBy('id')->get();
        $sedesEditables = $sedes
            ->filter(static fn (Sede $s): bool => $personalActual->tieneAlgunPermiso(['personal.gestionar', 'roles.gestionar'], (int) $s->id))
            ->pluck('id')
            ->values()
            ->all();

        return view('sedes.index', [
            'sedes' => $sedes,
            'puedeMultiplesSedes' => $this->planTieneFuncion($request, 'multiples_sedes'),
            'incluyeAreas' => $this->planTieneFuncion($request, 'gestion_areas'),
            'sedesEditables' => $sedesEditables,
            'filtros' => [
                'q' => $request->string('q')->toString(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'roles.gestionar');

        if (Sede::where('organizacion_id', $organizacionId)->exists()
            && ! $this->planTieneFuncion($request, 'multiples_sedes')) {
            return back()->with('error', 'Crear múltiples sedes requiere el plan Profesional Cloud.');
        }

        $data = $request->validate([
            'codigo' => [
                'required',
                'string',
                'max:20',
                Rule::unique('sedes', 'codigo')->where('organizacion_id', $organizacionId),
            ],
            'nombre' => ['required', 'string', 'max:255'],
            'zona_horaria' => ['required', 'string', 'max:64'],
        ]);

        DB::transaction(function () use ($organizacionId, $data): void {
            app(CuotasService::class)->exigirCupo($organizacionId, 'sedes', 'puntos_venta');
            $sede = Sede::create([
                'organizacion_id' => $organizacionId,
                'codigo' => strtoupper(trim($data['codigo'])),
                'nombre' => trim($data['nombre']),
                'zona_horaria' => trim($data['zona_horaria']),
            ]);

            $this->setupService->crearEstructuraInicialSede($organizacionId, $sede->id);
        });

        return back()->with('exito', 'Sede creada con almacén, área y punto de venta iniciales.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $sede = Sede::where('organizacion_id', $organizacionId)->findOrFail($id);
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar'], (int) $sede->id);

        $data = $request->validate([
            'codigo' => [
                'required',
                'string',
                'max:20',
                Rule::unique('sedes', 'codigo')
                    ->where('organizacion_id', $organizacionId)
                    ->ignore($sede->id),
            ],
            'nombre' => ['required', 'string', 'max:255'],
            'zona_horaria' => ['required', 'string', 'max:64'],
        ]);

        $sede->update([
            'codigo' => strtoupper(trim($data['codigo'])),
            'nombre' => trim($data['nombre']),
            'zona_horaria' => trim($data['zona_horaria']),
        ]);

        return back()->with('exito', 'Sede actualizada.');
    }
}
