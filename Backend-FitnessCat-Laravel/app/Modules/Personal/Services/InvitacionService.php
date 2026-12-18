<?php

namespace App\Modules\Personal\Services;

use App\Modules\Auth\Models\Usuario;
use App\Modules\Membresias\Services\CuotasService;
use App\Modules\Membresias\Services\LicenciaLocalService;
use App\Modules\Membresias\Services\PlanComercialService;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Personal\Mail\InvitacionEquipo;
use App\Modules\Personal\Models\Invitacion;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Services\BitacoraService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

class InvitacionService
{
    public function __construct(
        private PersonalService $personal,
        private PlanComercialService $planes,
        private LicenciaLocalService $licencias,
    ) {}

    public function abiertas(Personal $actor): Collection
    {
        return Invitacion::where('organizacion_id', $actor->organizacion_id)
            ->abierta()->latest('id')->get()
            ->filter(fn (Invitacion $i) => $this->puedeGestionar($actor, $i))->values();
    }

    private function puedeGestionar(Personal $actor, Invitacion $invitacion): bool
    {
        return collect($invitacion->asignaciones)->every(
            fn (array $fila) => $actor->gestionaPersonal($fila['sede_id'], $fila['area_id'])
        );
    }

    private function buscar(Personal $actor, int $id): Invitacion
    {
        $invitacion = Invitacion::where('organizacion_id', $actor->organizacion_id)
            ->abierta()->lockForUpdate()->findOrFail($id);
        abort_unless($this->puedeGestionar($actor, $invitacion), 403);

        return $invitacion;
    }

    public function cancelar(Personal $actor, int $id): Invitacion
    {
        return DB::transaction(function () use ($actor, $id) {
            $actor = $this->personal->bloquearInvitador($actor);
            $invitacion = $this->buscar($actor, $id);
            $invitacion->update(['cancelada_en' => now(), 'huella' => null]);
            BitacoraService::registrar($invitacion, $actor->id, 'invitacion.cancelada');

            return $invitacion;
        });
    }

    public function enviar(Personal $actor, array $datos, ?int $id = null): Invitacion
    {
        $token = bin2hex(random_bytes(32));
        $invitacion = DB::transaction(function () use ($actor, $datos, $id, $token) {
            $actor = $this->personal->bloquearInvitador($actor);
            $org = $actor->organizacion_id;
            $invitacion = $id !== null ? $this->buscar($actor, $id) : new Invitacion([
                'organizacion_id' => $org,
                'correo' => strtolower(trim($datos['correo'])),
                'asignaciones' => $datos['asignaciones'],
            ]);
            $filas = $invitacion->asignaciones;
            $this->validarSedes($org, $filas);
            $roles = $this->personal->validarAsignaciones($actor, $filas, $this->planes->tieneFuncion($org, 'roles_por_area'));
            if (Personal::where('organizacion_id', $org)->whereHas('usuario', fn ($q) => $q->whereRaw('lower(correo) = ?', [$invitacion->correo]))->exists()) {
                throw ValidationException::withMessages(['correo' => 'Este correo ya pertenece al personal del gimnasio.']);
            }
            if ($id === null && Invitacion::where('organizacion_id', $org)->where('correo', $invitacion->correo)->abierta()->exists()) {
                throw ValidationException::withMessages(['correo' => 'Ya hay una invitación abierta para este correo.']);
            }
            app(CuotasService::class)->exigirCupo($org, 'personal');
            $invitacion->fill([
                'invitador_id' => $actor->id,
                'asignaciones' => array_values($roles),
                'huella' => hash('sha256', $token),
                'vence_en' => now()->addHours(config('fitnesscat.invitacion_horas')),
            ])->save();
            BitacoraService::registrar($invitacion, $actor->id, $id ? 'invitacion.reenviada' : 'invitacion.creada', [
                'asignaciones' => $invitacion->asignaciones,
            ]);

            return $invitacion;
        }, 3);

        // El fragmento no viaja en el GET ni queda en los registros de acceso.
        $url = rtrim(config('app.url'), '/').route('invitaciones.consulta', [], false).'#'.$token;
        $mensaje = new InvitacionEquipo($actor->organizacion->nombre, $url, $invitacion->vence_en->timezone('America/Lima')->format('d/m/Y H:i'));
        try {
            $enviado = ! in_array(config('mail.default'), ['log', 'failover'], true)
                && Mail::to($invitacion->correo)->send($mensaje) !== null;
        } catch (Throwable) {
            $enviado = false;
        }

        if (! $enviado) {
            DB::transaction(function () use ($invitacion, $actor) {
                if (Invitacion::whereKey($invitacion->id)->where('huella', $invitacion->huella)->update(['huella' => null])) {
                    BitacoraService::registrar($invitacion, $actor->id, 'invitacion.error_envio');
                }
            });
            throw ValidationException::withMessages(['correo' => 'No se pudo enviar el correo. La invitación quedó guardada para reenviar.']);
        }

        return $invitacion;
    }

    private function validarSedes(int $org, array $filas): void
    {
        $sedes = array_unique(array_filter(array_column($filas, 'sede_id')));
        if (DB::table('sedes')->where('organizacion_id', $org)->whereIn('id', $sedes)->count() !== count($sedes)) {
            throw ValidationException::withMessages(['asignaciones' => 'Verifica las sedes de la invitación.']);
        }
    }

    private function vigente(string $token, bool $bloquear = false): Invitacion
    {
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $token), 410);

        $consulta = Invitacion::abierta()->where('huella', hash('sha256', $token));
        $invitacion = ($bloquear ? $consulta->lockForUpdate() : $consulta)->first();
        abort_unless($invitacion && $invitacion->vence_en->isAfter(now()), 410);

        return $invitacion;
    }

    public function consultar(string $token): array
    {
        $invitacion = $this->vigente($token);
        $org = $invitacion->organizacion_id;
        $filas = $invitacion->asignaciones;
        $nombres = static fn (string $tabla, string $campo) => DB::table($tabla)
            ->where('organizacion_id', $org)->whereIn('id', array_filter(array_column($filas, $campo)))->pluck('nombre', 'id');
        $roles = $nombres('roles', 'rol_id');
        $sedes = $nombres('sedes', 'sede_id');
        $areas = $nombres('areas', 'area_id');

        return [
            'gimnasio' => Organizacion::findOrFail($org)->nombre,
            'vence_en' => $invitacion->vence_en,
            'cuenta_existente' => Usuario::whereRaw('lower(correo) = ?', [$invitacion->correo])->exists(),
            'asignaciones' => array_map(static fn (array $fila) => [
                'rol' => $roles->get($fila['rol_id'], 'Rol no disponible'),
                'sede' => $fila['sede_id'] ? $sedes->get($fila['sede_id'], 'Sede no disponible') : 'Todas las sedes',
                'area' => $fila['area_id'] ? $areas->get($fila['area_id'], 'Área no disponible') : null,
            ], $filas),
        ];
    }

    public function responder(string $token, bool $aceptar, array $datos): string
    {
        $org = $this->vigente($token)->organizacion_id;

        return DB::transaction(function () use ($token, $org, $aceptar, $datos) {
            // El mismo orden de bloqueos que en reenvíos y cancelaciones.
            Organizacion::lockForUpdate()->findOrFail($org);
            $invitacion = $this->vigente($token, true);
            $responsable = $invitacion->invitador_id;
            if ($aceptar) {
                abort_if($this->licencias->estadoOrganizacion($org)['modo_solo_lectura'], 403);
                $actor = Personal::where('organizacion_id', $org)->findOrFail($responsable);
                $actor = $this->personal->bloquearInvitador($actor);
                $this->validarSedes($org, $invitacion->asignaciones);
                $usuario = $this->identificar($invitacion->correo, $datos);
                $persona = $this->personal->guardar($actor, null, [
                    'correo' => $invitacion->correo, 'asignaciones' => $invitacion->asignaciones,
                ], $this->planes->tieneFuncion($org, 'roles_por_area'), false, $usuario);
                $responsable = $persona->id;
            }

            $invitacion->respuesta = $aceptar ? 'aceptada' : 'rechazada';
            $invitacion->respondida_en = now();
            $invitacion->huella = null;
            $invitacion->save();
            BitacoraService::registrar($invitacion, $responsable, 'invitacion.'.$invitacion->respuesta, [
                'invitador_id' => $invitacion->invitador_id, 'respuesta_de' => 'destinatario',
            ]);

            return $invitacion->respuesta;
        }, 3);
    }

    private function identificar(string $correo, array $datos): Usuario
    {
        $cuentas = Usuario::whereRaw('lower(correo) = ?', [$correo])->lockForUpdate()->limit(2)->get();
        abort_if($cuentas->count() > 1, 409);
        if ($usuario = $cuentas->first()) {
            $validado = Validator::make($datos, [
                'contrasena_actual' => ['required', 'string', 'max:128'],
                'contrasena' => ['prohibited'],
            ])->validate();
            if (! Hash::check($validado['contrasena_actual'], $usuario->contrasena)) {
                throw ValidationException::withMessages(['contrasena_actual' => 'La contraseña actual no es correcta.']);
            }

            return $usuario;
        }

        $validado = Validator::make($datos, [
            'nombre' => ['required', 'string', 'max:255'],
            'contrasena' => ['required', 'string', 'max:128', Password::defaults(), 'confirmed'],
            'contrasena_actual' => ['prohibited'],
        ])->validate();

        return Usuario::create([
            'nombre' => $validado['nombre'], 'correo' => $correo,
            'contrasena' => Hash::make($validado['contrasena']), 'correo_verificado_en' => now(),
        ]);
    }
}
