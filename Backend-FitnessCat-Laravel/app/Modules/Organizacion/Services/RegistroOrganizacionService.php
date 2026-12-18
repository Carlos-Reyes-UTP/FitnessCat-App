<?php

namespace App\Modules\Organizacion\Services;

use App\Modules\Auth\Models\AsignacionRol;
use App\Modules\Auth\Models\Usuario;
use App\Modules\Membresias\Models\ContratoServicio;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Services\PlanComercialService;
use App\Modules\Organizacion\Mail\VerificarPropietario;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Personal\Models\PersonalSede;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

class RegistroOrganizacionService
{
    public function __construct(
        private readonly OrganizacionSetupService $setupService,
        private readonly PlanComercialService $planComercial,
    ) {}

    public const MENSAJE_REENVIO = 'Si hay un registro pendiente, recibirás un enlace de verificación. Espera un minuto antes de volver a solicitarlo.';

    public function solicitar(#[\SensitiveParameter] array $datos): void
    {
        $correo = strtolower(trim($datos['correo']));
        $datos['correo'] = $correo;
        $datos['organizacion_identificador'] = strtolower($datos['organizacion_identificador']);
        $hash = Hash::make($datos['contrasena']);
        unset($datos['contrasena'], $datos['contrasena_confirmation']);
        $this->enviar($correo, ['datos' => json_encode($datos, JSON_THROW_ON_ERROR), 'contrasena_hash' => $hash]);
    }

    public function reenviar(string $correo): void
    {
        $this->enviar(strtolower(trim($correo)));
    }

    private function enviar(string $correo, ?array $alta = null): void
    {
        $token = bin2hex(random_bytes(32));
        $huella = hash('sha256', $token);
        $horas = config('fitnesscat.verificacion_propietario_horas');
        $gimnasio = DB::transaction(function () use ($correo, $alta, $huella, $horas) {
            $tabla = DB::table('registros_propietarios');
            if ($alta !== null) {
                $tabla->insertOrIgnore(['correo' => $correo] + $alta);
            }
            $pendiente = $tabla->where('correo', $correo)->lockForUpdate()->first();
            if (! $pendiente) {
                return null;
            }
            $datos = json_decode($alta['datos'] ?? $pendiente->datos, true, flags: JSON_THROW_ON_ERROR);
            if (Usuario::whereRaw('lower(correo) = ?', [$correo])->exists()
                || Organizacion::where('identificador', $datos['organizacion_identificador'])->exists()) {
                if ($alta !== null) {
                    throw ValidationException::withMessages(['correo' => 'El correo o el identificador del gimnasio ya está registrado.']);
                }

                return null;
            }
            if ($pendiente->huella && $pendiente->enviado_en > now()->subMinute()->toDateTimeString()) {
                return null;
            }
            $tabla->update(($alta ?? []) + [
                'huella' => $huella, 'enviado_en' => now(), 'vence_en' => now()->addHours($horas),
            ]);

            return $datos['organizacion_nombre'];
        }, 3);

        if ($gimnasio === null) {
            return;
        }
        $url = rtrim(config('app.url'), '/').route('registro.verificar', [], false).'#'.$token;
        try {
            $transporte = config('mail.mailers.'.config('mail.default').'.transport');
            $enviado = ! in_array($transporte, ['log', 'failover'], true)
                && Mail::to($correo)->send(new VerificarPropietario($gimnasio, $url, $horas)) !== null;
        } catch (Throwable) {
            $enviado = false;
        }
        if (! $enviado) {
            DB::table('registros_propietarios')->where('huella', $huella)->update(['huella' => null, 'enviado_en' => null]);
            Log::warning('No se pudo entregar la verificación del propietario.');
            if ($alta !== null) {
                throw ValidationException::withMessages(['correo' => 'No se pudo enviar el enlace. Puedes solicitar el reenvío desde el inicio de sesión.']);
            }
        }
    }

    /** @return array{Usuario, Personal, Organizacion, Sede} */
    public function confirmar(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $contrasena): array
    {
        try {
            return DB::transaction(function () use ($token, $contrasena) {
                $consulta = DB::table('registros_propietarios')->where('huella', hash('sha256', $token));
                $pendiente = $consulta->lockForUpdate()->first();
                if (! $pendiente || $pendiente->vence_en <= now()->toDateTimeString()) {
                    throw ValidationException::withMessages(['token' => 'El enlace ya se utilizó, venció o fue sustituido.']);
                }
                if (! Hash::check($contrasena, $pendiente->contrasena_hash)) {
                    throw ValidationException::withMessages(['contrasena' => 'La contraseña no coincide con la del registro.']);
                }
                $datos = json_decode($pendiente->datos, true, flags: JSON_THROW_ON_ERROR);
                if (Usuario::whereRaw('lower(correo) = ?', [$pendiente->correo])->exists()
                    || Organizacion::where('identificador', $datos['organizacion_identificador'])->exists()) {
                    throw ValidationException::withMessages(['token' => 'El correo o el identificador ya está en uso. Revisa tu registro.']);
                }
                $resultado = $this->registrar($datos, $pendiente->contrasena_hash);
                $consulta->delete();

                return $resultado;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['token' => 'El registro ya se completó o el identificador ya está en uso.']);
        }
    }

    /**
     * Solo se ejecuta dentro de la transacción que consume la verificación.
     *
     * @return array{0: Usuario, 1: Personal, 2: Organizacion, 3: Sede}
     */
    private function registrar(array $data, string $hash): array
    {
        $ofertaPrueba = isset($data['oferta_id'])
            ? OfertaComercial::find($data['oferta_id'])
            : $this->planComercial->ofertaPruebaPorDefecto();

        if (! $ofertaPrueba) {
            throw ValidationException::withMessages(['oferta_id' => 'La oferta ya no está disponible. Revisa el plan seleccionado.']);
        }
        $ofertaPrueba = OfertaComercial::where('modalidad', $ofertaPrueba->modalidad)
            ->where('nivel', $ofertaPrueba->nivel)->orderByDesc('revision')->firstOrFail();

        $verificado = now();
        $usuario = Usuario::create([
            'nombre' => $data['nombre'],
            'correo' => $data['correo'],
            'contrasena' => $hash,
            'correo_verificado_en' => $verificado,
        ]);

        $organizacion = Organizacion::create([
            'nombre' => $data['organizacion_nombre'],
            'identificador' => strtolower($data['organizacion_identificador']),
            'moneda' => strtoupper($data['moneda'] ?? 'PEN'),
        ]);

        // El trigger PostgreSQL `sede_principal` crea automáticamente el almacén Principal de la sede.
        $sede = Sede::create([
            'organizacion_id' => $organizacion->id,
            'codigo' => strtoupper($data['sede_codigo'] ?? 'CEN'),
            'nombre' => $data['sede_nombre'] ?? 'Sede Principal',
            'zona_horaria' => $data['zona_horaria'] ?? 'America/Lima',
        ]);

        $this->setupService->crearEstructuraInicialSede($organizacion->id, $sede->id);

        $roles = $this->setupService->crearRolesPredeterminados($organizacion->id);

        $personal = Personal::create([
            'organizacion_id' => $organizacion->id,
            'usuario_id' => $usuario->id,
        ]);

        PersonalSede::create([
            'organizacion_id' => $organizacion->id,
            'sede_id' => $sede->id,
            'personal_id' => $personal->id,
        ]);

        // Asigna rol Propietario con alcance global de organización (sede_id NULL, area_id NULL).
        AsignacionRol::create([
            'organizacion_id' => $organizacion->id,
            'personal_id' => $personal->id,
            'rol_id' => $roles['Propietario']->id,
            'sede_id' => null,
            'area_id' => null,
        ]);

        $inicioPrueba = $verificado->copy()->timezone('America/Lima');
        ContratoServicio::create([
            'organizacion_id' => $organizacion->id,
            'modalidad' => $ofertaPrueba->modalidad,
            'sede_id' => $ofertaPrueba->modalidad === 'local' ? $sede->id : null,
            'oferta_inicial_id' => $ofertaPrueba->id,
            'inicio_prueba' => $inicioPrueba->toDateString(),
            'fin_prueba_exclusivo' => $inicioPrueba->copy()->addDays(14)->toDateString(),
            'fundador' => 0,
        ]);

        return [$usuario, $personal, $organizacion, $sede];
    }
}
