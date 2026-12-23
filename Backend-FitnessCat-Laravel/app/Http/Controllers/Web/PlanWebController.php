<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\Plan;
use App\Modules\Membresias\Services\PoliticaMembresias;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $hoy = $this->hoyLima();
        $actor = $request->attributes->get('personal_actual');

        $planes = Plan::where('organizacion_id', $organizacionId)
            ->orderByRaw('retirado_en is not null')
            ->orderBy('id')
            ->get();

        return view('planes.index', [
            'planes' => $planes,
            'planesActivos' => $planes->whereNull('retirado_en')->values(),
            'moneda' => $actor?->organizacion?->moneda ?? 'PEN',
            'hoy' => $hoy,
            'politica' => PoliticaMembresias::consultar($organizacionId),
            'editaPolitica' => $actor?->cubrePermiso('precios.cambiar') ?? false,
            'promociones' => DB::table('promociones')
                ->where('organizacion_id', $organizacionId)
                ->whereNull('retirada_en')
                ->where('hasta', '>=', $hoy)
                ->orderBy('desde')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'precios.cambiar');

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'duracion' => ['required', 'integer', 'min:1', 'max:3650'],
            'sesiones' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'hora_inicio' => ['nullable', 'required_with:hora_fin', 'date_format:H:i'],
            'hora_fin' => ['nullable', 'required_with:hora_inicio', 'date_format:H:i', 'after:hora_inicio'],
            'unidad' => ['required', Rule::in(Plan::UNIDADES)],
            'precio' => ['required', 'numeric', 'min:0', 'max:999999'],
        ]);

        Plan::create([
            'organizacion_id' => $organizacionId,
            'nombre' => trim($data['nombre']),
            'duracion' => (int) $data['duracion'],
            'sesiones' => $data['sesiones'] ?? null, 'hora_inicio' => $data['hora_inicio'] ?? null, 'hora_fin' => $data['hora_fin'] ?? null,
            'unidad' => $data['unidad'],
            'precio_centimos' => (int) round(((float) $data['precio']) * 100),
        ]);

        return back()->with('exito', 'Tarifa de membresía creada.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'precios.cambiar');

        $plan = Plan::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'duracion' => ['required', 'integer', 'min:1', 'max:3650'],
            'sesiones' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'hora_inicio' => ['nullable', 'required_with:hora_fin', 'date_format:H:i'],
            'hora_fin' => ['nullable', 'required_with:hora_inicio', 'date_format:H:i', 'after:hora_inicio'],
            'unidad' => ['required', Rule::in(Plan::UNIDADES)],
            'precio' => ['required', 'numeric', 'min:0', 'max:999999'],
        ]);

        $plan->update([
            'nombre' => trim($data['nombre']),
            'duracion' => (int) $data['duracion'],
            'sesiones' => $data['sesiones'] ?? null, 'hora_inicio' => $data['hora_inicio'] ?? null, 'hora_fin' => $data['hora_fin'] ?? null,
            'unidad' => $data['unidad'],
            'precio_centimos' => (int) round(((float) $data['precio']) * 100),
        ]);

        return back()->with('exito', 'Tarifa actualizada. Los cobros anteriores mantienen su precio original.');
    }

    public function cambiarEstado(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'precios.cambiar');

        $plan = Plan::where('organizacion_id', $organizacionId)->findOrFail($id);
        $reactivar = $plan->retirado_en !== null;

        $plan->update([
            'retirado_en' => $reactivar ? null : now(),
        ]);

        return back()->with('exito', $reactivar ? 'Tarifa reactivada.' : 'Tarifa retirada de nuevas ventas.');
    }
}
