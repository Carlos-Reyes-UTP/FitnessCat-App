<?php

namespace App\Modules\Socios\Services;

use App\Modules\Membresias\Models\Membresia;
use App\Modules\Membresias\Models\Plan;
use App\Modules\Membresias\Services\PoliticaMembresias;
use App\Modules\Personal\Models\Personal;
use App\Modules\Socios\Models\Socio;
use App\Modules\Ventas\Services\BitacoraService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ImportacionSocios
{
    public const CAMPOS = ['numero_socio', 'nombre_completo', 'telefono', 'correo', 'fecha_alta', 'plan_id', 'inicio', 'ultimo_dia', 'saldo_soles', 'sesiones_restantes'];

    public function leer(string $archivo): array
    {
        $fp = fopen($archivo, 'rb');
        try {
            $primera = fgets($fp) ?: '';
            $separador = str_contains($primera, ';') ? ';' : ',';
            rewind($fp);
            if (fread($fp, 3) !== "\xEF\xBB\xBF") {
                rewind($fp);
            }
            $campos = fgetcsv($fp, null, $separador, '"', '');
            if ($campos !== self::CAMPOS) {
                throw ValidationException::withMessages(['archivo' => 'Usa la cabecera de la plantilla y guarda el CSV en UTF-8.']);
            }
            $filas = [];
            $n = 1;
            while (($linea = fgetcsv($fp, null, $separador, '"', '')) !== false) {
                $n++;
                if ($linea === [null]) {
                    continue;
                }
                if (count($filas) >= 300) {
                    throw ValidationException::withMessages(['archivo' => 'Máximo 300 socios por archivo. Divide la carga en partes.']);
                }
                if (count($linea) !== count($campos) || ! mb_check_encoding($linea, 'UTF-8') || str_contains(implode('', $linea), "\0")) {
                    throw ValidationException::withMessages(['archivo' => "Fila $n inválida. Revisa las columnas y la codificación UTF-8."]);
                }
                $filas[$n] = array_combine($campos, array_map(static fn ($v) => trim($v) === '' ? null : trim($v), $linea));
            }
            if (! $filas) {
                throw ValidationException::withMessages(['archivo' => 'El archivo está vacío.']);
            }

            return $filas;
        } finally {
            fclose($fp);
        }
    }

    public function revisar(Personal $actor, int $sede, array $filas, bool $confirmar = false): array
    {
        $org = $actor->organizacion_id;
        $hoy = now('America/Lima')->toDateString();
        $planes = Plan::where('organizacion_id', $org)->whereNull('retirado_en')
            ->when($confirmar, fn ($q) => $q->sharedLock())->get()->keyBy('id');
        $existentes = Socio::where('organizacion_id', $org)->whereIn('numero_socio', array_column($filas, 'numero_socio'))->pluck('numero_socio')->flip();
        $vistos = [];
        $errores = [];
        foreach ($filas as $n => $f) {
            $conPlan = $f['plan_id'] !== null;
            $obligatorio = $conPlan ? 'required' : 'prohibited';
            $validador = Validator::make($f, [
                'numero_socio' => ['required', 'string', 'max:50', 'not_regex:/^[=+@-]/'],
                'nombre_completo' => 'required|string|max:255',
                'telefono' => 'nullable|string|max:50', 'correo' => 'nullable|email|max:255',
                'fecha_alta' => "nullable|date_format:Y-m-d|before_or_equal:$hoy",
                'plan_id' => 'nullable|integer|min:1',
                'inicio' => "$obligatorio|nullable|date_format:Y-m-d",
                'ultimo_dia' => "$obligatorio|nullable|date_format:Y-m-d|after_or_equal:inicio|before:9999-12-31",
                'saldo_soles' => [$obligatorio, 'nullable', 'regex:/^\d{1,7}([,.]\d{1,2})?$/'],
                'sesiones_restantes' => 'nullable|integer|min:1',
            ]);
            if ($validador->fails()) {
                $errores[] = "Fila $n · Revisa ".implode(', ', array_keys($validador->failed())).'.';

                continue;
            }
            $numero = $f['numero_socio'];
            if (isset($vistos[$numero]) || $existentes->has($numero)) {
                $errores[] = "Fila $n · Número de socio repetido en el archivo o registrado en este gimnasio.";
            }
            $vistos[$numero] = true;
            $plan = $planes->get($f['plan_id']);
            if ($conPlan) {
                abort_unless($actor->cubrePermiso('membresias.renovar', $sede) && $actor->cubrePermiso('precios.cambiar', $sede), 403);
                if (! $plan) {
                    $errores[] = "Fila $n · Plan no disponible.";

                    continue;
                }
            }
            if (($plan?->sesiones === null && $f['sesiones_restantes'] !== null) ||
                ($plan?->sesiones !== null && (! $f['sesiones_restantes'] || $f['sesiones_restantes'] > $plan->sesiones))) {
                $errores[] = "Fila $n · Revisa las sesiones restantes según el plan.";
            }
            $filas[$n]['saldo'] = (int) round((float) str_replace(',', '.', $f['saldo_soles'] ?? '0') * 100);
            $filas[$n]['plan'] = $plan?->nombre;
            $filas[$n]['hora_inicio'] = $plan?->hora_inicio;
            $filas[$n]['hora_fin'] = $plan?->hora_fin;
        }
        if ($errores) {
            throw ValidationException::withMessages(['archivo' => $errores]);
        }

        return $filas;
    }

    public function confirmar(Personal $actor, int $sede, array $filas): void
    {
        DB::transaction(function () use ($actor, $sede, $filas) {
            $org = $actor->organizacion_id;
            DB::table('organizaciones')->where('id', $org)->lockForUpdate()->firstOrFail();
            if ($this->revisar($actor, $sede, $filas, true) !== $filas) {
                throw ValidationException::withMessages(['archivo' => 'El plan cambió. Vuelve a revisar el archivo.']);
            }
            $hoy = now('America/Lima')->toDateString();
            $reglas = PoliticaMembresias::consultar($org);
            $ids = [];
            foreach ($filas as $f) {
                $socio = Socio::create(['organizacion_id' => $org, 'numero_socio' => $f['numero_socio'], 'nombre_completo' => $f['nombre_completo'],
                    'correo' => $f['correo'], 'telefono' => $f['telefono'], 'fecha_alta' => $f['fecha_alta'] ?? min($f['inicio'] ?? $hoy, $hoy)]);
                $ids[] = $socio->id;
                if (! $f['plan_id']) {
                    continue;
                }
                // Solo se traslada la deuda abierta. Los pagos anteriores pertenecen al sistema de origen.
                $m = new Membresia(['organizacion_id' => $org, 'personal_id' => $actor->id, 'socio_id' => $socio->id, 'sede_id' => $sede,
                    'plan_id' => $f['plan_id'], 'fecha_inicio' => $f['inicio'], 'fin_exclusivo' => Carbon::parse($f['ultimo_dia'], 'America/Lima')->addDay()->toDateString(),
                    'hora_inicio' => $f['hora_inicio'], 'hora_fin' => $f['hora_fin'], 'sesiones' => $f['sesiones_restantes'],
                    'precio_centimos' => $f['saldo'], 'registrado_en' => now(), 'clave_solicitud' => 'csv-'.Str::uuid()]);
                $m->setRelation('pausas', collect());
                $m->forceFill(PoliticaMembresias::condiciones($reglas, null, $f['inicio'], $hoy, $f['saldo'], false) + $m->vigenciaEn($hoy))->save();
                $m->sedesPermitidas()->attach([$sede], ['organizacion_id' => $org]);
            }
            BitacoraService::evento($actor, $sede, 'socios.importacion', 'socios', $ids[0], ['socios' => $ids, 'saldo_centimos' => array_sum(array_column($filas, 'saldo'))]);
        }, 3);
    }
}
