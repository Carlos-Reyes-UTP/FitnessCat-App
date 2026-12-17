<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Services\LicenciaLocalService;
use App\Modules\Membresias\Services\PlanComercialService;
use App\Modules\Organizacion\Models\Organizacion;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OrganizacionWebController extends Controller
{
    public function __construct(
        private readonly PlanComercialService $planComercial,
        private readonly LicenciaLocalService $licenciaLocalService,
    ) {}

    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $organizacion = Organizacion::with('sedes')->findOrFail($organizacionId);
        $plan = $this->planComercial->resumen($organizacionId);

        return view('organizacion.index', [
            'organizacion' => $organizacion,
            'plan' => $plan,
            'estadoLicencia' => $this->licenciaLocalService->estadoOrganizacion($organizacionId),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'roles.gestionar');
        $organizacion = Organizacion::findOrFail($organizacionId);

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'identificador' => [
                'required',
                'string',
                'max:100',
                'alpha_dash',
                Rule::unique('organizaciones', 'identificador')->ignore($organizacion->id),
            ],
            'moneda' => ['required', 'string', 'size:3'],
            'ruta_logo' => [
                'nullable',
                'string',
                'max:500',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || trim($value) === '') {
                        return;
                    }

                    $ruta = trim($value);
                    if (preg_match('/[\x00-\x1F\x7F\s\\\\]/', $ruta) || str_contains($ruta, '..')) {
                        $fail('La ruta del logo contiene caracteres no permitidos.');

                        return;
                    }

                    if (str_starts_with(strtolower($ruta), 'https://')) {
                        if (filter_var($ruta, FILTER_VALIDATE_URL) === false) {
                            $fail('La URL del logo no es válida.');
                        }

                        return;
                    }

                    if (str_starts_with($ruta, '//') || ! preg_match('/^\/?[a-zA-Z0-9._\/-]+$/', $ruta)) {
                        $fail('La ruta del logo debe ser una URL HTTPS válida o una ruta relativa segura.');
                    }
                },
            ],
        ]);

        $data['identificador'] = strtolower($data['identificador']);
        $data['moneda'] = strtoupper($data['moneda']);
        $data['ruta_logo'] = isset($data['ruta_logo']) && trim($data['ruta_logo']) !== ''
            ? trim($data['ruta_logo'])
            : null;

        $organizacion->update($data);

        return back()->with('exito', 'Datos de la organización actualizados.');
    }
}
