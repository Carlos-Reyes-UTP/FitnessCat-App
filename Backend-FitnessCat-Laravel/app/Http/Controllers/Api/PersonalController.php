<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Personal;
use App\Models\PersonalSede;
use App\Models\Sede;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PersonalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $personal = Personal::with(['usuario', 'sedes'])
            ->where('organizacion_id', $organizacionId)
            ->orderBy('id')
            ->get();

        return response()->json($personal);
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255'],
            'contrasena' => ['nullable', 'string', 'min:8'],
            'rol' => ['required', Rule::in(Personal::ROLES)],
            'sede_ids' => ['required', 'array', 'min:1'],
            'sede_ids.*' => [
                'integer',
                Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId),
            ],
        ]);

        $usuarioExistente = Usuario::where('correo', $data['correo'])->first();

        if (! $usuarioExistente && empty($data['contrasena'])) {
            return response()->json([
                'message' => 'La contraseña es obligatoria para crear un usuario nuevo.',
            ], 422);
        }

        if ($usuarioExistente && Personal::where('organizacion_id', $organizacionId)->where('usuario_id', $usuarioExistente->id)->exists()) {
            return response()->json([
                'message' => 'Este usuario ya pertenece al personal de la organización.',
            ], 422);
        }

        $personal = DB::transaction(function () use ($data, $organizacionId, $usuarioExistente) {
            $usuario = $usuarioExistente ?? Usuario::create([
                'nombre' => $data['nombre'],
                'correo' => $data['correo'],
                'contrasena' => $data['contrasena'],
            ]);

            $personal = Personal::create([
                'organizacion_id' => $organizacionId,
                'usuario_id' => $usuario->id,
                'rol' => $data['rol'],
            ]);

            $this->sincronizarSedes($personal, $organizacionId, $data['sede_ids']);

            return $personal->load(['usuario', 'sedes']);
        });

        return response()->json($personal, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $personal = Personal::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'rol' => ['sometimes', 'required', Rule::in(Personal::ROLES)],
            'sede_ids' => ['sometimes', 'required', 'array', 'min:1'],
            'sede_ids.*' => [
                'integer',
                Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId),
            ],
        ]);

        DB::transaction(function () use ($personal, $data, $organizacionId) {
            if (isset($data['rol'])) {
                $personal->update(['rol' => $data['rol']]);
            }

            if (isset($data['sede_ids'])) {
                $this->sincronizarSedes($personal, $organizacionId, $data['sede_ids']);
            }
        });

        return response()->json($personal->fresh(['usuario', 'sedes']));
    }

    public function cambiarEstado(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $personal = Personal::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'activo' => ['required', 'boolean'],
        ]);

        if (! $data['activo'] && $personal->id === $personalActual->id) {
            return response()->json([
                'message' => 'No puedes desactivar tu propio registro de personal.',
            ], 422);
        }

        $personal->update([
            'desactivado_en' => $data['activo'] ? null : now(),
        ]);

        return response()->json($personal->fresh(['usuario', 'sedes']));
    }

    private function sincronizarSedes(Personal $personal, int $organizacionId, array $sedeIds): void
    {
        $idsValidos = Sede::where('organizacion_id', $organizacionId)
            ->whereIn('id', $sedeIds)
            ->pluck('id')
            ->all();

        PersonalSede::where('organizacion_id', $organizacionId)
            ->where('personal_id', $personal->id)
            ->delete();

        foreach ($idsValidos as $sedeId) {
            PersonalSede::create([
                'organizacion_id' => $organizacionId,
                'sede_id' => $sedeId,
                'personal_id' => $personal->id,
            ]);
        }
    }
}
