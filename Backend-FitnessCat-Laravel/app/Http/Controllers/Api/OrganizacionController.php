<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Membresias\Services\PlanComercialService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrganizacionController extends Controller
{
    public function __construct(private readonly PlanComercialService $planComercial) {}

    public function show(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $organizacion = Organizacion::with(['sedes.areas', 'sedes.almacenes', 'sedes.puntosVenta'])->findOrFail($organizacionId);

        return response()->json([
            ...$organizacion->toArray(),
            'plan' => $this->planComercial->resumen((int) $organizacionId),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'roles.gestionar');
        $organizacion = Organizacion::findOrFail($organizacionId);

        $data = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:255'],
            'identificador' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                'alpha_dash',
                Rule::unique('organizaciones', 'identificador')->ignore($organizacion->id),
            ],
            'moneda' => ['sometimes', 'required', 'string', 'size:3'],
            'ruta_logo' => [
                'nullable',
                'string',
                'max:500',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value)) {
                        return;
                    }

                    $ruta = trim($value);
                    if ($ruta === '') {
                        return;
                    }

                    // Bloquea caracteres de control, espacios, backslashes y path traversal.
                    if (preg_match('/[\x00-\x1F\x7F\s\\\\]/', $ruta) || str_contains($ruta, '..')) {
                        $fail('La ruta del logo contiene caracteres o secuencias no permitidas.');

                        return;
                    }

                    // Permite URLs HTTPS hacia dominios públicos (evita XSS por esquemas y SSRF a red interna).
                    if (str_starts_with(strtolower($ruta), 'https://')) {
                        if (filter_var($ruta, FILTER_VALIDATE_URL) === false) {
                            $fail('La URL del logo no es válida.');

                            return;
                        }

                        $partes = parse_url($ruta);
                        $host = strtolower((string) ($partes['host'] ?? ''));

                        if ($host === '' || isset($partes['user']) || isset($partes['pass'])) {
                            $fail('La URL del logo no es válida.');

                            return;
                        }

                        $hostSinCorchetes = trim($host, '[]');
                        $esHostLocal = $hostSinCorchetes === 'localhost'
                            || str_ends_with($hostSinCorchetes, '.localhost')
                            || str_ends_with($hostSinCorchetes, '.local')
                            || str_ends_with($hostSinCorchetes, '.internal');

                        if ($esHostLocal) {
                            $fail('La URL del logo debe apuntar a un dominio público.');

                            return;
                        }

                        if (filter_var($hostSinCorchetes, FILTER_VALIDATE_IP) !== false
                            && filter_var($hostSinCorchetes, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                            $fail('La URL del logo no puede apuntar a direcciones IP privadas o reservadas.');
                        }

                        return;
                    }

                    // Permite rutas relativas seguras sin esquemas peligrosos ni URLs protocol-relative (//host).
                    if (str_starts_with($ruta, '//') || ! preg_match('/^\/?[a-zA-Z0-9._\/-]+$/', $ruta)) {
                        $fail('La ruta del logo debe ser una URL HTTPS válida o una ruta relativa segura.');
                    }
                },
            ],
        ]);

        if (isset($data['identificador'])) {
            $data['identificador'] = strtolower($data['identificador']);
        }
        if (isset($data['moneda'])) {
            $data['moneda'] = strtoupper($data['moneda']);
        }
        if (array_key_exists('ruta_logo', $data) && is_string($data['ruta_logo'])) {
            $rutaLimpia = trim($data['ruta_logo']);
            $data['ruta_logo'] = $rutaLimpia === '' ? null : $rutaLimpia;
        }

        $organizacion->update($data);

        return response()->json($organizacion->fresh('sedes'));
    }
}
