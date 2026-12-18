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
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SuscripcionService
{
    public function __construct(
        private readonly LicenciaFirmaService $firmaService,
        private readonly LicenciaLocalService $licencias,
    ) {}

    public function revisarVencimientoSaas(int $organizacionId): string
    {
        if (config('fitnesscat.modalidad') !== 'nube') {
            throw new InvalidArgumentException('La revisión de suscripciones requiere modalidad Nube.');
        }

        return DB::transaction(function () use ($organizacionId): string {
            $contrato = ContratoServicio::where('organizacion_id', $organizacionId)
                ->where('modalidad', 'nube')->lockForUpdate()->first();
            if (! $contrato) {
                return 'Sin contrato en Nube.';
            }

            $this->actualizarVigencia($contrato);
            $fecha = $contrato->revisado_saas_en->copy()->timezone(PlanComercialService::ZONA_HORARIA_NEGOCIO)->toDateString();
            $aviso = $contrato->aviso_saas ? ' · Vencimiento próximo' : '';
            $fin = $contrato->vigencia_saas_hasta?->toDateString() ?? 'sin cobertura';

            return "Contrato #{$contrato->id} al {$fecha} · {$contrato->estado_saas} · {$fin}{$aviso}";
        });
    }

    /** El llamador mantiene el bloqueo del contrato hasta confirmar el pago o la revisión. */
    private function actualizarVigencia(ContratoServicio $contrato): void
    {
        if ($contrato->modalidad !== 'nube' || config('fitnesscat.modalidad') !== 'nube') {
            return;
        }

        $ahora = now();
        $hoy = $ahora->copy()->timezone(PlanComercialService::ZONA_HORARIA_NEGOCIO)->toDateString();
        $contrato->load('periodos');
        $estado = $this->licencias->estadoContrato($contrato, $hoy, false);
        $contrato->forceFill([
            'estado_saas' => $estado['estado'],
            'vigencia_saas_hasta' => $estado['expira_en'],
            'aviso_saas' => $estado['aviso_vencimiento_proximo'],
            'revisado_saas_en' => $ahora,
        ])->save();
    }

    public function habilitarRenovacion(ContratoServicio $contrato): void
    {
        DB::transaction(function () use ($contrato): void {
            $actual = ContratoServicio::lockForUpdate()->findOrFail($contrato->id);
            $actual->update(['fecha_cancelacion' => null]);
            $this->actualizarVigencia($actual);
        }, 3);
    }

    /**
     * @return Collection<int, OfertaComercial>
     */
    public function listarOfertas(): Collection
    {
        return OfertaComercial::with('funciones')
            ->whereRaw('revision = (select max(o.revision) from ofertas_comerciales o where o.modalidad = ofertas_comerciales.modalidad and o.nivel = ofertas_comerciales.nivel)')
            ->orderBy('modalidad')
            ->orderBy('mensualidad_centimos')
            ->get();
    }

    public function listarContratos(int $organizacionId, Personal $personalActual, int $porPagina = 10): LengthAwarePaginator
    {
        $query = ContratoServicio::with(['sede', 'ofertaInicial.funciones', 'ofertaRenovacion', 'periodos.oferta', 'licenciaLocal'])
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
            'ofertaRenovacion',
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
        return DB::transaction(function () use ($organizacionId, $data, $hoy) {
            DB::table('organizaciones')->where('id', $organizacionId)->lockForUpdate()->first();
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
        }, 3);
    }

    private const SIN_CAMBIO = ['oferta_renovacion_id' => null, 'cambio_solicitado_en' => null, 'cambio_solicitado_por' => null];

    private function esAnterior(OfertaComercial $oferta): bool
    {
        return OfertaComercial::where('modalidad', $oferta->modalidad)->where('nivel', $oferta->nivel)
            ->where('revision', '>', $oferta->revision)->exists();
    }

    public function cambiarRenovacion(ContratoServicio $contrato, int $ofertaId, int $usuarioId, bool $retirar): void
    {
        DB::transaction(function () use ($contrato, $ofertaId, $usuarioId, $retirar): void {
            $actual = ContratoServicio::lockForUpdate()->findOrFail($contrato->id);
            if ($retirar) {
                if ($actual->oferta_renovacion_id !== $ofertaId) {
                    throw new InvalidArgumentException('El cambio ya no está pendiente. Actualiza el contrato.');
                }
                $actual->forceFill(self::SIN_CAMBIO)->save();

                return;
            }
            if ($actual->fecha_cancelacion || $actual->oferta_renovacion_id) {
                throw new InvalidArgumentException('Comprueba que la renovación esté habilitada y sin cambios pendientes.');
            }
            $destino = OfertaComercial::findOrFail($ofertaId);
            $origen = $actual->periodos()->orderByDesc('fin_exclusivo')->first()?->oferta_id ?? $actual->oferta_inicial_id;
            if ($destino->modalidad !== $actual->modalidad || $ofertaId === $origen || $this->esAnterior($destino)) {
                throw new InvalidArgumentException('Selecciona una oferta diferente y vigente de la misma modalidad.');
            }
            $actual->forceFill(['oferta_renovacion_id' => $ofertaId, 'cambio_solicitado_en' => now(), 'cambio_solicitado_por' => $usuarioId])->save();
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function registrarPeriodo(ContratoServicio $contrato, array $data, int $usuarioId): PeriodoServicio
    {
        return DB::transaction(function () use ($contrato, $data, $usuarioId) {
            $contrato = ContratoServicio::lockForUpdate()->findOrFail($contrato->id);
            if ($contrato->fecha_cancelacion && $data['fecha_inicio'] >= $contrato->fecha_cancelacion->toDateString()) {
                throw new InvalidArgumentException('El contrato está cancelado. Reactívalo antes de renovarlo.');
            }
            $oferta = OfertaComercial::findOrFail((int) $data['oferta_id']);
            if ($oferta->modalidad !== $contrato->modalidad) {
                throw new InvalidArgumentException('La oferta no corresponde a la modalidad del contrato.');
            }

            $anterior = $contrato->periodos()->orderByDesc('fin_exclusivo')->first();
            $origen = $anterior?->oferta_id ?? $contrato->oferta_inicial_id;
            if ($contrato->oferta_renovacion_id && $contrato->oferta_renovacion_id !== $oferta->id) {
                throw new InvalidArgumentException('La oferta no coincide con el cambio pendiente de la próxima renovación.');
            }
            if (($anterior && $data['fecha_inicio'] < $anterior->fin_exclusivo->toDateString())
                || ($oferta->id !== $origen && $data['fecha_inicio'] < $contrato->siguienteInicio())) {
                throw new InvalidArgumentException('El cambio de plan solo puede comenzar al renovar, desde el '.$contrato->siguienteInicio().'.');
            }
            if (! $contrato->oferta_renovacion_id && $this->esAnterior($oferta)) {
                throw new InvalidArgumentException('La tarifa cambió. Actualiza el catálogo antes de registrar la renovación.');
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
            $periodo = PeriodoServicio::create([
                'contrato_id' => $contrato->id,
                'modalidad' => $contrato->modalidad,
                'oferta_id' => $oferta->id,
                'fecha_inicio' => $data['fecha_inicio'],
                'fin_exclusivo' => $data['fin_exclusivo'],
                'dia_facturacion' => (int) $data['dia_facturacion'],
                'alta_centimos' => $anterior ? 0 : $oferta->alta_centimos,
                'cuota_centimos' => $oferta->mensualidad_centimos,
                'moneda' => $oferta->moneda,
                'comprobante' => trim((string) $data['comprobante']),
                'registrado_por' => $usuarioId,
                'registrado_en' => now()->toDateTimeString(),
            ]);
            if ($contrato->oferta_renovacion_id) {
                $contrato->forceFill(self::SIN_CAMBIO)->save();
            }
            $this->actualizarVigencia($contrato);

            return $periodo;
        }, 3);
    }

    public function cancelarContrato(ContratoServicio $contrato, ?string $fechaCancelacion, string $hoy): ContratoServicio
    {
        return DB::transaction(function () use ($contrato, $fechaCancelacion, $hoy) {
            $contrato = ContratoServicio::lockForUpdate()->findOrFail($contrato->id);
            if ($contrato->fecha_cancelacion !== null) {
                throw new InvalidArgumentException('El contrato ya tiene una cancelación registrada.');
            }

            // Solo deja de renovarse: los meses ya pagados (periodos_servicio) se conservan.
            $contrato->forceFill(self::SIN_CAMBIO + ['fecha_cancelacion' => $fechaCancelacion ?: $hoy])->save();
            $this->actualizarVigencia($contrato);

            return $contrato->fresh(['sede', 'ofertaInicial.funciones', 'periodos', 'licenciaLocal']);
        }, 3);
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

        return DB::transaction(function () use ($contrato, $identificadorInstalacion, $numeroVersion) {
            $contrato = ContratoServicio::lockForUpdate()->findOrFail($contrato->id);
            if ($contrato->licenciaLocal && $numeroVersion <= $contrato->licenciaLocal->numero_version) {
                throw new InvalidArgumentException('Incrementa la versión para emitir una nueva licencia.');
            }
            if (LicenciaLocal::where('identificador_instalacion', trim($identificadorInstalacion))->where('contrato_id', '!=', $contrato->id)->exists()) {
                throw new InvalidArgumentException('La instalación ya está vinculada a otro contrato.');
            }
            $licencia = LicenciaLocal::updateOrCreate(
                ['contrato_id' => $contrato->id],
                [
                    'modalidad' => 'local',
                    'identificador_instalacion' => trim($identificadorInstalacion),
                    'numero_version' => $numeroVersion, 'revocada_en' => null,
                    'emitida_en' => now()->toDateTimeString(),
                ]
            );

            $contrato->loadMissing(['organizacion', 'ofertaInicial.funciones', 'periodos.oferta.funciones']);
            $contrato->setRelation('licenciaLocal', $licencia);

            $resultado = $this->construirResultadoLicencia($contrato, $licencia);
            $licencia->update(['clave_firmada' => $resultado['clave_firmada']]);

            return $resultado;
        }, 3);
    }

    /**
     * Devuelve la clave original sin recalcular condiciones ni firmar de nuevo.
     *
     * @return array{licencia: LicenciaLocal, clave_firmada: string, expira_en: string, payload: array<string, mixed>}|null
     */
    public function generarClaveFirmadaParaContrato(ContratoServicio $contrato): ?array
    {
        if (! $contrato->licenciaLocal || $contrato->modalidad !== 'local') {
            return null;
        }

        $licencia = $contrato->licenciaLocal;
        if ($licencia->revocada_en || ! $licencia->clave_firmada) {
            return null;
        }
        $verificacion = $this->firmaService->verificar($licencia->clave_firmada);
        if (! $verificacion['valida']) {
            return null;
        }
        $payload = $verificacion['payload'];

        return ['licencia' => $licencia, 'clave_firmada' => $licencia->clave_firmada, 'expira_en' => $payload['expira_en'], 'payload' => $payload];
    }

    private function periodoActual(ContratoServicio $contrato): ?PeriodoServicio
    {
        $hoy = now('America/Lima')->toDateString();

        return $contrato->periodos->first(fn ($p) => $p->fecha_inicio->toDateString() <= $hoy && $p->fin_exclusivo->toDateString() > $hoy);
    }

    public function calcularVigenciaHasta(ContratoServicio $contrato): string
    {
        $contrato->loadMissing(['periodos']);
        $ultimoPeriodo = $this->periodoActual($contrato);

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
        $ultimoPeriodo = $this->periodoActual($contrato);
        $ofertaVigente = $ultimoPeriodo?->oferta ?? $contrato->ofertaInicial;
        $expiraEn = $this->calcularVigenciaHasta($contrato);

        $hoy = now('America/Lima')->toDateString();
        if (! $ultimoPeriodo && ($contrato->inicio_prueba->toDateString() > $hoy || $expiraEn < $hoy || ($contrato->fecha_cancelacion && $contrato->fecha_cancelacion->toDateString() <= $hoy))) {
            throw new InvalidArgumentException('No existe un periodo vigente ni una prueba activa.');
        }

        $payload = [
            'organizacion_id' => (int) $contrato->organizacion_id,
            'organizacion_identificador' => (string) ($contrato->organizacion?->identificador ?? ''),
            'contrato_id' => (int) $contrato->id,
            'identificador_instalacion' => $licencia->identificador_instalacion,
            'numero_version' => (int) $licencia->numero_version,
            'limites' => $ofertaVigente->limites(),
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
