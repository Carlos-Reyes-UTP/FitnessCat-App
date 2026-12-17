<?php

namespace App\Modules\Membresias\Services;

use App\Modules\Membresias\Models\ContratoServicio;
use App\Modules\Membresias\Models\PeriodoServicio;
use App\Modules\Organizacion\Models\Organizacion;
use Illuminate\Support\Carbon;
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

        Storage::disk('local')->put(
            $this->rutaArchivo($organizacion->id),
            json_encode([
                'clave' => $claveLimpia,
                'cargada_en' => now()->toIso8601String(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        );

        return $this->estadoOrganizacion($organizacion->id);
    }

    /**
     * Devuelve el payload de la licencia firmada si existe y sigue vigente hoy.
     *
     * @return array<string, mixed>|null
     */
    public function licenciaFirmadaVigente(int $organizacionId): ?array
    {
        $archivo = $this->leerArchivoLicencia($organizacionId);
        if ($archivo === null) {
            return null;
        }

        $verificacion = $this->firmaService->verificar($archivo['clave']);
        if (! $verificacion['valida']) {
            return null;
        }

        $payload = $verificacion['payload'];
        $organizacion = Organizacion::find($organizacionId);
        if ($organizacion && ! $this->correspondeAOrganizacion($payload, $organizacion)) {
            return null;
        }

        $hoy = Carbon::now(self::ZONA_HORARIA_NEGOCIO)->toDateString();
        $expiraEn = (string) ($payload['expira_en'] ?? '');

        if ($expiraEn === '' || $hoy > $expiraEn) {
            return null;
        }

        return $payload;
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
            'funciones' => [],
            'identificador_instalacion' => null,
            'numero_version' => null,
            'emitida_en' => null,
            'clave' => null,
            'error_firma' => null,
            'version_app' => config('fitnesscat.version'),
        ];

        $archivo = $this->leerArchivoLicencia($organizacionId);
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
            $organizacion = Organizacion::find($organizacionId);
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
                'funciones' => array_values(array_map('strval', $payload['funciones'] ?? [])),
                'identificador_instalacion' => (string) ($payload['identificador_instalacion'] ?? ''),
                'numero_version' => (int) ($payload['numero_version'] ?? 1),
                'emitida_en' => $payload['emitida_en'] ?? null,
                'clave' => $archivo['clave'],
            ]);
        }

        $contratos = ContratoServicio::with(['ofertaInicial.funciones', 'periodos.oferta.funciones', 'licenciaLocal'])
            ->where('organizacion_id', $organizacionId)
            ->orderByDesc('id')
            ->get();

        if ($contratos->isEmpty()) {
            return $base;
        }

        foreach ($contratos as $contrato) {
            /** @var PeriodoServicio|null $periodoActivo */
            $periodoActivo = $contrato->periodos->first(
                static fn (PeriodoServicio $p): bool => $p->fecha_inicio->toDateString() <= $hoy
                    && $p->fin_exclusivo->toDateString() > $hoy
            );

            if ($periodoActivo && $periodoActivo->oferta) {
                $expiraEn = $periodoActivo->fin_exclusivo->copy()->subDay()->toDateString();
                $diasRestantes = (int) Carbon::parse($hoy)->diffInDays(Carbon::parse($expiraEn), false);
                $porVencer = $diasRestantes <= $umbralDias;

                return array_merge($base, [
                    'estado' => $porVencer ? 'por_vencer' : 'vigente',
                    'dias_restantes' => $diasRestantes,
                    'expira_en' => $expiraEn,
                    'aviso_vencimiento_proximo' => $porVencer,
                    'nivel' => $periodoActivo->oferta->nivel,
                    'funciones' => $periodoActivo->oferta->funciones->pluck('funcion')->values()->all(),
                    'identificador_instalacion' => $contrato->licenciaLocal?->identificador_instalacion,
                    'numero_version' => $contrato->licenciaLocal?->numero_version,
                    'emitida_en' => $contrato->licenciaLocal?->emitida_en,
                ]);
            }

            $pruebaVigente = ($contrato->fecha_cancelacion === null || $contrato->fecha_cancelacion->toDateString() > $hoy)
                && $contrato->inicio_prueba->toDateString() <= $hoy
                && $contrato->fin_prueba_exclusivo->toDateString() > $hoy;

            if ($pruebaVigente && $contrato->ofertaInicial) {
                $expiraEn = $contrato->fin_prueba_exclusivo->copy()->subDay()->toDateString();
                $diasRestantes = (int) Carbon::parse($hoy)->diffInDays(Carbon::parse($expiraEn), false);

                return array_merge($base, [
                    'estado' => 'prueba',
                    'dias_restantes' => $diasRestantes,
                    'expira_en' => $expiraEn,
                    'aviso_vencimiento_proximo' => $diasRestantes <= $umbralDias,
                    'nivel' => $contrato->ofertaInicial->nivel,
                    'funciones' => $contrato->ofertaInicial->funciones->pluck('funcion')->values()->all(),
                    'identificador_instalacion' => $contrato->licenciaLocal?->identificador_instalacion,
                    'numero_version' => $contrato->licenciaLocal?->numero_version,
                    'emitida_en' => $contrato->licenciaLocal?->emitida_en,
                ]);
            }
        }

        $ultimoContrato = $contratos->first();
        $ultimoPeriodo = $ultimoContrato?->periodos->sortByDesc('fin_exclusivo')->first();
        $expiraEn = $ultimoPeriodo
            ? $ultimoPeriodo->fin_exclusivo->copy()->subDay()->toDateString()
            : $ultimoContrato?->fin_prueba_exclusivo?->copy()->subDay()->toDateString();

        return array_merge($base, [
            'estado' => 'vencida',
            'modo_solo_lectura' => $esLocal,
            'expira_en' => $expiraEn,
            'dias_restantes' => $expiraEn ? (int) Carbon::parse($hoy)->diffInDays(Carbon::parse($expiraEn), false) : null,
            'nivel' => $ultimoContrato?->ofertaInicial?->nivel,
            'identificador_instalacion' => $ultimoContrato?->licenciaLocal?->identificador_instalacion,
            'numero_version' => $ultimoContrato?->licenciaLocal?->numero_version,
            'emitida_en' => $ultimoContrato?->licenciaLocal?->emitida_en,
        ]);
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
            return null;
        }

        try {
            $datos = json_decode($contenido, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return ['clave' => trim($contenido), 'cargada_en' => null];
        }

        if (! is_array($datos) || empty($datos['clave'])) {
            return null;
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
