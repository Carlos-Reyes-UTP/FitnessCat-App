<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarPersonalRequest;
use App\Modules\Auth\Models\Rol;
use App\Modules\Organizacion\Models\Area;
use App\Modules\Personal\Models\Personal;
use App\Modules\Personal\Services\InvitacionService;
use App\Modules\Personal\Services\PersonalService;
use App\Support\CorreoOperativo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PersonalWebController extends Controller
{
    public function index(Request $request, PersonalService $servicio, InvitacionService $invitaciones): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar']);

        $query = $servicio->listado($personalActual);

        if ($request->filled('sede_id')) {
            $sedeId = $request->integer('sede_id');
            $query->whereHas('sedes', static fn ($q) => $q->where('sedes.id', $sedeId));
        }

        if ($request->filled('rol_id')) {
            $rolId = $request->integer('rol_id');
            $query->whereHas('asignacionesRoles', static fn ($q) => $q->where('rol_id', $rolId));
        }

        if ($request->filled('area_id')) {
            $areaId = $request->integer('area_id');
            $query->whereHas('asignacionesRoles', static fn ($q) => $q->where('area_id', $areaId));
        }

        if ($request->filled('q')) {
            $q = trim($request->string('q')->toString());
            $query->whereHas('usuario', static function ($u) use ($q): void {
                $u->where('nombre', 'ilike', "%{$q}%")
                    ->orWhere('correo', 'ilike', "%{$q}%");
            });
        }

        $conteosEstado = [
            'activos' => (clone $query)->whereNull('desactivado_en')->count(),
            'inactivos' => (clone $query)->whereNotNull('desactivado_en')->count(),
        ];
        $conteosEstado['todos'] = $conteosEstado['activos'] + $conteosEstado['inactivos'];

        $estado = $request->string('estado', 'activos')->toString();
        if ($estado === 'activos') {
            $query->whereNull('desactivado_en');
        } elseif ($estado === 'inactivos') {
            $query->whereNotNull('desactivado_en');
        }

        $sedesDisponibles = $request->attributes->get('sedes_disponibles', collect());
        if (! $personalActual->gestionaPersonal()) {
            $sedesDisponibles = $sedesDisponibles->whereIn('id', $personalActual->sedesGestionables());
        }
        $areas = Area::where('organizacion_id', $organizacionId)
            ->whereIn('sede_id', $sedesDisponibles->pluck('id'))
            ->orderBy('nombre')
            ->get()->filter(fn ($area) => $personalActual->gestionaPersonal($area->sede_id, $area->id));

        $resumenInvitaciones = $invitaciones->resumenWeb($personalActual);

        return view('personal.index', [
            'invitaciones' => $resumenInvitaciones['abiertas'],
            'invitacionesHistorial' => $resumenInvitaciones['historial'],
            'personalActualId' => $personalActual->id,
            'conteosEstado' => $conteosEstado,
            'correoConfigurado' => CorreoOperativo::transporteReal(),
            'permiteGlobal' => $personalActual->gestionaPersonal(),
            'miembros' => $query->orderBy('id')->paginate(25)->withQueryString(),
            'roles' => Rol::where('organizacion_id', $organizacionId)->orderBy('id')->get(),
            'sedes' => $sedesDisponibles,
            'areas' => $areas,
            'incluyeAreas' => $this->planTieneFuncion($request, 'roles_por_area'),
            'filtros' => [
                'q' => $request->string('q')->toString(),
                'sede_id' => $request->integer('sede_id') ?: '',
                'rol_id' => $request->integer('rol_id') ?: '',
                'area_id' => $request->integer('area_id') ?: '',
                'estado' => $estado,
                'vista' => $request->string('vista')->toString(),
            ],
        ]);
    }

    public function store(GuardarPersonalRequest $request, PersonalService $servicio): RedirectResponse
    {
        $servicio->guardar($request->attributes->get('personal_actual'), null, $request->validated(), $this->planTieneFuncion($request, 'roles_por_area'), $request->formularioAnterior());

        return back()->with('exito', 'Colaborador registrado y asignado correctamente.');
    }

    public function update(GuardarPersonalRequest $request, PersonalService $servicio, int $id): RedirectResponse
    {
        $servicio->guardar($request->attributes->get('personal_actual'), $id, $request->validated(), $this->planTieneFuncion($request, 'roles_por_area'), $request->formularioAnterior());

        return back()->with('exito', 'Asignación de colaborador actualizada.');
    }

    public function cambiarEstado(Request $request, PersonalService $servicio, int $id): RedirectResponse
    {
        $datos = $request->validate(['activo' => ['sometimes', 'boolean']]);
        $persona = $servicio->cambiarEstado($request->attributes->get('personal_actual'), $id, $datos['activo'] ?? null);

        return back()->with('exito', $persona->estaActivo() ? 'Colaborador reactivado.' : 'Colaborador desactivado.');
    }
}
