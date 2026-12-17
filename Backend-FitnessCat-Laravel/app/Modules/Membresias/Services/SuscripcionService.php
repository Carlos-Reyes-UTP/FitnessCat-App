<?php

namespace App\Modules\Membresias\Services;

use App\Modules\Membresias\Models\ContratoServicio;
use App\Modules\Membresias\Models\LicenciaLocal;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Models\PeriodoServicio;
use App\Modules\Personal\Models\Personal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class SuscripcionService
{
    public function __construct(private readonly LicenciaFirmaService $firmaService) {}

    /**
     * @return Collection<int, OfertaComercial>
     */
    public function listarOfertas(): Collection
    {
        return OfertaComercial::with('funciones')
            ->orderBy('modalidad')
            ->orderBy('mensualidad_centimos')
            ->get();
    }

    public function listarContratos(int $organizacionId, Personal $personalActual, int $porPagina = 10): LengthAwarePaginator
    {
        $query = ContratoServicio::with(['sede', 'ofertaInicial.funciones', 'periodos.oferta', 'licenciaLocal'])
            ->where('organizacion_id', $organizacionId);

        if (! $personalActual->tieneAccesoATodasLasSedes()) {
            $sedesPermitidas = $personalActual->sedeIdsPermitidas();
            $query->where(static function ($q) use ($sedesPermitidas): void {
                $q->whereNull('sede_id')
                    ->orWhereIn('sede_id', $sedesPermitidas);
            });
        }

        return $query->orderByDesc('id')->paginate($porPagina)->withQueryString();
    }

    public function obtenerContrato(int $organizacionId, int $contratoId): ContratoServicio
    {
        return ContratoServicio::with([
            'organizacion',
            'sede',
            'ofertaInicial.funciones',
            'periodos.oferta.funciones',
            'periodos.registradoPor',
            'licenciaLocal',
        ])
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($contratoId);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function crearContrato(int $organizacionId, array $data, string $hoy): ContratoServicio
    {
        $modalidad = (string) $data['modalidad'];

        if ($modalidad === 'local' && empty($data['sede_id'])) {
            throw new InvalidArgumentException('La modalidad local requiere sede_id.');
        }

        if ($modalidad === 'nube' && ! empty($data['sede_id'])) {
            throw new InvalidArgumentException('La modalidad nube no debe incluir sede_id.');
        }

        $oferta = OfertaComercial::findOrFail((int) $data['oferta_inicial_id']);
        if ($oferta->modalidad !== $modalidad) {
            throw new InvalidArgumentException('La oferta seleccionada no coincide con la modalidad del contrato.');
        }

        // Unicidad del diccionario: un contrato en nube por organización y un contrato local por sede.
        $yaExiste = ContratoServicio::where('organizacion_id', $organizacionId)
            ->where('modalidad', $modalidad)
            ->when(
                $modalidad === 'local',
                static fn ($q) => $q->where('sede_id', (int) $data['sede_id'])
            )
            ->exists();

        if ($yaExiste) {
            throw new InvalidArgumentException(
                $modalidad === 'nube'
                    ? 'La organización ya tiene un contrato en la nube.'
                    : 'La sede ya tiene un contrato local.'
            );
        }

        $fundador = ($modalidad === 'nube' && ! empty($data['fundador'])) ? 1 : 0;
        $inicioPrueba = Carbon::parse($data['inicio_prueba'] ?? $hoy);
        $finPruebaExclusivo = $inicioPrueba->copy()->addDays((int) ($data['dias_prueba'] ?? 14));

        $contrato = ContratoServicio::create([
            'organizacion_id' => $organizacionId,
            'modalidad' => $modalidad,
            'sede_id' => $data['sede_id'] ?? null,
            'oferta_inicial_id' => $oferta->id,
            'inicio_prueba' => $inicioPrueba->toDateString(),
            'fin_prueba_exclusivo' => $finPruebaExclusivo->toDateString(),
            'fundador' => $fundador,
        ]);

        return $contrato->load(['sede', 'ofertaInicial.funciones']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function registrarPeriodo(ContratoServicio $contrato, array $data, int $usuarioId): PeriodoServicio
    {
        $oferta = OfertaComercial::findOrFail((int) $data['oferta_id']);
        if ($oferta->modalidad !== $contrato->modalidad) {
            throw new InvalidArgumentException('La oferta no corresponde a la modalidad del contrato.');
        }

        // Los periodos de un mismo contrato no pueden solaparse.
        $solapado = PeriodoServicio::where('contrato_id', $contrato->id)
            ->where('fecha_inicio', '<', $data['fin_exclusivo'])
            ->where('fin_exclusivo', '>', $data['fecha_inicio'])
            ->exists();

        if ($solapado) {
            $ultimoFin = PeriodoServicio::where('contrato_id', $contrato->id)->max('fin_exclusivo');

            throw new InvalidArgumentException(
                'El periodo se solapa con otro ya registrado. El siguiente periodo libre empieza el '.$ultimoFin.'.'
            );
        }

        // Los importes de suscripción se toman exclusivamente de la oferta oficial en servidor.
        return PeriodoServicio::create([
            'contrato_id' => $contrato->id,
            'modalidad' => $contrato->modalidad,
            'oferta_id' => $oferta->id,
            'fecha_inicio' => $data['fecha_inicio'],
            'fin_exclusivo' => $data['fin_exclusivo'],
            'dia_facturacion' => (int) $data['dia_facturacion'],
            'alta_centimos' => $oferta->alta_centimos,
            'cuota_centimos' => $oferta->mensualidad_centimos,
            'moneda' => $oferta->moneda,
            'comprobante' => trim((string) $data['comprobante']),
            'registrado_por' => $usuarioId,
            'registrado_en' => now()->toDateTimeString(),
        ]);
    }

    public function cancelarContrato(ContratoServicio $contrato, ?string $fechaCancelacion, string $hoy): ContratoServicio
    {
        if ($contrato->fecha_cancelacion !== null) {
            throw new InvalidArgumentException('El contrato ya tiene una cancelación registrada.');
        }

        // Solo deja de renovarse: los meses ya pagados (periodos_servicio) se conservan.
        $contrato->update([
            'fecha_cancelacion' => $fechaCancelacion ?: $hoy,
        ]);

        return $contrato->fresh(['sede', 'ofertaInicial.funciones', 'periodos', 'licenciaLocal']);
    }

    /**
     * Registra o actualiza la licencia local del contrato y genera la clave Ed25519 firmada.
     *
     * @return array{licencia: LicenciaLocal, clave_firmada: string, expira_en: string, payload: array<string, mixed>}
     */
    public function emitirLicenciaLocal(ContratoServicio $contrato, string $identificadorInstalacion, int $numeroVersion): array
    {
        if ($contrato->modalidad !== 'local') {
            throw new InvalidArgumentException('Solo los contratos locales emiten licencia local.');
        }

        $licencia = LicenciaLocal::updateOrCreate(
            ['contrato_id' => $contrato->id],
            [
                'modalidad' => 'local',
                'identificador_instalacion' => trim($identificadorInstalacion),
                'numero_version' => $numeroVersion,
                'emitida_en' => now()->toDateTimeString(),
            ]
        );

        $contrato->loadMissing(['organizacion', 'ofertaInicial.funciones', 'periodos.oferta.funciones']);
        $contrato->setRelation('licenciaLocal', $licencia);

        return $this->construirResultadoLicencia($contrato, $licencia);
    }

    /**
     * Reconstruye la clave firmada de un contrato que ya posee licencia local emitida.
     *
     * @return array{licencia: LicenciaLocal, clave_firmada: string, expira_en: string, payload: array<string, mixed>}|null
     */
    public function generarClaveFirmadaParaContrato(ContratoServicio $contrato): ?array
    {
        if (! $contrato->licenciaLocal || $contrato->modalidad !== 'local') {
            return null;
        }

        $contrato->loadMissing(['organizacion', 'ofertaInicial.funciones', 'periodos.oferta.funciones']);

        return $this->construirResultadoLicencia($contrato, $contrato->licenciaLocal);
    }

    public function calcularVigenciaHasta(ContratoServicio $contrato): string
    {
        $contrato->loadMissing(['periodos']);
        $ultimoPeriodo = $contrato->periodos->sortByDesc('fin_exclusivo')->first();

        if ($ultimoPeriodo) {
            return $ultimoPeriodo->fin_exclusivo->copy()->subDay()->toDateString();
        }

        return $contrato->fin_prueba_exclusivo->copy()->subDay()->toDateString();
    }

    /**
     * @return array{licencia: LicenciaLocal, clave_firmada: string, expira_en: string, payload: array<string, mixed>}
     */
    private function construirResultadoLicencia(ContratoServicio $contrato, LicenciaLocal $licencia): array
    {
        $ultimoPeriodo = $contrato->periodos->sortByDesc('fin_exclusivo')->first();
        $ofertaVigente = $ultimoPeriodo?->oferta ?? $contrato->ofertaInicial;
        $expiraEn = $this->calcularVigenciaHasta($contrato);

        $payload = [
            'organizacion_id' => (int) $contrato->organizacion_id,
            'organizacion_identificador' => (string) ($contrato->organizacion?->identificador ?? ''),
            'contrato_id' => (int) $contrato->id,
            'identificador_instalacion' => $licencia->identificador_instalacion,
            'numero_version' => (int) $licencia->numero_version,
            'nivel' => (string) ($ofertaVigente?->nivel ?? 'basico'),
            'funciones' => $ofertaVigente?->funciones?->pluck('funcion')->values()->all() ?? [],
            'emitida_en' => $licencia->emitida_en,
            'expira_en' => $expiraEn,
        ];

        return [
            'licencia' => $licencia,
            'clave_firmada' => $this->firmaService->firmar($payload),
            'expira_en' => $expiraEn,
            'payload' => $payload,
        ];
    }
}
