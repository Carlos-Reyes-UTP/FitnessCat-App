<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\Plan;
use App\Modules\Socios\Models\Socio;
use App\Modules\Ventas\Models\TurnoCaja;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SocioWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['socios.registrar', 'socios.asignados']);
        $hoy = $this->hoyLima();

        $query = Socio::with(['membresias' => static function ($q): void {
            $q->conSaldo()->with(['plan', 'sedesPermitidas', 'pausas'])->orderByDesc('fin_exclusivo');
        }])->where('organizacion_id', $organizacionId);

        if ($request->filled('q')) {
            $termino = '%'.trim($request->string('q')->toString()).'%';
            $query->where(static function ($q) use ($termino): void {
                $q->where('nombre_completo', 'ilike', $termino)
                    ->orWhere('numero_socio', 'ilike', $termino)
                    ->orWhere('correo', 'ilike', $termino);
            });
        }

        $estado = $request->string('estado', 'activos')->toString();
        if ($estado === 'activos') {
            $query->whereNull('desactivado_en');
        } elseif ($estado === 'inactivos') {
            $query->whereNotNull('desactivado_en');
        }

        $vigencia = $request->string('vigencia', 'todos')->toString();
        if ($vigencia === 'vigente') {
            $query->whereHas('membresias', static function ($m) use ($hoy): void {
                $m->whereNull('cancelado_en')->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy)->sinPausa($hoy);
            });
        } elseif ($vigencia === 'sin_membresia') {
            $query->whereDoesntHave('membresias', static function ($m) use ($hoy): void {
                $m->whereNull('cancelado_en')->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy)->sinPausa($hoy);
            });
        }

        $turnosAbiertos = TurnoCaja::with('puntoVenta')
            ->where('organizacion_id', $organizacionId)
            ->whereNull('cerrado_en')
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->get();

        return view('socios.index', [
            'socios' => $query->orderByDesc('id')->paginate(30)->withQueryString(),
            'planes' => Plan::where('organizacion_id', $organizacionId)->whereNull('retirado_en')->orderBy('id')->get(),
            'sedes' => $request->attributes->get('sedes_disponibles', collect()),
            'sedeActivaId' => $request->attributes->get('sede_activa_id'),
            'turnosAbiertos' => $turnosAbiertos,
            'hoy' => $hoy,
            'filtros' => [
                'q' => $request->string('q')->toString(),
                'estado' => $estado,
                'vigencia' => $vigencia,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'socios.registrar');

        $data = $request->validate([
            'numero_socio' => [
                'required',
                'string',
                'max:50',
                Rule::unique('socios', 'numero_socio')->where('organizacion_id', $organizacionId),
            ],
            'nombre_completo' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:50'],
            'correo' => ['nullable', 'email', 'max:255'],
            'fecha_alta' => ['nullable', 'date'],
        ]);

        $socio = Socio::create([
            'organizacion_id' => $organizacionId,
            'numero_socio' => trim($data['numero_socio']),
            'nombre_completo' => trim($data['nombre_completo']),
            'telefono' => isset($data['telefono']) && trim($data['telefono']) !== '' ? trim($data['telefono']) : null,
            'correo' => isset($data['correo']) && trim($data['correo']) !== '' ? trim($data['correo']) : null,
            'fecha_alta' => ! empty($data['fecha_alta']) ? $data['fecha_alta'] : $this->hoyLima(),
        ]);

        return redirect()->route('socios.show', $socio->id)->with('exito', 'Socio registrado correctamente.');
    }

    public function buscar(Request $request): JsonResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['socios.registrar', 'socios.asignados']);

        $termino = trim($request->string('q')->toString());

        if (mb_strlen($termino) < 2) {
            return response()->json([]);
        }

        $like = '%'.$termino.'%';

        $socios = Socio::where('organizacion_id', $organizacionId)
            ->where(static function ($q) use ($like): void {
                $q->where('nombre_completo', 'ilike', $like)
                    ->orWhere('numero_socio', 'ilike', $like)
                    ->orWhere('correo', 'ilike', $like);
            })
            ->orderBy('nombre_completo')
            ->limit(5)
            ->get(['id', 'nombre_completo', 'numero_socio']);

        return response()->json($socios->map(static fn (Socio $socio): array => [
            'id' => $socio->id,
            'nombre' => $socio->nombre_completo,
            'numero' => $socio->numero_socio,
            'url' => route('socios.show', $socio->id),
        ])->all());
    }

    public function show(Request $request, int $id): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['socios.registrar', 'socios.asignados']);
        $hoy = $this->hoyLima();

        $socio = Socio::with([
            'membresias' => static fn ($q) => $q->conSaldo()->with(['plan', 'sede', 'sedesPermitidas', 'pausas'])->orderByDesc('id'),
            'registrosAcceso' => static fn ($q) => $q->with(['sede', 'membresia.plan'])->orderByDesc('ocurrido_en')->limit(20),
        ])->where('organizacion_id', $organizacionId)->findOrFail($id);

        $membresiaVigente = $socio->membresias->first(static function ($m) use ($hoy): bool {
            return $m->cancelado_en === null && $m->fecha_inicio->toDateString() <= $hoy && $m->fin_exclusivo->toDateString() > $hoy && ! $m->pausada($hoy);
        });

        $turnosAbiertos = TurnoCaja::with('puntoVenta')
            ->where('organizacion_id', $organizacionId)
            ->whereNull('cerrado_en')
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->get();

        return view('socios.show', [
            'socio' => $socio,
            'avisos' => DB::table('avisos_socios')->where('organizacion_id', $organizacionId)
                ->where('socio_id', $id)->orderByDesc('actualizado_en')->orderByDesc('id')->limit(20)
                ->get(['tipo', 'estado', 'intentos', 'actualizado_en', 'simulacion']),
            'membresiaVigente' => $membresiaVigente,
            'planes' => Plan::where('organizacion_id', $organizacionId)->whereNull('retirado_en')->orderBy('id')->get(),
            'sedes' => $request->attributes->get('sedes_disponibles', collect()),
            'sedeActivaId' => $request->attributes->get('sede_activa_id'),
            'turnosAbiertos' => $turnosAbiertos,
            'hoy' => $hoy,
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'socios.registrar');
        $socio = Socio::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'numero_socio' => [
                'required',
                'string',
                'max:50',
                Rule::unique('socios', 'numero_socio')
                    ->where('organizacion_id', $organizacionId)
                    ->ignore($socio->id),
            ],
            'nombre_completo' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:50'],
            'correo' => ['nullable', 'email', 'max:255'],
        ]);

        $socio->update([
            'numero_socio' => trim($data['numero_socio']),
            'nombre_completo' => trim($data['nombre_completo']),
            'telefono' => isset($data['telefono']) && trim($data['telefono']) !== '' ? trim($data['telefono']) : null,
            'correo' => isset($data['correo']) && trim($data['correo']) !== '' ? trim($data['correo']) : null,
        ]);

        return back()->with('exito', 'Datos del socio actualizados.');
    }

    public function cambiarEstado(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'socios.registrar');
        $socio = Socio::where('organizacion_id', $organizacionId)->findOrFail($id);

        $activar = $socio->desactivado_en !== null;
        $socio->update([
            'desactivado_en' => $activar ? null : now(),
        ]);

        return back()->with('exito', $activar ? 'Socio reactivado.' : 'Socio desactivado.');
    }

    public function qr(Request $request, int $id): Response
    {
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['socios.registrar', 'socios.asignados']);
        $socio = Socio::where('organizacion_id', $organizacionId)->findOrFail($id);

        $contenido = sprintf('FITNESSCAT:SOCIO:%d:%s', $organizacionId, $socio->numero_socio);

        $builder = new Builder(
            writer: new PngWriter,
            data: $contenido,
            size: 320,
            margin: 12,
        );
        $result = $builder->build();

        $headers = ['Content-Type' => $result->getMimeType()];
        if ($request->boolean('descargar')) {
            $headers['Content-Disposition'] = 'attachment; filename="carnet-qr-'.$socio->numero_socio.'.png"';
        }

        return response($result->getString(), 200, $headers);
    }
}
