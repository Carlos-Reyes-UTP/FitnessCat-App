<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Models\AsignacionRol;
use App\Modules\Auth\Models\Permiso;
use App\Modules\Auth\Models\Rol;
use App\Modules\Auth\Models\RolPermiso;
use App\Modules\Personal\Services\PersonalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RolWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('roles.gestionar'), 403);

        $roles = Rol::with('permisos')
            ->withCount('asignaciones')
            ->where('organizacion_id', $organizacionId)
            ->orderBy('id')
            ->get();

        $permisosAgrupados = Permiso::orderBy('codigo')
            ->get()
            ->groupBy(static fn (Permiso $p) => explode('.', $p->codigo)[0]);

        return view('roles.index', [
            'roles' => $roles,
            'permisosAgrupados' => $permisosAgrupados,
            'puedePersonalizar' => $this->planTieneFuncion($request, 'permisos_personalizados'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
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

        DB::transaction(function () use ($organizacionId, $data, $permisoIds): void {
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
        });

        return back()->with('exito', 'Rol personalizado creado.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('roles.gestionar'), 403);
        $this->autorizarFuncionPlan($request, 'permisos_personalizados', 'Editar roles personalizados requiere el plan Profesional.');

        $rol = Rol::where('organizacion_id', $organizacionId)->findOrFail($id);
        if ($rol->predeterminado === 1) {
            return back()->with('error', 'No se puede renombrar un rol predeterminado.');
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

        return back()->with('exito', 'Nombre de rol actualizado.');
    }

    public function sincronizarPermisos(Request $request, PersonalService $servicio, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('roles.gestionar'), 403);
        $this->autorizarFuncionPlan($request, 'permisos_personalizados', 'Personalizar permisos requiere el plan Profesional.');

        $rol = Rol::where('organizacion_id', $organizacionId)->findOrFail($id);

        $data = $request->validate([
            'permisos' => ['required', 'array', 'min:1'],
            'permisos.*' => ['string', 'exists:permisos,codigo'],
        ]);

        if ($rol->predeterminado === 1 && $rol->nombre === 'Propietario') {
            foreach (['roles.gestionar', 'suscripcion.gestionar'] as $obligatorio) {
                if (! in_array($obligatorio, $data['permisos'], true)) {
                    return back()->with('error', "El rol Propietario debe conservar el permiso {$obligatorio}.");
                }
            }
        }

        $permisoIds = Permiso::whereIn('codigo', $data['permisos'])->pluck('id')->all();

        $servicio->sincronizarPermisos($request->attributes->get('personal_actual'), $rol, $permisoIds);

        return back()->with('exito', "Permisos de \"{$rol->nombre}\" actualizados.");
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('roles.gestionar'), 403);
        $this->autorizarFuncionPlan($request, 'permisos_personalizados', 'Eliminar roles personalizados requiere el plan Profesional.');

        $rol = Rol::where('organizacion_id', $organizacionId)->findOrFail($id);

        if ($rol->predeterminado === 1) {
            return back()->with('error', 'No se puede eliminar un rol predeterminado.');
        }

        if (AsignacionRol::where('organizacion_id', $organizacionId)->where('rol_id', $rol->id)->exists()) {
            return back()->with('error', 'No se puede eliminar un rol que tiene personal asignado.');
        }

        DB::transaction(function () use ($organizacionId, $rol): void {
            RolPermiso::where('organizacion_id', $organizacionId)->where('rol_id', $rol->id)->delete();
            $rol->delete();
        });

        return back()->with('exito', 'Rol eliminado.');
    }
}
