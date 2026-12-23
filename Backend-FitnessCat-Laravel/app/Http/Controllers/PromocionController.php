<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PromocionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->autorizarAlgunPermiso($request, ['precios.cambiar', 'membresias.renovar']);

        return response()->json(DB::table('promociones')->where('organizacion_id', $request->attributes->get('organizacion_actual_id'))
            ->whereNull('retirada_en')->where('hasta', '>=', $this->hoyLima())->orderBy('desde')->get());
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $this->autorizarPermiso($request, 'precios.cambiar');
        $org = $request->attributes->get('organizacion_actual_id');
        $datos = $request->validate([
            'plan_id' => ['required', 'integer', Rule::exists('planes', 'id')->where('organizacion_id', $org)->whereNull('retirado_en')],
            'nombre' => ['required', 'string', 'max:80'],
            'tipo' => ['required', Rule::in(['porcentaje', 'fijo'])],
            'valor' => ['required_without:importe', 'nullable', 'integer', 'min:1', $request->input('tipo') === 'porcentaje' ? 'max:100' : 'max:2147483647'],
            'importe' => ['nullable', 'prohibits:valor', Rule::prohibitedIf(fn (): bool => $request->input('tipo') !== 'fijo'), 'regex:/^\d{1,8}([.,]\d{1,2})?$/'],
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde', 'after_or_equal:'.$this->hoyLima()],
        ], [
            'importe.regex' => 'Ingresa un importe en soles con hasta dos decimales, entre 0.01 y 21474836.47.',
        ]);
        if ($datos['tipo'] === 'fijo' && $request->filled('importe')) {
            $normalizado = str_replace(',', '.', trim((string) $datos['importe']));
            [$soles, $frac] = array_pad(explode('.', $normalizado, 2), 2, '');
            $centimos = (int) $soles * 100 + (int) str_pad($frac, 2, '0');
            if ($centimos < 1 || $centimos > 2147483647) {
                throw ValidationException::withMessages(['importe' => 'Ingresa un importe entre S/ 0.01 y S/ 21474836.47.']);
            }
            $datos['valor'] = $centimos;
        }
        unset($datos['importe']);
        $id = DB::table('promociones')->insertGetId($datos + [
            'organizacion_id' => $org, 'personal_id' => $request->attributes->get('personal_actual')->id,
        ]);

        return $request->is('api/*') ? response()->json(['id' => $id], 201) : back()->with('exito', 'Promoción creada.');
    }

    public function retirar(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->autorizarPermiso($request, 'precios.cambiar');
        $cambios = DB::table('promociones')->where('organizacion_id', $request->attributes->get('organizacion_actual_id'))
            ->where('id', $id)->whereNull('retirada_en')->update(['retirada_en' => now()]);
        abort_unless($cambios, 404);

        return $request->is('api/*') ? response()->json(['id' => $id]) : back()->with('exito', 'Promoción retirada.');
    }
}
