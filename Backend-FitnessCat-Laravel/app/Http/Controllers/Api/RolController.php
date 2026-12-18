<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Models\AsignacionRol;
use App\Modules\Auth\Models\Permiso;
use App\Modules\Auth\Models\Rol;
use App\Modules\Auth\Models\RolPermiso;
use App\Modules\Personal\Services\PersonalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RolController extends Controller
{
    public function permisos(): JsonResponse
    {
        return response()->json(Permiso::orderBy('id')->get());
    }

    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $roles = Rol::with('permisos')
            ->where('organizacion_id', $organizacionId)
            ->orderBy('id')
            ->paginate($this->limitePorPagina($request));

        return response()->json($roles);
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('roles.gestionar'), 403);
        $this->autorizarFuncionPlan($request, 'permisos_personalizados', 'Crear roles personalizados requiere el plan Profesional.');

        $data = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('roles', 'nombre')->where('organizacion_id', $organizacionId),
            ],
            'permisos' => ['required', 'array', 'min:1'],
            'permisos.*' => ['string', 'exists:permisos,codigo'],
        ]);

        $actor = $request->attributes->get('personal_actual');
        foreach ($data['permisos'] as $codigo) {
            abort_unless($actor->esPropietario() || $actor->cubrePermiso($codigo), 403);
        }
        $permisoIds = Permiso::whereIn('codigo', $data['permisos'])->pluck('id')->all();

        $rol = DB::transaction(function () use ($organizacionId, $data, $permisoIds): Rol {
            $rol = Rol::create([
                'organizacion_id' => $organizacionId,
                'nombre' => trim($data['nombre']),
                'predeterminado' => 0,
            ]);

            foreach ($permisoIds as $permisoId) {
                RolPermiso::create([
                    'organizacion_id' => $organizacionId,
                    'rol_id' => $rol->id,
                    'permiso_id' => $permisoId,
                ]);
            }

            return $rol->load('permisos');
        });

        return response()->json($rol, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('roles.gestionar'), 403);
        $this->autorizarFuncionPlan($request, 'permisos_personalizados', 'Editar roles personalizados requiere el plan Profesional.');

        $rol = Rol::where('organizacion_id', $organizacionId)->findOrFail($id);

        if ($rol->predeterminado === 1) {
            return response()->json(['message' => 'No se puede renombrar un rol predeterminado.'], 422);
        }

        $data = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:120',
                Rule::unique('roles', 'nombre')
                    ->where('organizacion_id', $organizacionId)
                    ->ignore($rol->id),
            ],
        ]);

        $rol->update(['nombre' => trim($data['nombre'])]);

        return response()->json($rol->fresh('permisos'));
    }

    public function sincronizarPermisos(Request $request, PersonalService $servicio, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('roles.gestionar'), 403);
        $this->autorizarFuncionPlan($request, 'permisos_personalizados', 'Personalizar permisos requiere el plan Profesional.');

        $rol = Rol::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'permisos' => ['required', 'array', 'min:1'],
            'permisos.*' => ['string', 'exists:permisos,codigo'],
        ]);

        // Impide dejar a la organización bloqueada sin administración de roles/suscripción en el rol Propietario.
        if ($rol->predeterminado === 1 && $rol->nombre === 'Propietario') {
            $obligatorios = ['roles.gestionar', 'suscripcion.gestionar'];
            foreach ($obligatorios as $obligatorio) {
                if (! in_array($obligatorio, $data['permisos'], true)) {
                    return response()->json([
                        'message' => "El rol Propietario debe conservar el permiso {$obligatorio}.",
                    ], 422);
                }
            }
        }

        $permisoIds = Permiso::whereIn('codigo', $data['permisos'])->pluck('id')->all();

        $servicio->sincronizarPermisos($request->attributes->get('personal_actual'), $rol, $permisoIds);

        return response()->json($rol->fresh('permisos'));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('roles.gestionar'), 403);
        $this->autorizarFuncionPlan($request, 'permisos_personalizados', 'Eliminar roles personalizados requiere el plan Profesional.');

        $rol = Rol::where('organizacion_id', $organizacionId)->findOrFail($id);

        if ($rol->predeterminado === 1) {
            return response()->json(['message' => 'No se puede eliminar un rol predeterminado.'], 422);
        }

        if (AsignacionRol::where('organizacion_id', $organizacionId)->where('rol_id', $rol->id)->exists()) {
            return response()->json(['message' => 'No se puede eliminar un rol que tiene personal asignado.'], 422);
        }

        DB::transaction(function () use ($organizacionId, $rol): void {
            RolPermiso::where('organizacion_id', $organizacionId)
                ->where('rol_id', $rol->id)
                ->delete();
            $rol->delete();
        });

        return response()->json(['message' => 'Rol eliminado correctamente.']);
    }
}
