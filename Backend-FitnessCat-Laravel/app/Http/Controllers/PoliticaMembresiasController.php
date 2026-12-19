<?php

namespace App\Http\Controllers;

use App\Modules\Membresias\Services\PoliticaMembresias;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PoliticaMembresiasController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $actor = $request->attributes->get('personal_actual');
        abort_unless($actor->cubrePermiso('precios.cambiar'), 403);

        return response()->json(PoliticaMembresias::consultar($actor->organizacion_id));
    }

    public function update(Request $request): JsonResponse|RedirectResponse
    {
        $actor = $request->attributes->get('personal_actual');
        abort_unless($actor->cubrePermiso('precios.cambiar'), 403);
        if (! $request->is('api/*') && $request->has('matricula')) {
            $request->validate(['matricula' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99']]);
            $request->merge(['matricula_centimos' => (int) round((float) $request->input('matricula') * 100)]);
        }
        $datos = $request->validate([
            'tolerancia_dias' => ['required', 'integer', 'between:0,365'],
            'matricula_tras_dias' => ['present', 'nullable', 'integer', 'between:1,3650'],
            'matricula_centimos' => ['required', 'integer', 'between:0,99999999'],
            'abono_minimo_porcentaje' => ['required', 'integer', 'between:0,100'],
            'plazo_saldo_dias' => ['present', 'nullable', 'integer', 'between:1,3650'],
        ]);
        if ($datos['matricula_centimos'] > 0 && $datos['matricula_tras_dias'] <= $datos['tolerancia_dias']) {
            throw ValidationException::withMessages(['matricula_tras_dias' => 'Indica desde qué día cobrar matrícula. Debe ser posterior a la tolerancia.']);
        }
        if ((int) $datos['matricula_centimos'] === 0) {
            $datos['matricula_tras_dias'] = null;
        }
        $org = $actor->organizacion_id;
        $actual = DB::transaction(function () use ($datos, $org, $actor): object {
            $fila = DB::table('organizaciones')->where('id', $org);
            $antes = (clone $fila)->lockForUpdate()->firstOrFail(PoliticaMembresias::CAMPOS);
            $fila->update($datos);
            $despues = PoliticaMembresias::consultar($org);
            if ($antes != $despues) {
                DB::table('bitacora_auditoria')->insert([
                    'organizacion_id' => $org, 'personal_id' => $actor->id, 'accion' => 'membresia.politica',
                    'entidad' => 'organizaciones', 'entidad_id' => $org, 'registrado_en' => now(),
                    'detalles' => json_encode(compact('antes', 'despues'), JSON_THROW_ON_ERROR),
                ]);
            }

            return $despues;
        }, 3);

        return $request->is('api/*') ? response()->json($actual) : back()->with('exito', 'Reglas guardadas para las próximas membresías.');
    }
}
