<?php

namespace App\Http\Controllers;

use App\Modules\Inventario\Services\CompraService;
use App\Modules\Ventas\Services\BitacoraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CompraController extends Controller
{
    public function index(Request $request, CompraService $compras): View|JsonResponse
    {
        $actor = $request->attributes->get('personal_actual');
        $org = $actor->organizacion_id;
        $request->validate(['sede_id' => 'nullable|integer', 'mes' => 'nullable|date_format:Y-m']);
        $sedes = DB::table('sedes')->where('organizacion_id', $org)->get(['id', 'nombre'])
            ->filter(fn ($s) => $actor->cubrePermiso('inventario.ingresar', $s->id) || $actor->cubrePermiso('ingresos.ver', $s->id))->values();
        $sede = $request->integer('sede_id') ?: $sedes->firstWhere('id', $request->attributes->get('sede_activa_id'))?->id ?? $sedes->first()?->id;
        abort_unless($sede && $sedes->contains('id', $sede), 403);
        $puedeComprar = $actor->cubrePermiso('inventario.ingresar', $sede);
        $puedeVer = $actor->cubrePermiso('ingresos.ver', $sede);
        $mes = $request->input('mes') ?: now('America/Lima')->format('Y-m');
        $desde = Carbon::parse($mes.'-01', 'America/Lima')->utc();
        $hasta = $desde->copy()->addMonth();
        $scope = ['organizacion_id' => $org, 'sede_id' => $sede];
        $almacenes = DB::table('almacenes')->where($scope)->orderByDesc('es_principal')->get(['id', 'nombre']);
        $proveedores = DB::table('proveedores')->where($scope)->orderBy('nombre')->get();
        $productos = DB::table('productos')->where('organizacion_id', $org)->whereNull('retirado_en')->orderBy('nombre')->get(['id', 'nombre', 'sku']);
        $costos = DB::table('existencias')->where($scope)->get(['producto_id', 'almacen_id', 'cantidad', 'costo_promedio_centimos']);
        $historial = DB::table('compras')->where($scope)->where('registrado_en', '>=', $desde)->where('registrado_en', '<', $hasta)
            ->orderByDesc('id')->paginate(20)->withQueryString();
        $lineas = DB::table('detalles_compra as d')->join('productos as p', 'p.id', '=', 'd.producto_id')->whereIn('compra_id', $historial->pluck('id'))
            ->where('d.organizacion_id', $org)->where('d.sede_id', $sede)->get(['d.*', 'p.nombre'])->groupBy('compra_id');
        $rentabilidad = $puedeVer ? $compras->rentabilidad($org, $sede, $desde, $hasta) : [];
        $datos = compact('sedes', 'sede', 'mes', 'puedeComprar', 'puedeVer', 'almacenes', 'proveedores', 'productos', 'costos', 'historial', 'lineas', 'rentabilidad');

        return $request->is('api/*') ? response()->json($datos) : view('inventario.compras', $datos);
    }

    public function proveedor(Request $request, ?int $id = null): JsonResponse|RedirectResponse
    {
        $actor = $request->attributes->get('personal_actual');
        $sede = $request->integer('sede_id');
        $scope = ['organizacion_id' => $actor->organizacion_id, 'sede_id' => $sede];
        abort_unless($sede && $actor->cubrePermiso('inventario.ingresar', $sede) && DB::table('sedes')->where('organizacion_id', $actor->organizacion_id)->where('id', $sede)->exists(), 403);
        $datos = $request->validate(['nombre' => 'required|string|max:140', 'ruc' => ['nullable', 'digits:11', Rule::unique('proveedores')->where(fn ($q) => $q->where($scope))->ignore($id)],
            'telefono' => 'nullable|string|max:30', 'direccion' => 'nullable|string|max:200', 'activo' => 'sometimes|boolean']);
        $fila = DB::transaction(function () use ($scope, $actor, $sede, $id, $datos) {
            $query = DB::table('proveedores')->where($scope);
            if ($id) {
                $query->where('id', $id)->lockForUpdate()->firstOrFail();
                (clone $query)->update($datos);
            } else {
                $id = DB::table('proveedores')->insertGetId($scope + $datos);
            }
            BitacoraService::evento($actor, $sede, 'inventario.proveedor', 'proveedores', $id);

            return $query->find($id);
        });

        return $request->is('api/*') ? response()->json($fila, $id ? 200 : 201) : back()->with('exito', 'Proveedor guardado.');
    }

    public function store(Request $request, CompraService $compras): JsonResponse|RedirectResponse
    {
        if (! $request->is('api/*') && $request->has('items.0.costo')) {
            $request->validate(['items' => 'required|array|max:100', 'items.*.costo' => 'required|numeric|decimal:0,2|min:0.01|max:9999999.99', 'items.*.inicial' => 'nullable|numeric|decimal:0,2|min:0|max:9999999.99']);
            $items = $request->input('items');
            foreach ($items as &$item) {
                $item['costo_unitario_centimos'] = (int) round($item['costo'] * 100);
                $item['costo_inicial_centimos'] = isset($item['inicial']) ? (int) round($item['inicial'] * 100) : null;
            }
            $request->merge(['items' => $items]);
        }
        $datos = $request->validate(['sede_id' => 'required|integer', 'almacen_id' => 'required|integer', 'proveedor_id' => 'nullable|integer|min:1',
            'referencia' => 'nullable|string|max:100', 'clave_solicitud' => 'required|string|max:120',
            'items' => 'required|array|list|min:1|max:100', 'items.*.producto_id' => 'required|integer|distinct',
            'items.*.cantidad' => 'required|integer|between:1,1000000', 'items.*.costo_unitario_centimos' => 'required|integer|between:1,999999999',
            'items.*.costo_inicial_centimos' => 'nullable|integer|between:0,999999999']);
        [$compra,$nueva] = $compras->registrar($request->attributes->get('personal_actual'), $datos);

        return $request->is('api/*') ? response()->json($compra, $nueva ? 201 : 200) : back()->with('exito', 'Compra #'.$compra->id.' registrada en inventario.');
    }
}
