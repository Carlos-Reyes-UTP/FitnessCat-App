<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Services\LicenciaLocalService;
use App\Modules\Membresias\Services\PlanComercialService;
use App\Modules\Organizacion\Models\Organizacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class LicenciaWebController extends Controller
{
    public function __construct(
        private readonly LicenciaLocalService $licenciaLocalService,
        private readonly PlanComercialService $planComercial,
    ) {}

    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('suscripcion.gestionar'), 403);

        $organizacion = Organizacion::findOrFail($organizacionId);

        return view('licencia.index', [
            'organizacion' => $organizacion,
            'estadoLicencia' => $this->licenciaLocalService->estadoOrganizacion($organizacionId),
            'plan' => $this->planComercial->resumen($organizacionId),
        ]);
    }

    public function activar(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('suscripcion.gestionar'), 403);

        $data = $request->validate([
            'clave_licencia' => ['nullable', 'string', 'max:8000'],
            'archivo_licencia' => ['nullable', 'file', 'max:64'],
        ]);

        $clave = '';
        if ($request->hasFile('archivo_licencia') && $request->file('archivo_licencia')?->isValid()) {
            $clave = (string) file_get_contents($request->file('archivo_licencia')->getRealPath());
        } elseif (! empty($data['clave_licencia'])) {
            $clave = (string) $data['clave_licencia'];
        }

        if (trim($clave) === '') {
            return back()
                ->withInput()
                ->withErrors(['clave_licencia' => 'Pega una clave de licencia o selecciona un archivo .lic.']);
        }

        $organizacion = Organizacion::findOrFail($organizacionId);

        try {
            $this->licenciaLocalService->activarClave($organizacion, $clave);
        } catch (InvalidArgumentException $e) {
            return back()
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('licencia.index')
            ->with('exito', 'Licencia verificada sin conexión y activada correctamente.');
    }
}
