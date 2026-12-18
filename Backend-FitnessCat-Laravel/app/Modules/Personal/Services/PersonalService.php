<?php

namespace App\Modules\Personal\Services;

use App\Modules\Auth\Models\Rol;
use App\Modules\Auth\Models\Usuario;
use App\Modules\Auth\Services\ContrasenaService;
use App\Modules\Membresias\Services\CuotasService;
use App\Modules\Organizacion\Models\Area;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Personal\Models\Invitacion;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Services\BitacoraService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PersonalService
{
    public const RELACIONES = ['usuario', 'sedes', 'asignacionesRoles.rol.permisos', 'asignacionesRoles.sede', 'asignacionesRoles.area'];

    public function listado(Personal $actor): Builder
    {
        $consulta = Personal::with(self::RELACIONES)->where('organizacion_id', $actor->organizacion_id);
        if ($actor->gestionaPersonal()) {
            return $consulta;
        }

        // Una ficha incluye todos los roles. Evitar mostrar o editar fichas parciales.
        $sedes = $actor->sedesGestionables();
        $completas = array_filter($sedes, fn ($id) => $actor->gestionaPersonal($id));
        $areas = $actor->asignacionesRoles->filter(fn ($a) => $a->area_id && $actor->gestionaPersonal($a->sede_id, $a->area_id))->pluck('area_id');

        return $consulta->whereHas('asignacionesRoles')
            ->whereDoesntHave('sedes', fn ($q) => $q->whereNotIn('sedes.id', $sedes))
            ->whereDoesntHave('asignacionesRoles', fn ($q) => $q->whereNull('sede_id')
                ->orWhere(fn ($fuera) => $fuera->whereNotIn('sede_id', $completas)
                    ->where(fn ($area) => $area->whereNull('area_id')->orWhereNotIn('area_id', $areas))));
    }

    public function guardar(Personal $actor, ?int $id, array $datos, bool $permiteAreas, bool $formularioAnterior, ?Usuario $destinatario = null): Personal
    {
        return DB::transaction(function () use ($actor, $id, $datos, $permiteAreas, $formularioAnterior, $destinatario) {
            [$actor,$persona] = $this->bloquear($actor, $id);
            $org = $actor->organizacion_id;
            if ($formularioAnterior && $persona?->asignacionesRoles->count() > 1) {
                throw ValidationException::withMessages(['asignaciones' => 'Recarga el formulario para editar todos los roles.']);
            }

            $anteriores = $persona?->asignacionesRoles ?? collect();
            $filas = $this->validarAsignaciones($actor, $datos['asignaciones'] ?? null, $permiteAreas, $anteriores);

            $adicionales = array_key_exists('sede_ids', $datos) ? ($datos['sede_ids'] ?? []) :
                array_diff($persona?->sedes->modelKeys() ?? [], $anteriores->pluck('sede_id')->all());
            $sedes = array_filter(array_column($filas, 'sede_id'));
            foreach (array_diff($adicionales, $sedes) as $extra) {
                abort_unless($actor->gestionaPersonal((int) $extra), 403);
            }
            $sedes = array_unique(array_merge($sedes, $adicionales));
            $persona ??= $this->crear($org, $datos, $destinatario);
            $eraTitular = $persona->esPropietario() && $persona->estaActivo();

            // Conservar las asignaciones vigentes y respetar la FK a personal_sedes.
            foreach ($anteriores as $a) {
                $clave = "{$a->rol_id}|{$a->sede_id}|{$a->area_id}";
                if (isset($filas[$clave])) {
                    unset($filas[$clave]);
                } else {
                    $a->delete();
                }
            }
            $persona->sedes()->syncWithPivotValues($sedes, ['organizacion_id' => $org]);
            foreach ($filas as $fila) {
                $persona->asignacionesRoles()->create($fila + ['organizacion_id' => $org]);
            }
            $persona->load(self::RELACIONES);
            if ($eraTitular && ! $persona->esPropietario()) {
                $this->exigirOtroTitular($persona);
            }
            $this->validarTurnos($persona);
            $resumen = static fn ($roles) => $roles->map(fn ($r) => $r->only(['rol_id', 'sede_id', 'area_id']))->values()->all();
            BitacoraService::registrar($persona, $actor->id, $id === null ? 'personal.alta' : 'personal.roles',
                ['antes' => $resumen($anteriores), 'despues' => $resumen($persona->asignacionesRoles), 'sedes' => array_values($sedes)]);

            return $persona;
        }, 3);
    }

    public function cambiarEstado(Personal $actor, int $id, ?bool $activo): Personal
    {
        return DB::transaction(function () use ($actor, $id, $activo) {
            [$actor,$persona] = $this->bloquear($actor, $id);
            $activo ??= ! $persona->estaActivo();
            if (! $activo && $persona->is($actor)) {
                throw ValidationException::withMessages(['activo' => 'No puedes desactivarte a ti mismo.']);
            }
            if (! $activo && $persona->esPropietario()) {
                $this->exigirOtroTitular($persona);
            }
            if ($activo && ! $persona->estaActivo()) {
                app(CuotasService::class)->exigirCupo($actor->organizacion_id, 'personal');
            }
            $usuario = $persona->usuario()->lockForUpdate()->firstOrFail();
            $persona->update(['desactivado_en' => $activo ? null : ($persona->desactivado_en ?? now())]);
            $this->validarTurnos($persona);
            BitacoraService::registrar($persona, $actor->id, $activo ? 'personal.reactivacion' : 'personal.baja');
            if (! $activo && $usuario->personalActivo()->doesntExist()) {
                app(ContrasenaService::class)->revocar($usuario);
            }

            return $persona->load(self::RELACIONES);
        }, 3);
    }

    private function bloquear(Personal $actor, ?int $id): array
    {
        // Serializa cambios de titulares incluso si afectan a dos personas distintas.
        $org = $actor->organizacion_id;
        Organizacion::lockForUpdate()->findOrFail($org);
        $consulta = Personal::where('organizacion_id', $org)->with(['sedes', 'asignacionesRoles.rol.permisos'])->lockForUpdate();
        $actor = (clone $consulta)->findOrFail($actor->id);
        abort_unless($actor->estaActivo() && ($actor->tienePermiso('personal.gestionar') || $actor->tienePermiso('roles.gestionar')), 403);
        if ($id === null) {
            return [$actor, null];
        }
        $persona = $consulta->findOrFail($id);
        foreach ($persona->asignacionesRoles as $a) {
            $this->autorizarRol($actor, $a->rol, $a->sede_id, $a->area_id);
        }
        foreach (array_diff($persona->sedes->modelKeys(), $persona->asignacionesRoles->pluck('sede_id')->all()) as $extra) {
            abort_unless($actor->gestionaPersonal($extra), 403);
        }
        abort_if($persona->asignacionesRoles->isEmpty() && $persona->sedes->isEmpty() && ! $actor->gestionaPersonal(), 403);

        return [$actor, $persona];
    }

    public function bloquearInvitador(Personal $actor): Personal
    {
        return $this->bloquear($actor, null)[0];
    }

    public function validarAsignaciones(Personal $actor, ?array $asignaciones, bool $permiteAreas, iterable $anteriores = []): array
    {
        $org = $actor->organizacion_id;
        $roles = Rol::with('permisos')->where('organizacion_id', $org)->whereIn('id', array_column($asignaciones ?? [], 'rol_id'))->get()->keyBy('id');
        $filas = [];
        foreach ($asignaciones ?? $anteriores as $fila) {
            $rol = isset($asignaciones) ? $roles->get($fila['rol_id']) : $fila->rol;
            abort_unless($rol, 422);
            $sede = isset($fila['sede_id']) ? (int) $fila['sede_id'] : null;
            $area = isset($fila['area_id']) ? (int) $fila['area_id'] : null;
            if ($area !== null && isset($asignaciones)) {
                abort_unless($permiteAreas, 403, 'El plan no permite roles por área.');
                if (! $sede || ! Area::where('organizacion_id', $org)->where('sede_id', $sede)->whereKey($area)->exists()) {
                    throw ValidationException::withMessages(['asignaciones' => 'El área debe pertenecer a la sede seleccionada.']);
                }
            }
            $this->autorizarRol($actor, $rol, $sede, $area);
            if ($rol->nombre === 'Propietario' && $sede !== null) {
                throw ValidationException::withMessages(['asignaciones' => 'El propietario debe tener alcance de organización.']);
            }
            $filas["{$rol->id}|{$sede}|{$area}"] = ['rol_id' => $rol->id, 'sede_id' => $sede, 'area_id' => $area];
        }

        return $filas;
    }

    private function autorizarRol(Personal $actor, Rol $rol, ?int $sede, ?int $area): void
    {
        abort_unless($actor->gestionaPersonal($sede, $area), 403);
        if (in_array($rol->nombre, ['Propietario', 'Administrador'], true)) {
            abort_unless($actor->esPropietario() || ($rol->nombre === 'Administrador' && $actor->cubrePermiso('roles.gestionar')), 403);
        }
        if (! $actor->esPropietario()) {
            foreach ($rol->permisos as $permiso) {
                abort_unless($actor->cubrePermiso($permiso->codigo, $sede, $area), 403);
            }
        }
    }

    private function crear(int $org, array $datos, ?Usuario $usuario): Personal
    {
        app(CuotasService::class)->exigirCupo($org, 'personal');
        $correo = strtolower(trim($datos['correo']));
        if (! $usuario) {
            if (Usuario::whereRaw('lower(correo) = ?', [$correo])->exists()
                || Invitacion::where('organizacion_id', $org)->where('correo', $correo)->whereNull('cancelada_en')->exists()) {
                throw ValidationException::withMessages(['correo' => 'Usa una invitación por correo para que el destinatario confirme el vínculo.']);
            }
            if (empty($datos['contrasena'])) {
                throw ValidationException::withMessages(['contrasena' => 'La contraseña es obligatoria para un usuario nuevo.']);
            }
            $usuario = Usuario::create(['nombre' => $datos['nombre'], 'correo' => $correo, 'contrasena' => $datos['contrasena']]);
        }
        abort_unless(strtolower($usuario->correo) === $correo, 403);
        if (Personal::where('organizacion_id', $org)->where('usuario_id', $usuario->id)->exists()) {
            throw ValidationException::withMessages(['correo' => 'Este usuario ya pertenece al personal de la organización.']);
        }

        return Personal::create(['organizacion_id' => $org, 'usuario_id' => $usuario->id]);
    }

    private function exigirOtroTitular(Personal $persona): void
    {
        if (! Personal::where('organizacion_id', $persona->organizacion_id)->whereKeyNot($persona->id)
            ->whereNull('desactivado_en')->whereHas('asignacionesRoles', fn ($q) => $q->whereNull('sede_id')
            ->whereHas('rol', fn ($r) => $r->where('nombre', 'Propietario')))->exists()) {
            throw ValidationException::withMessages(['asignaciones' => 'Debe quedar al menos un propietario activo.']);
        }
    }

    public function sincronizarPermisos(Personal $actor, Rol $rol, array $ids): void
    {
        DB::transaction(function () use ($actor, $rol, $ids) {
            [$actor] = $this->bloquear($actor, null);
            abort_unless($actor->cubrePermiso('roles.gestionar') && $actor->organizacion_id === $rol->organizacion_id, 403);
            if (! $actor->esPropietario()) {
                abort_if($rol->nombre === 'Propietario', 403);
                $permitidos = $actor->asignacionesRoles->whereNull('sede_id')->flatMap(fn ($a) => $a->rol->permisos->modelKeys())->all();
                abort_if((bool) array_diff(array_merge($ids, $rol->permisos->modelKeys()), $permitidos), 403);
            }

            // Bloquear a quienes podrían abrir caja mientras se modifica el rol.
            $personas = Personal::where('organizacion_id', $rol->organizacion_id)
                ->whereHas('asignacionesRoles', fn ($q) => $q->where('rol_id', $rol->id))
                ->orderBy('id')->lockForUpdate()->get();
            $antes = $rol->permisos()->pluck('codigo')->all();
            $rol->permisos()->syncWithPivotValues($ids, ['organizacion_id' => $rol->organizacion_id]);
            BitacoraService::registrar($rol, $actor->id, 'rol.permisos', ['antes' => $antes, 'despues' => $rol->permisos()->pluck('codigo')->all()]);
            $abiertos = TurnoCaja::where('organizacion_id', $rol->organizacion_id)->whereNull('cerrado_en')->pluck('personal_id');
            foreach ($personas->whereIn('id', $abiertos) as $persona) {
                $this->validarTurnos($persona);
            }
        }, 3);
    }

    private function validarTurnos(Personal $persona): void
    {
        $turnos = TurnoCaja::with('puntoVenta')->where('organizacion_id', $persona->organizacion_id)
            ->where('personal_id', $persona->id)->whereNull('cerrado_en')->get();
        foreach ($turnos as $turno) {
            if (! $persona->estaActivo() || ! $persona->tienePermiso('caja.operar', $turno->sede_id, $turno->puntoVenta->area_id)) {
                throw ValidationException::withMessages(['personal' => 'Cierra primero el turno de caja del colaborador.']);
            }
        }
    }
}
