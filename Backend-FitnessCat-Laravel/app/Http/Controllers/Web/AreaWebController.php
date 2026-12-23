<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Organizacion\Models\Area;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AreaWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $sedesDisponibles = $request->attributes->get('sedes_disponibles', collect());

        $query = Area::with('sede')->withCount('puntosVenta')->where('organizacion_id', $organizacionId);
        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('sede_id')) {
            $query->where('sede_id', $request->integer('sede_id'));
        }

        if ($request->filled('q')) {
            $q = trim($request->string('q')->toString());
            $query->where(static function ($sub) use ($q): void {
                $sub->where('nombre', 'ilike', "%{$q}%")
                    ->orWhere('ubicacion', 'ilike', "%{$q}%");
            });
        }

        return view('areas.index', [
            'areas' => $query->orderBy('sede_id')->orderBy('id')->get(),
            'sedes' => $sedesDisponibles,
            'sedeFiltro' => $request->integer('sede_id') ?: null,
            'filtros' => [
                'q' => $request->string('q')->toString(),
                'sede_id' => $request->integer('sede_id') ?: '',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('areas', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->where('sede_id', $request->integer('sede_id')),
            ],
            'ubicacion' => ['nullable', 'string', 'max:120'],
        ]);

        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar'], (int) $data['sede_id']);
        $this->autorizarFuncionPlan($request, 'gestion_areas', 'La gestión de áreas requiere el plan Plus o Profesional.');

        Area::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $data['sede_id'],
            'nombre' => trim($data['nombre']),
            'ubicacion' => isset($data['ubicacion']) && trim($data['ubicacion']) !== '' ? trim($data['ubicacion']) : null,
        ]);

        return back()->with('exito', 'Área registrada correctamente.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $area = Area::where('organizacion_id', $organizacionId)->findOrFail($id);

        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar'], (int) $area->sede_id);
        $this->autorizarFuncionPlan($request, 'gestion_areas', 'La gestión de áreas requiere el plan Plus o Profesional.');

        $data = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('areas', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->where('sede_id', $area->sede_id)
                    ->ignore($area->id),
            ],
            'ubicacion' => ['nullable', 'string', 'max:120'],
        ]);

        $area->update([
            'nombre' => trim($data['nombre']),
            'ubicacion' => isset($data['ubicacion']) && trim($data['ubicacion']) !== '' ? trim($data['ubicacion']) : null,
        ]);

        return back()->with('exito', 'Área actualizada.');
    }
}
