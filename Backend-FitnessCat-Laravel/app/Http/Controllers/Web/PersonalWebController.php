<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Organizacion\Models\Area;
use App\Modules\Auth\Models\AsignacionRol;
use App\Modules\Personal\Models\Personal;
use App\Modules\Personal\Models\PersonalSede;
use App\Modules\Auth\Models\Rol;
use App\Modules\Auth\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PersonalWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar']);

        $query = Personal::with(['usuario', 'sedes', 'asignacionesRoles.rol', 'asignacionesRoles.sede', 'asignacionesRoles.area'])
            ->where('organizacion_id', $organizacionId);

        if (! $personalActual->tieneAccesoATodasLasSedes()) {
            $sedesPermitidas = $personalActual->sedeIdsPermitidas();
            $query->whereHas('sedes', static fn ($q) => $q->whereIn('sedes.id', $sedesPermitidas));
        }

        if ($request->filled('sede_id')) {
            $sedeId = $request->integer('sede_id');
            $query->whereHas('sedes', static fn ($q) => $q->where('sedes.id', $sedeId));
        }

        if ($request->filled('rol_id')) {
            $rolId = $request->integer('rol_id');
            $query->whereHas('asignacionesRoles', static fn ($q) => $q->where('rol_id', $rolId));
        }

        $estado = $request->string('estado', 'activos')->toString();
        if ($estado === 'activos') {
            $query->whereNull('desactivado_en');
        } elseif ($estado === 'inactivos') {
            $query->whereNotNull('desactivado_en');
        }

        if ($request->filled('q')) {
            $q = trim($request->string('q')->toString());
            $query->whereHas('usuario', static function ($u) use ($q): void {
                $u->where('nombre', 'ilike', "%{$q}%")
                    ->orWhere('correo', 'ilike', "%{$q}%");
            });
        }

        $sedesDisponibles = $request->attributes->get('sedes_disponibles', collect());
        $areas = Area::where('organizacion_id', $organizacionId)
            ->whereIn('sede_id', $sedesDisponibles->pluck('id'))
            ->orderBy('nombre')
            ->get();

        return view('personal.index', [
            'miembros' => $query->orderBy('id')->paginate(15)->withQueryString(),
            'roles' => Rol::where('organizacion_id', $organizacionId)->orderBy('id')->get(),
            'sedes' => $sedesDisponibles,
            'areas' => $areas,
            'incluyeAreas' => $this->planTieneFuncion($request, 'gestion_areas'),
            'filtros' => [
                'q' => $request->string('q')->toString(),
                'sede_id' => $request->integer('sede_id') ?: '',
                'rol_id' => $request->integer('rol_id') ?: '',
                'estado' => $estado,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar']);

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255'],
            'contrasena' => ['nullable', 'string', 'max:128', Password::defaults()],
            'rol_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('organizacion_id', $organizacionId)],
            'sede_ids' => ['nullable', 'array'],
            'sede_ids.*' => ['integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'sede_rol_id' => ['nullable', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'area_id' => ['nullable', 'integer', Rule::exists('areas', 'id')->where('organizacion_id', $organizacionId)],
        ]);

        $rol = Rol::where('organizacion_id', $organizacionId)->findOrFail($data['rol_id']);
        if (! $personalActual->esPropietario() && in_array($rol->nombre, ['Propietario', 'Administrador'], true)) {
            return back()->with('error', 'Solo un Propietario puede asignar el rol Propietario o Administrador.');
        }

        if (! empty($data['area_id']) && ! $this->planTieneFuncion($request, 'gestion_areas')) {
            return back()->with('error', 'Asignar roles por área requiere el plan Plus o Profesional.');
        }

        $sedeIds = collect($data['sede_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        if (! empty($data['sede_rol_id']) && ! in_array((int) $data['sede_rol_id'], $sedeIds, true)) {
            $sedeIds[] = (int) $data['sede_rol_id'];
        }

        foreach ($sedeIds as $sedeId) {
            $this->autorizarSede($request, $sedeId);
        }

        $usuarioExistente = Usuario::where('correo', $data['correo'])->first();
        if (! $usuarioExistente && empty($data['contrasena'])) {
            return back()->withInput()->withErrors(['contrasena' => 'La contraseña es obligatoria para crear un usuario nuevo.']);
        }

        if ($usuarioExistente && Personal::where('organizacion_id', $organizacionId)->where('usuario_id', $usuarioExistente->id)->exists()) {
            return back()->withInput()->withErrors(['correo' => 'Este usuario ya pertenece al personal de la organización.']);
        }

        DB::transaction(function () use ($data, $organizacionId, $usuarioExistente, $sedeIds): void {
            $usuario = $usuarioExistente ?? Usuario::create([
                'nombre' => trim($data['nombre']),
                'correo' => strtolower(trim($data['correo'])),
                'contrasena' => $data['contrasena'],
            ]);

            $personal = Personal::create([
                'organizacion_id' => $organizacionId,
                'usuario_id' => $usuario->id,
            ]);

            foreach ($sedeIds as $sedeId) {
                PersonalSede::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $sedeId,
                    'personal_id' => $personal->id,
                ]);
            }

            AsignacionRol::create([
                'organizacion_id' => $organizacionId,
                'personal_id' => $personal->id,
                'rol_id' => (int) $data['rol_id'],
                'sede_id' => ! empty($data['sede_rol_id']) ? (int) $data['sede_rol_id'] : null,
                'area_id' => ! empty($data['area_id']) ? (int) $data['area_id'] : null,
            ]);
        });

        return back()->with('exito', 'Colaborador registrado y asignado correctamente.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar']);

        $personal = Personal::with(['asignacionesRoles.rol'])
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        if (! $personalActual->esPropietario() && $personal->esPropietario()) {
            return back()->with('error', 'No puedes modificar a un Propietario.');
        }

        $data = $request->validate([
            'rol_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('organizacion_id', $organizacionId)],
            'sede_ids' => ['nullable', 'array'],
            'sede_ids.*' => ['integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'sede_rol_id' => ['nullable', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'area_id' => ['nullable', 'integer', Rule::exists('areas', 'id')->where('organizacion_id', $organizacionId)],
        ]);

        $rol = Rol::where('organizacion_id', $organizacionId)->findOrFail($data['rol_id']);
        if (! $personalActual->esPropietario() && in_array($rol->nombre, ['Propietario', 'Administrador'], true)) {
            return back()->with('error', 'Solo un Propietario puede asignar el rol Propietario o Administrador.');
        }

        $sedeIds = collect($data['sede_ids'] ?? [])->map(fn ($sid) => (int) $sid)->filter()->unique()->values()->all();
        if (! empty($data['sede_rol_id']) && ! in_array((int) $data['sede_rol_id'], $sedeIds, true)) {
            $sedeIds[] = (int) $data['sede_rol_id'];
        }

        DB::transaction(function () use ($personal, $organizacionId, $data, $sedeIds): void {
            AsignacionRol::where('organizacion_id', $organizacionId)
                ->where('personal_id', $personal->id)
                ->delete();

            PersonalSede::where('organizacion_id', $organizacionId)
                ->where('personal_id', $personal->id)
                ->delete();

            foreach ($sedeIds as $sedeId) {
                PersonalSede::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $sedeId,
                    'personal_id' => $personal->id,
                ]);
            }

            AsignacionRol::create([
                'organizacion_id' => $organizacionId,
                'personal_id' => $personal->id,
                'rol_id' => (int) $data['rol_id'],
                'sede_id' => ! empty($data['sede_rol_id']) ? (int) $data['sede_rol_id'] : null,
                'area_id' => ! empty($data['area_id']) ? (int) $data['area_id'] : null,
            ]);
        });

        return back()->with('exito', 'Asignación de colaborador actualizada.');
    }

    public function cambiarEstado(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar']);

        $personal = Personal::where('organizacion_id', $organizacionId)->findOrFail($id);

        if ($personal->id === $personalActual->id) {
            return back()->with('error', 'No puedes desactivarte a ti mismo.');
        }

        if (! $personalActual->esPropietario() && $personal->esPropietario()) {
            return back()->with('error', 'Solo un Propietario puede desactivar a otro Propietario.');
        }

        $activar = $personal->desactivado_en !== null;
        $personal->update([
            'desactivado_en' => $activar ? null : now(),
        ]);

        return back()->with('exito', $activar ? 'Colaborador reactivado.' : 'Colaborador desactivado.');
    }
}
