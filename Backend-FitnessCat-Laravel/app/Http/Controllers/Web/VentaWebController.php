<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\Venta;
use App\Modules\Ventas\Services\VentaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class VentaWebController extends Controller
{
    public function __construct(private VentaService $servicio) {}

    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['ventas.crear', 'ventas.cobrar', 'ingresos.ver']);

        $query = Venta::with(['sede', 'puntoVenta', 'socio', 'pagos.devoluciones', 'detalles'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        $ticket = strtoupper(trim($request->string('ticket')->toString()));
        if ($ticket !== '') {
            $query->porTicket($ticket);
        }

        $estado = $request->string('estado', 'todas')->toString();
        if ($estado === 'activas') {
            $query->whereNull('anulado_en');
        } elseif ($estado === 'anuladas') {
            $query->whereNotNull('anulado_en');
        }

        if ($request->filled('fecha')) {
            $query->whereDate('vendido_en', $request->string('fecha')->toString());
        }

        return view('ventas.index', [
            'ventas' => $query->orderByDesc('vendido_en')->paginate(20)->withQueryString(),
            'filtros' => [
                'estado' => $estado,
                'ticket' => $ticket,
                'fecha' => $request->string('fecha')->toString(),
            ],
        ]);
    }

    private function ventaAutorizada(Request $request, int $id): Venta
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');

        $venta = Venta::with(['sede', 'puntoVenta.area', 'turnoCaja', 'socio', 'personal.usuario', 'anuladoPor.usuario', 'detalles.producto', 'pagos.devoluciones'])
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        $this->autorizarAlgunPermiso($request, ['ventas.crear', 'ventas.cobrar', 'ingresos.ver'], (int) $venta->sede_id, (int) $venta->puntoVenta->area_id);

        return $venta;
    }

    public function show(Request $request, int $id): View
    {
        return view('ventas.show', ['venta' => $this->ventaAutorizada($request, $id)]);
    }

    public function ticket(Request $request, int $id): Response
    {
        $venta = $this->ventaAutorizada($request, $id);

        return response()->view('ventas.ticket', [
            'venta' => $venta,
            'papel' => $request->integer('papel') === 58 ? 58 : 80,
            'copia' => $request->boolean('copia'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function anular(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $venta = Venta::with('puntoVenta')
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        $this->autorizarPermiso($request, 'ventas.anular', (int) $venta->sede_id, (int) $venta->puntoVenta->area_id);

        $this->servicio->anular($personalActual, $venta);

        return back()->with('exito', "Venta #{$venta->id} anulada y stock revertido al almacén.");
    }
}
