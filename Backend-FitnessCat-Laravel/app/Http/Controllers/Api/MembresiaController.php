<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegistrarMembresiaRequest;
use App\Modules\Membresias\Models\Membresia;
use App\Modules\Membresias\Services\MembresiaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MembresiaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['membresias.renovar', 'membresias.cobrar', 'socios.asignados']);

        $query = Membresia::conSaldo()->with(MembresiaService::RELACIONES)->withCount('entradas')
            ->where('organizacion_id', $organizacionId);

        if ($request->filled('socio_id')) {
            $query->where('socio_id', $request->integer('socio_id'));
        }

        $this->aplicarFiltroSedesPermitidas($request, $query);
        $actor = $request->attributes->get('personal_actual');
        $alcances = array_map(fn ($permiso) => $actor->sedeIdsConPermiso($permiso), ['membresias.renovar', 'membresias.cobrar', 'socios.asignados']);
        if (! in_array(null, $alcances, true)) {
            $query->whereIn('sede_id', array_merge(...$alcances));
        }

        if ($request->boolean('activas', false)) {
            $hoy = $this->hoyLima();
            $query->whereNull('cancelado_en')
                ->where('fecha_inicio', '<=', $hoy)
                ->where('fin_exclusivo', '>', $hoy)->sinPausa($hoy);
        }

        $pagina = $query->orderByDesc('id')->paginate($this->limitePorPagina($request));
        $pagina->getCollection()->each->append('vigencia');

        return response()->json($pagina);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $membresia = Membresia::conSaldo()->with(MembresiaService::RELACIONES)->withCount('entradas')
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        $this->autorizarAlgunPermiso($request, ['membresias.renovar', 'membresias.cobrar', 'socios.asignados'], (int) $membresia->sede_id);

        return response()->json($membresia->append('vigencia'));
    }

    public function store(RegistrarMembresiaRequest $request, MembresiaService $servicio): JsonResponse
    {
        [$m,$nueva] = $servicio->registrar($request->attributes->get('personal_actual'), $request->validated());

        return response()->json($m->append('vigencia'), $nueva ? 201 : 200);
    }

    public function cancelar(Request $request, MembresiaService $servicio, int $id): JsonResponse
    {
        $m = $servicio->cancelar($request->attributes->get('personal_actual'), $id);

        return response()->json($m->append('vigencia'));
    }

    public function pausar(Request $request, MembresiaService $servicio, int $id): JsonResponse
    {
        $datos = $request->validate(['dias' => ['required', 'integer', 'min:1', 'max:3650'], 'motivo' => ['required', 'string', 'max:255']]);
        $m = $servicio->pausar($request->attributes->get('personal_actual'), $id, $datos);

        return response()->json($m->append('vigencia'), 201);
    }
}
