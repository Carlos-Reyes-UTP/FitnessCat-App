<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Inventario\Models\Almacen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AlmacenWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $sedesDisponibles = $request->attributes->get('sedes_disponibles', collect());

        $query = Almacen::with('sede')->where('organizacion_id', $organizacionId);
        $this->aplicarFiltroSedesPermitidas($request, $query);

        return view('almacenes.index', [
            'almacenes' => $query->orderBy('sede_id')->orderBy('id')->get(),
            'sedes' => $sedesDisponibles,
            'puedeMultiplesAlmacenes' => $this->planTieneFuncion($request, 'multiples_almacenes'),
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
                Rule::unique('almacenes', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->where('sede_id', $request->integer('sede_id')),
            ],
        ]);

        $this->autorizarPermiso($request, 'inventario.ingresar', (int) $data['sede_id']);
        $this->autorizarFuncionPlan($request, 'multiples_almacenes', 'Los múltiples almacenes requieren el plan Plus o Profesional.');

        Almacen::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $data['sede_id'],
            'nombre' => trim($data['nombre']),
            'es_principal' => false,
        ]);

        return back()->with('exito', 'Almacén creado.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $almacen = Almacen::where('organizacion_id', $organizacionId)->findOrFail($id);

        $this->autorizarPermiso($request, 'inventario.ingresar', (int) $almacen->sede_id);

        $data = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('almacenes', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->where('sede_id', $almacen->sede_id)
                    ->ignore($almacen->id),
            ],
        ]);

        $almacen->update(['nombre' => trim($data['nombre'])]);

        return back()->with('exito', 'Almacén actualizado.');
    }
}
