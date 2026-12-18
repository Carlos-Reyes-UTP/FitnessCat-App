<?php

namespace App\Modules\Acceso\Services;

use App\Modules\Acceso\Models\RegistroAcceso;
use App\Modules\Membresias\Models\Membresia;
use App\Modules\Personal\Models\Personal;
use App\Modules\Socios\Models\Socio;
use App\Support\Idempotencia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class AccesoService
{
    public function __construct(private readonly Idempotencia $solicitudes) {}

    public function historial(Personal $actor, ?int $sede = null, ?string $fecha = null): Builder
    {
        $query = RegistroAcceso::where('organizacion_id', $actor->organizacion_id);
        $sedes = $actor->sedeIdsConPermiso('accesos.registrar');
        if ($sedes !== null) {
            $query->whereIn('sede_id', $sedes);
        }
        if ($sede !== null) {
            abort_unless($actor->tienePermiso('accesos.registrar', $sede), 403);
            $query->where('sede_id', $sede);
        }
        if ($fecha !== null) {
            $inicio = Carbon::parse($fecha, 'America/Lima')->startOfDay()->utc();
            $query->where('ocurrido_en', '>=', $inicio)->where('ocurrido_en', '<', $inicio->copy()->addDay());
        }

        return $query;
    }

    public function aforo(Personal $actor, ?int $sede = null): array
    {
        $porSede = $this->historial($actor, $sede, now('America/Lima')->toDateString())
            ->where('resultado', 'permitido')->whereNull('salida_en')
            ->selectRaw('sede_id, count(distinct socio_id) as presentes')->groupBy('sede_id')->pluck('presentes', 'sede_id');

        return ['total' => $porSede->sum(), 'sedes' => $porSede->all()];
    }

    public function registrarPorBusqueda(Personal $actor, int $sede, string $termino, ?string $clave, string $tipo = 'entrada'): array
    {
        abort_unless($actor->tienePermiso('accesos.registrar', $sede), 403);
        $numero = trim($termino);
        $qr = str_starts_with(strtoupper($numero), 'FITNESSCAT:');
        if ($qr) {
            if (! preg_match('/^FITNESSCAT:SOCIO:(\d+):(.+)$/i', $numero, $m) || (int) $m[1] !== $actor->organizacion_id) {
                return ['encontrado' => false, 'mensaje' => 'El código QR no corresponde a este gimnasio.'];
            }
            $numero = trim($m[2]);
        }
        $socios = Socio::where('organizacion_id', $actor->organizacion_id);
        $id = (clone $socios)->where('numero_socio', $numero)->value('id');
        if (! $id && ! $qr) {
            $ids = $socios->whereRaw('strpos(lower(nombre_completo), lower(?)) > 0', [$numero])->limit(2)->pluck('id');
            if ($ids->count() > 1) {
                return ['encontrado' => false, 'mensaje' => 'Hay varios socios con ese nombre. Usa su número de socio o QR.'];
            }
            $id = $ids->first();
        }
        if (! $id) {
            return ['encontrado' => false, 'mensaje' => 'No se encontró al socio. Verifica su número o QR.'];
        }
        [$registro] = $this->registrar($actor, $sede, $id, $clave, $tipo);

        return ['encontrado' => true, 'registro' => $registro];
    }

    /** @return array{RegistroAcceso,bool} */
    public function registrar(Personal $actor, int $sede, int $socioId, ?string $clave, string $tipo = 'entrada'): array
    {
        abort_unless($actor->tienePermiso('accesos.registrar', $sede), 403);
        $org = $actor->organizacion_id;
        $datos = ['sede_id' => $sede, 'socio_id' => $socioId, 'tipo' => $tipo, 'clave_solicitud' => $clave];
        [$id,$nuevo] = $this->solicitudes->ejecutarConEstado($org, $actor->id, 'acceso.registrar', $datos, function ($clave) use ($org, $actor, $sede, $socioId, $tipo) {
            $socio = Socio::where('organizacion_id', $org)->lockForUpdate()->findOrFail($socioId);
            $ahora = now('America/Lima');
            $dia = $ahora->toDateString();
            $abierta = RegistroAcceso::where('organizacion_id', $org)->where('socio_id', $socioId)
                ->where('resultado', 'permitido')->whereNull('salida_en')
                ->where('ocurrido_en', '>=', $ahora->copy()->startOfDay()->utc())->latest('ocurrido_en')->first();
            if ($tipo === 'salida') {
                if (! $abierta || $abierta->sede_id !== $sede) {
                    throw ValidationException::withMessages(['tipo' => 'No hay una entrada abierta hoy en esta sede.']);
                }
                $abierta->update(['salida_en' => $ahora->copy()->utc(), 'salida_personal_id' => $actor->id]);

                return $abierta->id;
            }
            if (RegistroAcceso::where('organizacion_id', $org)->where('clave_solicitud', $clave)->exists()) {
                throw ValidationException::withMessages(['clave_solicitud' => 'La clave ya se usó en un acceso anterior.']);
            }
            $m = $socio->desactivado_en ? null : Membresia::conSaldo()->where('organizacion_id', $org)
                ->where('socio_id', $socioId)->whereNull('cancelado_en')->where('fecha_inicio', '<=', $dia)
                ->where('fin_exclusivo', '>', $dia)->orderByDesc('fin_exclusivo')->first();
            $hora = $ahora->format('H:i:s');
            $motivo = match (true) {
                $socio->desactivado_en !== null => 'Socio desactivado',
                ! $m => 'Sin membresía vigente',
                ! $m->sedesPermitidas()->where('sedes.id', $sede)->exists() => 'Sede no incluida',
                $m->pausada($dia) => 'Membresía pausada',
                $abierta !== null => 'El socio ya tiene una entrada abierta',
                $m->hora_inicio !== null && ($hora < $m->hora_inicio || $hora >= $m->hora_fin) => 'Fuera del horario del plan',
                $m->sesiones !== null && RegistroAcceso::where('organizacion_id', $org)->where('membresia_id', $m->id)->where('resultado', 'permitido')->count() >= $m->sesiones => 'Sin sesiones disponibles',
                $m->precio_centimos > 0 && $m->saldo_centimos >= $m->precio_centimos => 'Falta el primer abono de la membresía',
                default => null,
            };

            return RegistroAcceso::create([
                'organizacion_id' => $org, 'socio_id' => $socioId, 'sede_id' => $sede, 'personal_id' => $actor->id,
                'membresia_id' => $m?->id, 'clave_solicitud' => $clave, 'ocurrido_en' => $ahora->utc(),
                'resultado' => $motivo === null ? 'permitido' : 'rechazado', 'motivo' => $motivo,
            ])->id;
        });
        $registro = RegistroAcceso::with(['socio', 'sede', 'membresia.plan'])->where('organizacion_id', $org)->findOrFail($id);
        $registro->setAttribute('tipo', $tipo);

        return [$registro, $nuevo];
    }
}
