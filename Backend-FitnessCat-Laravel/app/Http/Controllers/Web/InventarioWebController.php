<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventario\RegistrarMovimientoRequest;
use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Categoria;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Inventario\Services\InventarioService;
use App\Modules\Personal\Models\Personal;
use App\Support\Idempotencia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use InvalidArgumentException;

class InventarioWebController extends Controller
{
    public function __construct(private readonly InventarioService $inventarioService) {}

    public function index(Request $request): View|Response
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarAlgunPermiso($request, ['inventario.ver', 'inventario.ingresar']);

        $incluyeBajoInventario = $this->planTieneFuncion($request, 'bajo_inventario');
        if ($request->boolean('bajo_minimo', false) && ! $incluyeBajoInventario) {
            return response()->view('errors.plan-requerido', [
                'mensaje' => 'Las alertas de stock mínimo requieren el plan Plus o Profesional.',
                'funcion' => 'bajo_inventario',
            ], 403);
        }

        $sedeId = $request->filled('sede_id') ? $request->integer('sede_id') : null;
        if ($sedeId !== null) {
            $this->autorizarSede($request, $sedeId);
        }

        $sedesPermitidas = $personalActual->tieneAccesoATodasLasSedes()
            ? null
            : $personalActual->sedeIdsPermitidas();

        $filtros = [
            'q' => trim($request->string('q')->toString()),
            'almacen_id' => $request->filled('almacen_id') ? $request->integer('almacen_id') : '',
            'categoria_id' => $request->filled('categoria_id') ? $request->integer('categoria_id') : '',
            'bajo_minimo' => $request->boolean('bajo_minimo', false),
            'sede_id' => $sedeId ?? '',
        ];

        $almacenes = Almacen::with('sede')
            ->where('organizacion_id', $organizacionId)
            ->when($sedesPermitidas !== null, static fn ($q) => $q->whereIn('sede_id', $sedesPermitidas))
            ->orderBy('sede_id')
            ->orderByDesc('es_principal')
            ->orderBy('nombre')
            ->get();

        $almacenesIngreso = $almacenes
            ->filter(static fn (Almacen $almacen): bool => $personalActual->tienePermiso('inventario.ingresar', (int) $almacen->sede_id))
            ->values();

        return view('inventario.index', [
            'existencias' => $this->inventarioService->listarExistencias($organizacionId, $sedesPermitidas, $filtros, 20),
            'resumen' => $this->inventarioService->resumenExistencias($organizacionId, $sedesPermitidas, $incluyeBajoInventario),
            'almacenes' => $almacenes,
            'almacenesIngreso' => $almacenesIngreso,
            'categorias' => Categoria::where('organizacion_id', $organizacionId)->orderBy('nombre')->get(),
            'productoSeleccionado' => Producto::where('organizacion_id', $organizacionId)->whereNull('retirado_en')->find((int) $request->old('producto_id')),
            'incluyeBajoInventario' => $incluyeBajoInventario,
            'filtros' => $filtros,
        ]);
    }

    public function movimientos(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarAlgunPermiso($request, ['inventario.ver', 'inventario.ingresar']);

        $sedeId = $request->filled('sede_id') ? $request->integer('sede_id') : null;
        if ($sedeId !== null) {
            $this->autorizarSede($request, $sedeId);
        }

        $sedesPermitidas = $personalActual->tieneAccesoATodasLasSedes()
            ? null
            : $personalActual->sedeIdsPermitidas();

        $filtros = [
            'tipo' => $request->string('tipo')->toString(),
            'producto_id' => $request->filled('producto_id') ? $request->integer('producto_id') : '',
            'almacen_id' => $request->filled('almacen_id') ? $request->integer('almacen_id') : '',
            'desde' => $request->string('desde')->toString(),
            'hasta' => $request->string('hasta')->toString(),
            'sede_id' => $sedeId ?? '',
        ];

        $almacenes = Almacen::with('sede')
            ->where('organizacion_id', $organizacionId)
            ->when($sedesPermitidas !== null, static fn ($q) => $q->whereIn('sede_id', $sedesPermitidas))
            ->orderBy('sede_id')
            ->orderByDesc('es_principal')
            ->orderBy('nombre')
            ->get();

        return view('inventario.movimientos', [
            'movimientos' => $this->inventarioService->listarMovimientos($organizacionId, $sedesPermitidas, $filtros, 20),
            'almacenes' => $almacenes,
            'productoSeleccionado' => Producto::where('organizacion_id', $organizacionId)->find($request->integer('producto_id')),
            'filtros' => $filtros,
        ]);
    }

    public function crearMovimiento(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarPermiso($request, 'inventario.ingresar');

        $almacenes = Almacen::with('sede')
            ->where('organizacion_id', $organizacionId)
            ->orderBy('sede_id')
            ->orderByDesc('es_principal')
            ->orderBy('nombre')
            ->get()
            ->filter(static fn (Almacen $almacen): bool => $personalActual->tienePermiso('inventario.ingresar', (int) $almacen->sede_id))
            ->values();

        if ($almacenes->isEmpty()) {
            abort(403, 'No tienes permisos para ingresar inventario en ninguna sede.');
        }

        $productoSeleccionado = Producto::where('organizacion_id', $organizacionId)->whereNull('retirado_en')
            ->find((int) $request->old('producto_id', $request->integer('producto_id')));

        $tipoPre = $request->string('tipo')->toString();
        if (! in_array($tipoPre, MovimientoInventario::TIPOS_MANUALES, true)) {
            $tipoPre = 'ingreso';
        }

        return view('inventario.crear-movimiento', [
            'almacenes' => $almacenes,
            'productoSeleccionado' => $productoSeleccionado,
            'hayProductos' => Producto::where('organizacion_id', $organizacionId)->whereNull('retirado_en')->exists(),
            'preseleccion' => [
                'producto_id' => $request->filled('producto_id') ? $request->integer('producto_id') : '',
                'almacen_id' => $request->filled('almacen_id') ? $request->integer('almacen_id') : '',
                'tipo' => $tipoPre,
            ],
        ]);
    }

    public function guardarMovimiento(RegistrarMovimientoRequest $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $data = $request->validated();
        $volver = trim((string) ($data['volver'] ?? ''));
        unset($data['volver']);

        if (! empty($data['almacen_id'])) {
            $almacen = Almacen::where('organizacion_id', $organizacionId)->findOrFail((int) $data['almacen_id']);
            $data['sede_id'] = (int) $almacen->sede_id;
        }

        $this->autorizarPermiso($request, 'inventario.ingresar', (int) $data['sede_id']);

        try {
            app(Idempotencia::class)->ejecutar($organizacionId, (int) $personalActual->id, 'movimiento', $data, function (string $claveSolicitud) use ($organizacionId, $personalActual, $data): int {
                $resultado = $this->inventarioService->registrarMovimientoManual($organizacionId, $personalActual, array_replace($data, ['clave_solicitud' => $claveSolicitud]));

                return (int) $resultado['movimiento']->id;
            });
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return ($volver === 'productos' ? redirect()->route('productos.index') : redirect()->route('inventario.index'))
            ->with('exito', 'Movimiento registrado y existencias actualizadas.');
    }
}
