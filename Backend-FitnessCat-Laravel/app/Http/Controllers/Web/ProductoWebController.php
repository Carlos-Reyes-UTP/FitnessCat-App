<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Categoria;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Inventario\Services\InventarioService;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\PuntoVentaProducto;
use App\Support\Idempotencia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class ProductoWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $actor */
        $actor = $request->attributes->get('personal_actual');
        $incluyeInventario = $this->planTieneFuncion($request, 'inventario');
        $incluyeBajoInventario = $this->planTieneFuncion($request, 'bajo_inventario');
        $sedesPermitidas = $actor->tieneAccesoATodasLasSedes() ? null : $actor->sedeIdsPermitidas();

        $almacenes = Almacen::with('sede')
            ->where('organizacion_id', $organizacionId)
            ->when($sedesPermitidas !== null, static fn ($q) => $q->whereIn('sede_id', $sedesPermitidas))
            ->orderBy('sede_id')
            ->orderByDesc('es_principal')
            ->orderBy('nombre')
            ->get();

        $almacenesIngreso = $almacenes
            ->filter(static fn (Almacen $almacen): bool => $actor->tienePermiso('inventario.ingresar', (int) $almacen->sede_id))
            ->values();
        $puedeIngresarStock = $incluyeInventario && $almacenesIngreso->isNotEmpty();

        $sedeSql = '';
        if ($sedesPermitidas === []) {
            $sedeSql = ' AND 1 = 0';
        } elseif ($sedesPermitidas !== null) {
            $sedeSql = ' AND e.sede_id IN ('.implode(',', array_map('intval', $sedesPermitidas)).')';
        }

        $stockSql = "COALESCE((SELECT SUM(e.cantidad) FROM existencias e WHERE e.producto_id = productos.id AND e.organizacion_id = productos.organizacion_id{$sedeSql}), 0)";
        $minimoSql = "COALESCE((SELECT SUM(e.minimo) FROM existencias e WHERE e.producto_id = productos.id AND e.organizacion_id = productos.organizacion_id{$sedeSql}), 0)";

        $query = Producto::with('categoria')
            ->where('organizacion_id', $organizacionId)
            ->select('productos.*')
            ->selectRaw("{$stockSql} as stock_total")
            ->selectRaw("{$minimoSql} as minimo_total");

        if ($request->filled('categoria_id')) {
            $query->where('categoria_id', $request->integer('categoria_id'));
        }

        if ($request->filled('q')) {
            $termino = '%'.trim($request->string('q')->toString()).'%';
            $query->where(static function ($q) use ($termino): void {
                $q->where('nombre', 'ilike', $termino)->orWhere('sku', 'ilike', $termino);
            });
        }

        $baseConteo = clone $query;
        $conteos = [
            'activos' => (clone $baseConteo)->whereNull('retirado_en')->count(),
            'bajo' => $incluyeInventario
                ? (clone $baseConteo)->whereNull('retirado_en')->whereRaw("{$stockSql} > 0 AND {$minimoSql} > 0 AND {$stockSql} <= {$minimoSql}")->count()
                : 0,
            'agotado' => $incluyeInventario
                ? (clone $baseConteo)->whereNull('retirado_en')->whereRaw("{$stockSql} <= 0")->count()
                : 0,
            'retirados' => (clone $baseConteo)->whereNotNull('retirado_en')->count(),
        ];

        $estado = $request->string('estado', 'activos')->toString();
        if ($estado === 'activos') {
            $query->whereNull('retirado_en');
        } elseif ($estado === 'bajo' && $incluyeInventario) {
            $query->whereNull('retirado_en')->whereRaw("{$stockSql} > 0 AND {$minimoSql} > 0 AND {$stockSql} <= {$minimoSql}");
        } elseif ($estado === 'agotado' && $incluyeInventario) {
            $query->whereNull('retirado_en')->whereRaw("{$stockSql} <= 0");
        } elseif ($estado === 'retirados') {
            $query->whereNotNull('retirado_en');
        }

        return view('productos.index', [
            'productos' => $query->orderBy('nombre')->paginate(24)->withQueryString(),
            'categorias' => Categoria::withCount('productos')->where('organizacion_id', $organizacionId)->orderBy('nombre')->get(),
            'almacenes' => $almacenes,
            'almacenesIngreso' => $almacenesIngreso,
            'puedeIngresarStock' => $puedeIngresarStock,
            'incluyeInventario' => $incluyeInventario,
            'incluyeBajoInventario' => $incluyeBajoInventario,
            'conteos' => $conteos,
            'moneda' => $actor->organizacion?->moneda ?? 'PEN',
            'filtros' => [
                'q' => $request->string('q')->toString(),
                'categoria_id' => $request->integer('categoria_id') ?: '',
                'estado' => $estado,
            ],
        ]);
    }

    public function store(Request $request, InventarioService $inventarioService): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $actor */
        $actor = $request->attributes->get('personal_actual');
        $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'inventario.ingresar']);

        $claveSolicitud = trim((string) $request->input('clave_solicitud', ''));
        $productoPrevioId = null;
        if ($claveSolicitud !== '') {
            $productoPrevioId = DB::table('solicitudes_idempotentes')
                ->where('organizacion_id', $organizacionId)
                ->where('operacion', 'producto.alta')
                ->where('clave', $claveSolicitud)
                ->value('resultado_id');
        }

        $skuRule = Rule::unique('productos', 'sku')->where('organizacion_id', $organizacionId);
        if ($productoPrevioId !== null) {
            $skuRule->ignore((int) $productoPrevioId);
        }

        $data = $request->validate([
            'sku' => ['required', 'string', 'max:80', $skuRule],
            'nombre' => ['required', 'string', 'max:255'],
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias', 'id')->where('organizacion_id', $organizacionId)],
            'precio' => ['required', 'numeric', 'min:0', 'max:999999'],
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
            'stock_inicial' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'costo_unitario' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'minimo' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'almacen_id' => ['nullable', 'integer', Rule::exists('almacenes', 'id')->where('organizacion_id', $organizacionId)],
        ]);

        $stockInicial = (int) ($data['stock_inicial'] ?? 0);
        $almacen = null;
        if ($stockInicial > 0) {
            $this->autorizarFuncionPlan($request, 'inventario');
            $almacen = ! empty($data['almacen_id'])
                ? Almacen::where('organizacion_id', $organizacionId)->findOrFail((int) $data['almacen_id'])
                : Almacen::where('organizacion_id', $organizacionId)
                    ->orderByRaw('CASE WHEN sede_id = ? THEN 0 ELSE 1 END', [(int) ($request->attributes->get('sede_activa_id') ?? 0)])
                    ->orderByDesc('es_principal')
                    ->orderBy('id')
                    ->first();

            if (! $almacen) {
                throw ValidationException::withMessages(['almacen_id' => 'Selecciona un almacén para registrar stock inicial.']);
            }

            $this->autorizarPermiso($request, 'inventario.ingresar', (int) $almacen->sede_id);
        }

        $skuNormalizado = strtoupper(trim($data['sku']));
        $nombreNormalizado = trim($data['nombre']);
        $categoriaId = ! empty($data['categoria_id']) ? (int) $data['categoria_id'] : null;
        $precioCentimos = (int) round(((float) $data['precio']) * 100);
        $costoUnitarioCentimos = isset($data['costo_unitario']) && $data['costo_unitario'] !== '' && $data['costo_unitario'] !== null
            ? (int) round(((float) $data['costo_unitario']) * 100)
            : null;
        $minimo = (int) ($data['minimo'] ?? 0);
        $claveBase = $claveSolicitud !== '' ? $claveSolicitud : Str::uuid()->toString();

        $payloadIdempotencia = [
            'clave_solicitud' => $claveBase,
            'sku' => $skuNormalizado,
            'nombre' => $nombreNormalizado,
            'categoria_id' => $categoriaId,
            'precio_centimos' => $precioCentimos,
            'stock_inicial' => $stockInicial,
            'costo_unitario_centimos' => $costoUnitarioCentimos,
            'minimo' => $minimo,
            'almacen_id' => $almacen?->id,
        ];

        try {
            app(Idempotencia::class)->ejecutarConEstado(
                $organizacionId,
                (int) $actor->id,
                'producto.alta',
                $payloadIdempotencia,
                static function (string $clave) use (
                    $organizacionId,
                    $actor,
                    $inventarioService,
                    $skuNormalizado,
                    $nombreNormalizado,
                    $categoriaId,
                    $precioCentimos,
                    $stockInicial,
                    $costoUnitarioCentimos,
                    $minimo,
                    $almacen,
                ): int {
                    $producto = Producto::create([
                        'organizacion_id' => $organizacionId,
                        'sku' => $skuNormalizado,
                        'nombre' => $nombreNormalizado,
                        'categoria_id' => $categoriaId,
                        'precio_centimos' => $precioCentimos,
                    ]);

                    $puntosVenta = PuntoVenta::where('organizacion_id', $organizacionId)
                        ->where('activo', true)
                        ->where('vende_productos', true)
                        ->get();

                    foreach ($puntosVenta as $pv) {
                        PuntoVentaProducto::firstOrCreate([
                            'organizacion_id' => $organizacionId,
                            'sede_id' => $pv->sede_id,
                            'punto_venta_id' => $pv->id,
                            'producto_id' => $producto->id,
                        ]);
                    }

                    if ($stockInicial > 0 && $almacen !== null) {
                        $claveStock = strlen($clave) <= 112
                            ? $clave.':stock'
                            : substr(hash('sha256', $clave), 0, 32).':stock';

                        $resultado = $inventarioService->registrarMovimientoManual($organizacionId, $actor, [
                            'sede_id' => (int) $almacen->sede_id,
                            'almacen_id' => (int) $almacen->id,
                            'producto_id' => (int) $producto->id,
                            'tipo' => 'apertura',
                            'variacion' => $stockInicial,
                            'minimo' => $minimo,
                            'nota' => 'Stock inicial al crear producto',
                            'clave_solicitud' => $claveStock,
                        ]);

                        if ($costoUnitarioCentimos !== null && ! empty($resultado['existencia'])) {
                            DB::table('existencias')
                                ->where('id', (int) $resultado['existencia']->id)
                                ->update(['costo_promedio_centimos' => $costoUnitarioCentimos]);
                        }
                    }

                    return (int) $producto->id;
                }
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('productos.index')
            ->with('exito', $stockInicial > 0 ? 'Producto registrado con stock inicial.' : 'Producto registrado correctamente.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'inventario.ingresar']);

        $producto = Producto::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'sku' => [
                'required',
                'string',
                'max:80',
                Rule::unique('productos', 'sku')->where('organizacion_id', $organizacionId)->ignore($producto->id),
            ],
            'nombre' => ['required', 'string', 'max:255'],
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias', 'id')->where('organizacion_id', $organizacionId)],
            'precio' => ['required', 'numeric', 'min:0', 'max:999999'],
        ]);

        $producto->update([
            'sku' => strtoupper(trim($data['sku'])),
            'nombre' => trim($data['nombre']),
            'categoria_id' => ! empty($data['categoria_id']) ? $data['categoria_id'] : null,
            'precio_centimos' => (int) round(((float) $data['precio']) * 100),
        ]);

        return back()->with('exito', 'Producto actualizado.');
    }

    public function cambiarEstado(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'inventario.ingresar']);

        $producto = Producto::where('organizacion_id', $organizacionId)->findOrFail($id);
        $reactivar = $producto->retirado_en !== null;

        $producto->update(['retirado_en' => $reactivar ? null : now()]);

        return back()->with('exito', $reactivar ? 'Producto reactivado.' : 'Producto retirado del catálogo.');
    }
}
