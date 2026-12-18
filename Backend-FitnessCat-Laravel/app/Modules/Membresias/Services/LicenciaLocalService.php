<?php

namespace App\Modules\Membresias\Services;

use App\Modules\Membresias\Models\ContratoServicio;
use App\Modules\Organizacion\Models\Organizacion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use JsonException;

/**
 * Gestiona almacenamiento, verificación offline y estado de vigencia
 * de la licencia local en instalaciones on-premise.
 */
class LicenciaLocalService
{
    public const ZONA_HORARIA_NEGOCIO = 'America/Lima';

    public function __construct(private readonly LicenciaFirmaService $firmaService) {}

    /**
     * Verifica sin conexión una clave firmada FC1, valida que pertenezca
     * a la organización y la guarda en el almacenamiento local.
     *
     * @return array<string, mixed>
     */
    public function activarClave(Organizacion $organizacion, string $clave): array
    {
        $claveLimpia = preg_replace('/\s+/', '', trim($clave)) ?? '';
        if ($claveLimpia === '') {
            throw new InvalidArgumentException('Ingresa una clave de licencia válida.');
        }

        $verificacion = $this->firmaService->verificar($claveLimpia);
        if (! $verificacion['valida']) {
            throw new InvalidArgumentException($verificacion['error']);
        }

        $payload = $verificacion['payload'];
        if (! $this->correspondeAOrganizacion($payload, $organizacion)) {
            throw new InvalidArgumentException('La clave de licencia pertenece a otra organización.');
        }

        DB::transaction(function () use ($organizacion, $payload, $claveLimpia) {
            $org = Organizacion::lockForUpdate()->findOrFail($organizacion->id);
            $this->validarInstalacion($org, $payload);
            $hoy = now(self::ZONA_HORARIA_NEGOCIO)->toDateString();
            if ($org->ultima_fecha_licencia > $hoy) {
                throw new InvalidArgumentException('Revisa la fecha del equipo.');
            }
            $org->forceFill(['version_licencia' => $payload['numero_version'], 'instalacion_licencia' => $payload['identificador_instalacion'], 'ultima_fecha_licencia' => $hoy])->save();
            if (! Storage::disk('local')->put($this->rutaArchivo($org->id), json_encode(['clave' => $claveLimpia, 'cargada_en' => now()->toIso8601String()], JSON_THROW_ON_ERROR))) {
                throw new InvalidArgumentException('No se pudo guardar la licencia.');
            }
        });

        return $this->estadoOrganizacion($organizacion->id);
    }

    /**
     * Devuelve el payload de la licencia firmada si existe y sigue vigente hoy.
     *
     * @return array<string, mixed>|null
     */
    public function licenciaFirmadaVigente(int $organizacionId): ?array
    {
        $estado = $this->estadoOrganizacion($organizacionId);
        if (! $estado['firma_valida'] || $estado['modo_solo_lectura']) {
            return null;
        }

        return $this->firmaService->verificar($estado['clave'])['payload'];
    }

    /**
     * Calcula el estado consolidado de la licencia local (clave offline o contratos en BD).
     *
     * @return array<string, mixed>
     */
    public function estadoOrganizacion(int $organizacionId): array
    {
        $hoy = Carbon::now(self::ZONA_HORARIA_NEGOCIO)->toDateString();
        $umbralDias = (int) config('fitnesscat.aviso_vencimiento_dias', 7);
        $esLocal = config('fitnesscat.modalidad') === 'local';

        $base = [
            'estado' => 'sin_licencia',
            'firma_valida' => false,
            'tiene_clave' => false,
            'modo_solo_lectura' => false,
            'aviso_vencimiento_proximo' => false,
            'dias_restantes' => null,
            'expira_en' => null,
            'nivel' => null,
            'limites' => [],
            'funciones' => [],
            'identificador_instalacion' => null,
            'numero_version' => null,
            'emitida_en' => null,
            'clave' => null,
            'error_firma' => null,
            'version_app' => config('fitnesscat.version'),
        ];

        $organizacion = Organizacion::findOrFail($organizacionId);
        if (! $esLocal && $organizacion->suspendida_en !== null) {
            return array_replace($base, ['estado' => 'suspendida', 'modo_solo_lectura' => true]);
        }
        $base['modalidad'] = config('fitnesscat.modalidad');
        $archivo = $esLocal ? $this->leerArchivoLicencia($organizacionId) : null;
        if ($esLocal && ! $archivo && $organizacion->version_licencia !== null) {
            return array_replace($base, ['estado' => 'invalida', 'modo_solo_lectura' => true]);
        }
        if ($archivo !== null) {
            $verificacion = $this->firmaService->verificar($archivo['clave']);
            if (! $verificacion['valida']) {
                return array_merge($base, [
                    'estado' => 'invalida',
                    'tiene_clave' => true,
                    'modo_solo_lectura' => $esLocal,
                    'clave' => $archivo['clave'],
                    'error_firma' => $verificacion['error'],
                ]);
            }

            $payload = $verificacion['payload'];
            try {
                $this->validarInstalacion($organizacion, $payload);
                if ($organizacion->ultima_fecha_licencia > $hoy) {
                    throw new InvalidArgumentException('Revisa la fecha del equipo.');
                }
                if ($organizacion->ultima_fecha_licencia < $hoy) {
                    Organizacion::whereKey($organizacionId)->where(fn ($q) => $q->whereNull('ultima_fecha_licencia')->orWhere('ultima_fecha_licencia', '<', $hoy))->update(['ultima_fecha_licencia' => $hoy]);
                }
            } catch (InvalidArgumentException $e) {
                return array_replace($base, ['estado' => 'invalida', 'modo_solo_lectura' => true, 'error_firma' => $e->getMessage()]);
            }
            if ($organizacion && ! $this->correspondeAOrganizacion($payload, $organizacion)) {
                return array_merge($base, [
                    'estado' => 'invalida',
                    'tiene_clave' => true,
                    'modo_solo_lectura' => $esLocal,
                    'clave' => $archivo['clave'],
                    'error_firma' => 'La clave de licencia corresponde a otra organización.',
                ]);
            }

            $expiraEn = (string) $payload['expira_en'];
            $diasRestantes = (int) Carbon::parse($hoy)->diffInDays(Carbon::parse($expiraEn), false);
            $vencida = $hoy > $expiraEn;
            $porVencer = ! $vencida && $diasRestantes <= $umbralDias;

            return array_merge($base, [
                'estado' => $vencida ? 'vencida' : ($porVencer ? 'por_vencer' : 'vigente'),
                'firma_valida' => true,
                'tiene_clave' => true,
                'modo_solo_lectura' => $vencida && $esLocal,
                'aviso_vencimiento_proximo' => $porVencer,
                'dias_restantes' => $diasRestantes,
                'expira_en' => $expiraEn,
                'nivel' => (string) ($payload['nivel'] ?? ''),
                'limites' => $payload['limites'] ?? [],
                'funciones' => array_values(array_map('strval', $payload['funciones'] ?? [])),
                'identificador_instalacion' => (string) ($payload['identificador_instalacion'] ?? ''),
                'numero_version' => (int) ($payload['numero_version'] ?? 1),
                'emitida_en' => $payload['emitida_en'] ?? null,
                'clave' => $archivo['clave'],
            ]);
        }

        // El registro inicial crea una prueba de 14 días. En local solo la firma habilita periodos pagados.
        $contrato = ContratoServicio::with(['ofertaInicial.funciones', 'periodos.oferta.funciones'])
            ->where('organizacion_id', $organizacionId)->where('modalidad', $esLocal ? 'local' : 'nube')->first();
        if ($esLocal && ! $contrato) {
            $contrato = ContratoServicio::with('ofertaInicial.funciones')->where('organizacion_id', $organizacionId)->where('modalidad', 'nube')->first();
        }
        if (! $contrato) {
            return array_replace($base, ['modo_solo_lectura' => true]);
        }

        return array_replace($base, $this->estadoContrato($contrato, $hoy, $esLocal));
    }

    /**
     * @return array{estado:string, modo_solo_lectura:bool, expira_en:?string, aviso_vencimiento_proximo:bool, modalidad?:string, dias_restantes?:int, nivel?:string, funciones?:list<string>}
     */
    public function estadoContrato(ContratoServicio $contrato, string $hoy, bool $esLocal): array
    {
        $periodo = $esLocal ? null : $contrato->periodos->filter(fn ($p) => $p->fecha_inicio->toDateString() <= $hoy)->sortByDesc('fin_exclusivo')->first();
        $cancelado = $contrato->fecha_cancelacion && $contrato->fecha_cancelacion->toDateString() <= $hoy;
        $fin = $periodo?->fin_exclusivo ?? $contrato->fin_prueba_exclusivo;
        $oferta = $periodo?->oferta ?? $contrato->ofertaInicial;
        $estado = $periodo ? 'vigente' : 'prueba';
        if (! $periodo && ($cancelado || $contrato->inicio_prueba->toDateString() > $hoy)) {
            return ['estado' => $cancelado ? 'cancelada' : 'pendiente', 'modo_solo_lectura' => true,
                'expira_en' => null, 'aviso_vencimiento_proximo' => false];
        }
        // Las renovaciones sin interrupción extienden la cobertura, pero no adelantan el cambio de oferta.
        if (! $esLocal && $fin->toDateString() > $hoy) {
            foreach ($contrato->periodos->sortBy('fecha_inicio') as $futuro) {
                if ($futuro->fecha_inicio->greaterThan($fin)) {
                    break;
                }
                if ($futuro->fecha_inicio->toDateString() > $hoy && $futuro->fin_exclusivo->greaterThan($fin)) {
                    $fin = $futuro->fin_exclusivo;
                }
            }
        }
        $dias = (int) Carbon::parse($hoy)->diffInDays($fin->copy()->subDay(), false);
        if ($dias < 0) {
            $gracia = $periodo && ! $cancelado ? config('fitnesscat.gracia_dias') : 0;
            $estado = $esLocal ? 'vencida' : (-$dias <= $gracia ? 'gracia' : (-$dias <= $gracia + config('fitnesscat.lectura_dias') ? 'solo_lectura' : 'suspendida'));
        }

        return [
            'modalidad' => $contrato->modalidad,
            'estado' => $estado, 'modo_solo_lectura' => $dias < 0 && $estado !== 'gracia',
            'expira_en' => $fin->copy()->subDay()->toDateString(), 'dias_restantes' => $dias,
            'aviso_vencimiento_proximo' => $dias >= 0 && $dias <= config('fitnesscat.aviso_vencimiento_dias', 7),
            'limites' => $oferta->limites(),
            'nivel' => $oferta->nivel, 'funciones' => $estado === 'suspendida' ? [] : $oferta->funciones->pluck('funcion')->all(),
        ];
    }

    private function validarInstalacion(Organizacion $org, array $payload): void
    {
        $instalacion = config('fitnesscat.instalacion') ?: $org->instalacion_licencia;
        if ((! $instalacion && app()->isProduction()) || ($instalacion && $payload['identificador_instalacion'] !== $instalacion)) {
            throw new InvalidArgumentException('La licencia no corresponde a esta instalación.');
        }
        if ($payload['numero_version'] < $org->version_licencia) {
            throw new InvalidArgumentException('La versión de licencia es anterior a la instalada.');
        }
    }

    /**
     * @return array{clave: string, cargada_en: ?string}|null
     */
    private function leerArchivoLicencia(int $organizacionId): ?array
    {
        $ruta = $this->rutaArchivo($organizacionId);
        if (! Storage::disk('local')->exists($ruta)) {
            return null;
        }

        $contenido = Storage::disk('local')->get($ruta);
        if (! is_string($contenido) || trim($contenido) === '') {
            return ['clave' => '', 'cargada_en' => null];
        }

        try {
            $datos = json_decode($contenido, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return ['clave' => trim($contenido), 'cargada_en' => null];
        }

        if (! is_array($datos) || ! is_string($datos['clave'] ?? null)) {
            return ['clave' => '', 'cargada_en' => null];
        }

        return [
            'clave' => (string) $datos['clave'],
            'cargada_en' => isset($datos['cargada_en']) ? (string) $datos['cargada_en'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function correspondeAOrganizacion(array $payload, Organizacion $organizacion): bool
    {
        if (! empty($payload['organizacion_identificador'])) {
            return (string) $payload['organizacion_identificador'] === (string) $organizacion->identificador;
        }

        if (! empty($payload['organizacion_id'])) {
            return (int) $payload['organizacion_id'] === (int) $organizacion->id;
        }

        return false;
    }

    private function rutaArchivo(int $organizacionId): string
    {
        return "licencias/org_{$organizacionId}.json";
    }
}
