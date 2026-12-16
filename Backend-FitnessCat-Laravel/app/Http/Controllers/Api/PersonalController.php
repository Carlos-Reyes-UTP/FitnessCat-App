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
use Illuminate\Validation\Rules\Password;

class PersonalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $query = Personal::with(['usuario', 'sedes'])
            ->where('organizacion_id', $organizacionId);

        if (! $personalActual->tieneAccesoATodasLasSedes()) {
            $sedesPermitidas = $personalActual->sedeIdsPermitidas();
            $query->whereHas('sedes', static fn ($q) => $q->whereIn('sedes.id', $sedesPermitidas));
        }

        $personal = $query->orderBy('id')->paginate($this->limitePorPagina($request));

        return response()->json($personal);
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255'],
            'contrasena' => ['nullable', 'string', 'max:128', Password::defaults()],
            'rol' => ['required', Rule::in(Personal::ROLES)],
            'sede_ids' => ['required_unless:rol,propietario', 'nullable', 'array'],
            'sede_ids.*' => [
                'integer',
                Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId),
            ],
        ]);

        if (! $this->puedeGestionarRol($personalActual, $data['rol'])) {
            return response()->json([
                'message' => 'No tienes permisos para asignar este rol.',
            ], 403);
        }

        $sedeIds = $data['sede_ids'] ?? [];
        if ($data['rol'] !== 'propietario' && $sedeIds === []) {
            return response()->json([
                'message' => 'Debes asignar al menos una sede para este rol.',
            ], 422);
        }

        foreach ($sedeIds as $sedeId) {
            $this->autorizarSede($request, (int) $sedeId);
        }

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

        $personal = DB::transaction(function () use ($data, $organizacionId, $usuarioExistente, $sedeIds) {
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

            $this->sincronizarSedes($personal, $organizacionId, $sedeIds);

            return $personal->load(['usuario', 'sedes']);
        });

        return response()->json($personal, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $personal = Personal::with('sedes')->where('organizacion_id', $organizacionId)->findOrFail($id);

        if (! $this->puedeGestionarRol($personalActual, $personal->rol)) {
            return response()->json([
                'message' => 'No tienes permisos para modificar a este miembro del personal.',
            ], 403);
        }

        if (! $this->puedeGestionarSedesDePersonal($personalActual, $personal)) {
            return response()->json([
                'message' => 'No tienes acceso a las sedes asignadas a este miembro del personal.',
            ], 403);
        }

        $data = $request->validate([
            'rol' => ['sometimes', 'required', Rule::in(Personal::ROLES)],
            'sede_ids' => ['sometimes', 'nullable', 'array'],
            'sede_ids.*' => [
                'integer',
                Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId),
            ],
        ]);

        if (isset($data['rol']) && ! $this->puedeGestionarRol($personalActual, $data['rol'])) {
            return response()->json([
                'message' => 'No tienes permisos para asignar este rol.',
            ], 403);
        }

        $rolFinal = $data['rol'] ?? $personal->rol;
        if (array_key_exists('sede_ids', $data)) {
            $sedesNuevas = $data['sede_ids'] ?? [];
            if ($rolFinal !== 'propietario' && $sedesNuevas === []) {
                return response()->json([
                    'message' => 'Debes asignar al menos una sede para este rol.',
                ], 422);
            }

            foreach ($sedesNuevas as $sedeId) {
                $this->autorizarSede($request, (int) $sedeId);
            }
        }

        DB::transaction(function () use ($personal, $data, $organizacionId) {
            if (isset($data['rol'])) {
                $personal->update(['rol' => $data['rol']]);
            }

            if (array_key_exists('sede_ids', $data)) {
                $this->sincronizarSedes($personal, $organizacionId, $data['sede_ids'] ?? []);
            }
        });

        return response()->json($personal->fresh(['usuario', 'sedes']));
    }

    public function cambiarEstado(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $personal = Personal::with('sedes')->where('organizacion_id', $organizacionId)->findOrFail($id);

        if (! $this->puedeGestionarRol($personalActual, $personal->rol)) {
            return response()->json([
                'message' => 'No tienes permisos para cambiar el estado de este miembro del personal.',
            ], 403);
        }

        if (! $this->puedeGestionarSedesDePersonal($personalActual, $personal)) {
            return response()->json([
                'message' => 'No tienes acceso a las sedes asignadas a este miembro del personal.',
            ], 403);
        }

        $data = $request->validate([
            'activo' => ['required', 'boolean'],
        ]);

        if (! $data['activo'] && $personal->id === $personalActual->id) {
            return response()->json([
                'message' => 'No puedes desactivar tu propio registro de personal.',
            ], 422);
        }

        DB::transaction(function () use ($personal, $data): void {
            $personal->update([
                'desactivado_en' => $data['activo'] ? null : now(),
            ]);

            // Si el usuario queda sin organizaciones activas, revoca todos sus tokens Sanctum.
            if (! $data['activo'] && $personal->usuario && $personal->usuario->personalActivo()->doesntExist()) {
                $personal->usuario->tokens()->delete();
            }
        });

        return response()->json($personal->fresh(['usuario', 'sedes']));
    }

    private function puedeGestionarRol(Personal $actor, string $rolObjetivo): bool
    {
        // Jerarquía del gimnasio: propietario > administrador > operador.
        // El propietario gestiona cualquier rol; el administrador solo gestiona operadores.
        if ($actor->rol === 'propietario') {
            return true;
        }

        return $actor->rol === 'administrador' && $rolObjetivo === 'operador';
    }

    private function puedeGestionarSedesDePersonal(Personal $actor, Personal $objetivo): bool
    {
        if ($actor->tieneAccesoATodasLasSedes()) {
            return true;
        }

        foreach ($objetivo->sedeIdsPermitidas() as $sedeId) {
            if (! $actor->tieneAccesoASede($sedeId)) {
                return false;
            }
        }

        return true;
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
