<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Socios\Models\Socio;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class SocioController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['socios.registrar', 'socios.asignados']);

        $query = Socio::where('organizacion_id', $organizacionId);

        if ($request->filled('buscar')) {
            $termino = '%'.$request->string('buscar')->trim().'%';
            $query->where(function ($q) use ($termino) {
                $q->where('nombre_completo', 'ilike', $termino)
                    ->orWhere('numero_socio', 'ilike', $termino)
                    ->orWhere('correo', 'ilike', $termino);
            });
        }

        if ($request->has('activo')) {
            $request->boolean('activo')
                ? $query->whereNull('desactivado_en')
                : $query->whereNotNull('desactivado_en');
        }

        return response()->json($query->orderBy('id', 'desc')->paginate($this->limitePorPagina($request)));
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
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
            'nombre_completo' => $data['nombre_completo'],
            'telefono' => $data['telefono'] ?? null,
            'correo' => $data['correo'] ?? null,
            'fecha_alta' => $data['fecha_alta'] ?? $this->hoyLima(),
        ]);

        return response()->json($socio, 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['socios.registrar', 'socios.asignados']);

        $socio = Socio::with(['membresias.plan', 'membresias.sedesPermitidas'])
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        return response()->json($socio);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'socios.registrar');
        $socio = Socio::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'numero_socio' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('socios', 'numero_socio')
                    ->where('organizacion_id', $organizacionId)
                    ->ignore($socio->id),
            ],
            'nombre_completo' => ['sometimes', 'required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:50'],
            'correo' => ['nullable', 'email', 'max:255'],
        ]);

        if (isset($data['numero_socio'])) {
            $data['numero_socio'] = trim($data['numero_socio']);
        }

        $socio->update($data);

        return response()->json($socio->fresh());
    }

    public function cambiarEstado(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'socios.registrar');
        $socio = Socio::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'activo' => ['required', 'boolean'],
        ]);

        $socio->update([
            'desactivado_en' => $data['activo'] ? null : now(),
        ]);

        return response()->json($socio->fresh());
    }

    public function qr(Request $request, int $id): Response
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['socios.registrar', 'socios.asignados']);
        $socio = Socio::where('organizacion_id', $organizacionId)->findOrFail($id);

        $contenido = sprintf('FITNESSCAT:SOCIO:%d:%s', $organizacionId, $socio->numero_socio);

        $builder = new Builder(
            writer: new PngWriter,
            data: $contenido,
            size: 300,
            margin: 10,
        );

        $result = $builder->build();

        return response($result->getString(), 200, [
            'Content-Type' => $result->getMimeType(),
        ]);
    }
}
