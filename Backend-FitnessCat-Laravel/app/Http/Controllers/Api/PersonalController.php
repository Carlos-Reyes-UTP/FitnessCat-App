<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Organizacion\Models\Area;
use App\Modules\Auth\Models\AsignacionRol;
use App\Modules\Personal\Models\Personal;
use App\Modules\Personal\Models\PersonalSede;
use App\Modules\Auth\Models\Rol;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Auth\Models\Usuario;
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
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar']);

        $query = Personal::with(['usuario', 'sedes', 'asignacionesRoles.rol.permisos', 'asignacionesRoles.sede', 'asignacionesRoles.area'])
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
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar']);

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255'],
            'contrasena' => ['nullable', 'string', 'max:128', Password::defaults()],
            'sede_ids' => ['nullable', 'array'],
            'sede_ids.*' => ['integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'asignaciones' => ['required', 'array', 'min:1'],
            'asignaciones.*.rol_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('organizacion_id', $organizacionId)],
            'asignaciones.*.sede_id' => ['nullable', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'asignaciones.*.area_id' => ['nullable', 'integer', Rule::exists('areas', 'id')->where('organizacion_id', $organizacionId)],
        ]);

        $this->validarAsignaciones($request, $personalActual, $organizacionId, $data['asignaciones']);

        $sedeIds = $this->recolectarSedeIds($data['sede_ids'] ?? [], $data['asignaciones']);
        foreach ($sedeIds as $sedeId) {
            $this->autorizarSede($request, $sedeId);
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

        $personal = DB::transaction(function () use ($data, $organizacionId, $usuarioExistente, $sedeIds): Personal {
            $usuario = $usuarioExistente ?? Usuario::create([
                'nombre' => $data['nombre'],
                'correo' => $data['correo'],
                'contrasena' => $data['contrasena'],
            ]);

            $personal = Personal::create([
                'organizacion_id' => $organizacionId,
                'usuario_id' => $usuario->id,
            ]);

            $this->sincronizarSedes($personal, $organizacionId, $sedeIds);
            $this->sincronizarAsignaciones($personal, $organizacionId, $data['asignaciones']);

            return $personal->load(['usuario', 'sedes', 'asignacionesRoles.rol.permisos', 'asignacionesRoles.sede', 'asignacionesRoles.area']);
        });

        return response()->json($personal, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar']);

        $personal = Personal::with(['sedes', 'asignacionesRoles.rol.permisos'])
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        if (! $this->puedeGestionarObjetivo($personalActual, $personal)) {
            return response()->json([
                'message' => 'No tienes permisos para modificar a este miembro del personal.',
            ], 403);
        }

        $data = $request->validate([
            'sede_ids' => ['sometimes', 'nullable', 'array'],
            'sede_ids.*' => ['integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'asignaciones' => ['sometimes', 'required', 'array', 'min:1'],
            'asignaciones.*.rol_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('organizacion_id', $organizacionId)],
            'asignaciones.*.sede_id' => ['nullable', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'asignaciones.*.area_id' => ['nullable', 'integer', Rule::exists('areas', 'id')->where('organizacion_id', $organizacionId)],
        ]);

        if (isset($data['asignaciones'])) {
            $this->validarAsignaciones($request, $personalActual, $organizacionId, $data['asignaciones']);
        }

        $sedeIdsNuevas = null;
        if (array_key_exists('sede_ids', $data) || isset($data['asignaciones'])) {
            $baseSedes = array_key_exists('sede_ids', $data)
                ? ($data['sede_ids'] ?? [])
                : $personal->sedeIdsPermitidas();
            $asignacionesFinales = $data['asignaciones'] ?? $personal->asignacionesRoles->map(fn (AsignacionRol $a) => [
                'rol_id' => $a->rol_id,
                'sede_id' => $a->sede_id,
                'area_id' => $a->area_id,
            ])->all();

            $sedeIdsNuevas = $this->recolectarSedeIds($baseSedes, $asignacionesFinales);
            foreach ($sedeIdsNuevas as $sedeId) {
                $this->autorizarSede($request, $sedeId);
            }
        }

        DB::transaction(function () use ($personal, $data, $organizacionId, $sedeIdsNuevas): void {
            // Eliminar asignaciones previas antes de ajustar personal_sedes para respetar FKs compuestas.
            if (isset($data['asignaciones'])) {
                AsignacionRol::where('organizacion_id', $organizacionId)
                    ->where('personal_id', $personal->id)
                    ->delete();
            }

            if ($sedeIdsNuevas !== null) {
                $this->sincronizarSedes($personal, $organizacionId, $sedeIdsNuevas);
            }

            if (isset($data['asignaciones'])) {
                $this->sincronizarAsignaciones($personal, $organizacionId, $data['asignaciones']);
            }
        });

        return response()->json($personal->fresh(['usuario', 'sedes', 'asignacionesRoles.rol.permisos', 'asignacionesRoles.sede', 'asignacionesRoles.area']));
    }

    public function cambiarEstado(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar']);

        $personal = Personal::with(['sedes', 'asignacionesRoles.rol.permisos'])
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        if (! $this->puedeGestionarObjetivo($personalActual, $personal)) {
            return response()->json([
                'message' => 'No tienes permisos para cambiar el estado de este miembro del personal.',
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

        return response()->json($personal->fresh(['usuario', 'sedes', 'asignacionesRoles.rol.permisos', 'asignacionesRoles.sede', 'asignacionesRoles.area']));
    }

    /**
     * Valida permisos de escalada, coherencia sede/área y restricciones del plan comercial.
     *
     * @param  list<array{rol_id: int, sede_id?: ?int, area_id?: ?int}>  $asignaciones
     */
    private function validarAsignaciones(Request $request, Personal $actor, int $organizacionId, array $asignaciones): void
    {
        $rolIds = collect($asignaciones)->pluck('rol_id')->unique()->all();
        $roles = Rol::with('permisos')
            ->where('organizacion_id', $organizacionId)
            ->whereIn('id', $rolIds)
            ->get()
            ->keyBy('id');

        $permisosActor = $actor->permisosCodigos();
        $esAdminRoles = $actor->tienePermiso('roles.gestionar');

        foreach ($asignaciones as $asig) {
            $rol = $roles->get($asig['rol_id']);
            if (! $rol) {
                abort(422, 'Uno de los roles indicados no pertenece a la organización.');
            }

            $sedeId = isset($asig['sede_id']) ? (int) $asig['sede_id'] : null;
            $areaId = isset($asig['area_id']) ? (int) $asig['area_id'] : null;

            if ($areaId !== null && $sedeId === null) {
                abort(422, 'No puedes asignar un area_id sin indicar sede_id.');
            }

            if ($areaId !== null) {
                // La matriz comercial requiere plan Plus o Profesional para asignar roles por área.
                $this->autorizarFuncionPlan($request, 'roles_por_area', 'La asignación de roles por área requiere el plan Plus o Profesional.');

                $areaValida = Area::where('organizacion_id', $organizacionId)
                    ->where('sede_id', $sedeId)
                    ->whereKey($areaId)
                    ->exists();

                if (! $areaValida) {
                    abort(422, 'El área seleccionada no pertenece a la sede indicada.');
                }
            }

            if ($sedeId === null) {
                if (! $actor->tieneAccesoATodasLasSedes()) {
                    abort(403, 'Solo un usuario con alcance de organización puede asignar roles globales.');
                }
            } else {
                $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar'], $sedeId);
            }

            // Prevención de escalada de privilegios: el actor solo puede otorgar roles cuyos permisos posee.
            if (! $esAdminRoles) {
                foreach ($rol->permisos as $permiso) {
                    if (! in_array($permiso->codigo, $permisosActor, true)) {
                        abort(403, "No tienes permisos para asignar un rol que incluye {$permiso->codigo}.");
                    }
                }
            }
        }
    }

    private function puedeGestionarObjetivo(Personal $actor, Personal $objetivo): bool
    {
        // Quien no tiene `roles.gestionar` (p. ej. Administrador) no puede alterar ni desactivar a un Propietario.
        if (! $actor->tienePermiso('roles.gestionar') && $objetivo->tienePermiso('roles.gestionar')) {
            return false;
        }

        if ($actor->tieneAccesoATodasLasSedes()) {
            return true;
        }

        if ($objetivo->tieneAccesoATodasLasSedes()) {
            return false;
        }

        foreach ($objetivo->sedeIdsPermitidas() as $sedeId) {
            if (! $actor->tieneAccesoASede($sedeId)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<int>  $sedeIdsExplicitos
     * @param  list<array{rol_id: int, sede_id?: ?int, area_id?: ?int}>  $asignaciones
     * @return list<int>
     */
    private function recolectarSedeIds(array $sedeIdsExplicitos, array $asignaciones): array
    {
        $desdeAsignaciones = collect($asignaciones)
            ->pluck('sede_id')
            ->filter(static fn ($id): bool => $id !== null)
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return collect($sedeIdsExplicitos)
            ->map(static fn ($id): int => (int) $id)
            ->merge($desdeAsignaciones)
            ->unique()
            ->values()
            ->all();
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

    /**
     * @param  list<array{rol_id: int, sede_id?: ?int, area_id?: ?int}>  $asignaciones
     */
    private function sincronizarAsignaciones(Personal $personal, int $organizacionId, array $asignaciones): void
    {
        AsignacionRol::where('organizacion_id', $organizacionId)
            ->where('personal_id', $personal->id)
            ->delete();

        $vistas = [];
        foreach ($asignaciones as $asig) {
            $rolId = (int) $asig['rol_id'];
            $sedeId = isset($asig['sede_id']) ? (int) $asig['sede_id'] : null;
            $areaId = isset($asig['area_id']) ? (int) $asig['area_id'] : null;
            $clave = "{$rolId}|".($sedeId ?? 'null').'|'.($areaId ?? 'null');

            if (isset($vistas[$clave])) {
                continue;
            }
            $vistas[$clave] = true;

            AsignacionRol::create([
                'organizacion_id' => $organizacionId,
                'personal_id' => $personal->id,
                'rol_id' => $rolId,
                'sede_id' => $sedeId,
                'area_id' => $areaId,
            ]);
        }
    }
}
