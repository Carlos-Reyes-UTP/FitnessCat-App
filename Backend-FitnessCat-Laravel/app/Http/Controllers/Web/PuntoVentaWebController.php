<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Inventario\Models\Almacen;
use App\Modules\Membresias\Services\CuotasService;
use App\Modules\Organizacion\Models\Area;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\PuntoVenta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PuntoVentaWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $sedesDisponibles = $request->attributes->get('sedes_disponibles', collect());

        $query = PuntoVenta::with(['sede', 'area', 'almacen'])
            ->where('organizacion_id', $organizacionId);
        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('sede_id')) {
            $query->where('sede_id', $request->integer('sede_id'));
        }

        if ($request->filled('q')) {
            $q = trim($request->string('q')->toString());
            $query->where('nombre', 'ilike', "%{$q}%");
        }

        $conteosEstado = [
            'activos' => (clone $query)->where('activo', true)->count(),
            'inactivos' => (clone $query)->where('activo', false)->count(),
        ];
        $conteosEstado['todos'] = $conteosEstado['activos'] + $conteosEstado['inactivos'];

        $estado = $request->string('estado', 'todos')->toString();
        if (! in_array($estado, ['todos', 'activos', 'inactivos'], true)) {
            $estado = 'todos';
        }
        if ($estado === 'activos') {
            $query->where('activo', true);
        } elseif ($estado === 'inactivos') {
            $query->where('activo', false);
        }

        $sedesConEstructura = $sedesDisponibles->load(['areas', 'almacenes']);
        $sedesGestionables = $sedesConEstructura
            ->filter(static fn ($s): bool => $personalActual->tieneAlgunPermiso(['personal.gestionar', 'roles.gestionar'], (int) $s->id))
            ->pluck('id')
            ->values()
            ->all();
        $pvPorSede = PuntoVenta::where('organizacion_id', $organizacionId)
            ->selectRaw('sede_id, count(*) as total')
            ->groupBy('sede_id')
            ->pluck('total', 'sede_id');

        return view('puntos-venta.index', [
            'puntosVenta' => $query->orderBy('sede_id')->orderBy('id')->get(),
            'sedes' => $sedesConEstructura,
            'puedeMultiplesPv' => $this->planTieneFuncion($request, 'multiples_puntos_venta'),
            'conteosEstado' => $conteosEstado,
            'pvPorSede' => $pvPorSede,
            'puedeGestionarPv' => $personalActual->tieneAlgunPermiso(['personal.gestionar', 'roles.gestionar']),
            'sedesGestionables' => $sedesGestionables,
            'filtros' => [
                'q' => $request->string('q')->toString(),
                'sede_id' => $request->integer('sede_id') ?: '',
                'estado' => $estado,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'area_id' => ['required', 'integer', Rule::exists('areas', 'id')->where('organizacion_id', $organizacionId)],
            'almacen_id' => ['nullable', 'integer', Rule::exists('almacenes', 'id')->where('organizacion_id', $organizacionId)],
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('puntos_venta', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->where('sede_id', $request->integer('sede_id')),
            ],
        ]);

        $vendeMembresias = $request->boolean('vende_membresias');
        $vendeProductos = $request->boolean('vende_productos');
        $sedeId = (int) $data['sede_id'];

        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar'], $sedeId);

        if (PuntoVenta::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->exists()) {
            $this->autorizarFuncionPlan($request, 'multiples_puntos_venta', 'Los múltiples puntos de venta requieren el plan Plus o Profesional.');
        }

        if (! $vendeMembresias && ! $vendeProductos) {
            return back()->withInput()->with('error', 'El punto de venta debe vender membresías, productos o ambos.');
        }

        if ($vendeProductos && empty($data['almacen_id'])) {
            return back()->withInput()->with('error', 'Debes seleccionar un almacén cuando el punto de venta vende productos.');
        }

        Area::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->findOrFail($data['area_id']);
        if ($vendeProductos) {
            Almacen::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->findOrFail($data['almacen_id']);
        }

        app(CuotasService::class)->crearPunto([
            'organizacion_id' => $organizacionId,
            'sede_id' => $sedeId,
            'area_id' => $data['area_id'],
            'almacen_id' => $vendeProductos ? $data['almacen_id'] : null,
            'nombre' => trim($data['nombre']),
            'vende_membresias' => $vendeMembresias,
            'vende_productos' => $vendeProductos,
            'activo' => true,
        ]);

        return back()->with('exito', 'Punto de venta creado.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $pv = PuntoVenta::where('organizacion_id', $organizacionId)->findOrFail($id);
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar'], (int) $pv->sede_id);

        $data = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('puntos_venta', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->where('sede_id', $pv->sede_id)
                    ->ignore($pv->id),
            ],
            'area_id' => ['required', 'integer', Rule::exists('areas', 'id')->where('organizacion_id', $organizacionId)->where('sede_id', $pv->sede_id)],
            'almacen_id' => ['nullable', 'integer', Rule::exists('almacenes', 'id')->where('organizacion_id', $organizacionId)->where('sede_id', $pv->sede_id)],
        ]);

        $vendeMembresias = $request->boolean('vende_membresias');
        $vendeProductos = $request->boolean('vende_productos');

        if (! $vendeMembresias && ! $vendeProductos) {
            return back()->withInput()->with('error', 'El punto de venta debe vender membresías, productos o ambos.');
        }

        if ($vendeProductos && empty($data['almacen_id'])) {
            return back()->withInput()->with('error', 'Debes seleccionar un almacén cuando el punto de venta vende productos.');
        }

        $pv->update([
            'nombre' => trim($data['nombre']),
            'area_id' => $data['area_id'],
            'almacen_id' => $vendeProductos ? $data['almacen_id'] : null,
            'vende_membresias' => $vendeMembresias,
            'vende_productos' => $vendeProductos,
        ]);

        return back()->with('exito', 'Punto de venta actualizado.');
    }

    public function cambiarEstado(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $pv = PuntoVenta::where('organizacion_id', $organizacionId)->findOrFail($id);
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar'], (int) $pv->sede_id);

        $pv = app(CuotasService::class)->cambiarEstadoPunto($pv);

        return back()->with('exito', $pv->activo ? 'Punto de venta activado.' : 'Punto de venta desactivado.');
    }
}
