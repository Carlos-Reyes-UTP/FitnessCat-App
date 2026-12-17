<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PlanWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');

        $planes = Plan::where('organizacion_id', $organizacionId)
            ->orderByRaw('retirado_en is not null')
            ->orderBy('id')
            ->get();

        return view('planes.index', [
            'planes' => $planes,
            'moneda' => $request->attributes->get('personal_actual')?->organizacion?->moneda ?? 'PEN',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'precios.cambiar');

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'duracion' => ['required', 'integer', 'min:1', 'max:3650'],
            'unidad' => ['required', Rule::in(Plan::UNIDADES)],
            'precio' => ['required', 'numeric', 'min:0', 'max:999999'],
        ]);

        Plan::create([
            'organizacion_id' => $organizacionId,
            'nombre' => trim($data['nombre']),
            'duracion' => (int) $data['duracion'],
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
            'unidad' => ['required', Rule::in(Plan::UNIDADES)],
            'precio' => ['required', 'numeric', 'min:0', 'max:999999'],
        ]);

        $plan->update([
            'nombre' => trim($data['nombre']),
            'duracion' => (int) $data['duracion'],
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
