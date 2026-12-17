<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Inventario\Models\Categoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoriaWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');

        $categorias = Categoria::withCount('productos')
            ->where('organizacion_id', $organizacionId)
            ->orderBy('nombre')
            ->get();

        return view('categorias.index', [
            'categorias' => $categorias,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'inventario.ingresar']);

        $data = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('categorias', 'nombre')->where('organizacion_id', $organizacionId),
            ],
        ]);

        Categoria::create([
            'organizacion_id' => $organizacionId,
            'nombre' => trim($data['nombre']),
        ]);

        return back()->with('exito', 'Categoría creada.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'inventario.ingresar']);

        $categoria = Categoria::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('categorias', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->ignore($categoria->id),
            ],
        ]);

        $categoria->update(['nombre' => trim($data['nombre'])]);

        return back()->with('exito', 'Categoría actualizada.');
    }
}
