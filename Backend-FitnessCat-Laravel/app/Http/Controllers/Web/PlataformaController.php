<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Models\PeriodoServicio;
use App\Modules\Membresias\Services\SuscripcionService;
use App\Modules\Organizacion\Models\Organizacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlataformaController extends Controller
{
    public function __construct(private readonly SuscripcionService $servicio) {}

    public function index(Request $request): View
    {
        $hoy = $this->hoyLima();
        $busqueda = trim($request->string('q')->toString());
        $pagados = PeriodoServicio::where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy);

        return view('plataforma.index', [
            'organizaciones' => Organizacion::with(['sedes', 'contratosServicio.ofertaInicial', 'contratosServicio.ofertaRenovacion', 'contratosServicio.licenciaLocal', 'contratosServicio.periodos.oferta'])
                ->when($busqueda !== '', fn ($q) => $q->where('nombre', 'ilike', "%{$busqueda}%")->orWhere('identificador', 'ilike', "%{$busqueda}%"))
                ->orderBy('nombre')->paginate(12)->withQueryString(),
            'ofertas' => $this->servicio->listarOfertas()->sortByDesc('revision')->unique(fn ($o) => $o->modalidad.'-'.$o->nivel),
            'total' => Organizacion::count(), 'suspendidas' => Organizacion::whereNotNull('suspendida_en')->count(),
            'cuotas' => $pagados->selectRaw('moneda, sum(cuota_centimos) as total')->groupBy('moneda')->get(),
            'hoy' => $hoy, 'busqueda' => $busqueda,
        ]);
    }

    public function estado(Request $request, Organizacion $organizacion): RedirectResponse
    {
        $request->validate(['suspender' => ['required', 'boolean']]);
        $organizacion->forceFill(['suspendida_en' => $request->boolean('suspender') ? now() : null])->save();

        return back()->with('exito', 'Estado de la organización actualizado.');
    }

    public function contrato(Request $request, Organizacion $organizacion): RedirectResponse
    {
        $datos = $request->validate(['oferta_inicial_id' => ['required', 'integer', 'exists:ofertas_comerciales,id'],
            'sede_id' => ['nullable', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacion->id)]]);
        $datos['modalidad'] = OfertaComercial::findOrFail($datos['oferta_inicial_id'])->modalidad;
        try {
            $this->servicio->crearContrato($organizacion->id, $datos, $this->hoyLima());
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('exito', 'Contrato registrado.');
    }

    public function renovar(Organizacion $organizacion, int $contrato): RedirectResponse
    {
        $actual = $this->servicio->obtenerContrato($organizacion->id, $contrato);
        $this->servicio->habilitarRenovacion($actual);

        return back()->with('exito', 'Renovación habilitada. Se conservan los periodos y la fecha original de prueba.');
    }

    public function cambio(Request $request, Organizacion $organizacion, int $contrato): RedirectResponse
    {
        $actual = $this->servicio->obtenerContrato($organizacion->id, $contrato);
        $datos = $request->validate(['oferta_id' => ['required', 'integer', 'exists:ofertas_comerciales,id']]);
        $retirar = $request->isMethod('delete');
        try {
            $this->servicio->cambiarRenovacion($actual, (int) $datos['oferta_id'], $request->user()->id, $retirar);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('exito', $retirar ? 'Cambio pendiente retirado.' : 'Cambio reservado para la próxima renovación, sin modificar la cobertura actual.');
    }

    public function periodo(Request $request, Organizacion $organizacion, int $contrato): RedirectResponse
    {
        $actual = $this->servicio->obtenerContrato($organizacion->id, $contrato);
        $datos = $request->validate(['oferta_id' => ['required', 'integer', 'exists:ofertas_comerciales,id'],
            'fecha_inicio' => ['required', 'date_format:Y-m-d'], 'fin_exclusivo' => ['required', 'date_format:Y-m-d', 'after:fecha_inicio'],
            'comprobante' => ['required', 'string', 'max:120', 'unique:periodos_servicio,comprobante']]);
        $datos['dia_facturacion'] = (int) substr($datos['fecha_inicio'], -2);
        try {
            $this->servicio->registrarPeriodo($actual, $datos, $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('exito', 'Periodo pagado registrado.');
    }

    public function emitir(Request $request, Organizacion $organizacion, int $contrato): StreamedResponse|RedirectResponse
    {
        $actual = $this->servicio->obtenerContrato($organizacion->id, $contrato);
        $datos = $request->validate(['instalacion' => ['required', 'string', 'max:120'], 'version' => ['required', 'integer', 'min:1', 'max:2147483647']]);
        try {
            $resultado = $this->servicio->emitirLicenciaLocal($actual, $datos['instalacion'], $datos['version']);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response()->streamDownload(static function () use ($resultado) {
            echo $resultado['clave_firmada'];
        }, "fitnesscat-{$contrato}.lic", ['Cache-Control' => 'private, no-store']);
    }

    public function revocar(Organizacion $organizacion, int $contrato): RedirectResponse
    {
        $actual = $this->servicio->obtenerContrato($organizacion->id, $contrato);
        $actual->licenciaLocal()->firstOrFail()->update(['revocada_en' => now(), 'clave_firmada' => null]);

        return back()->with('exito', 'Descarga revocada. Las copias sin conexión conservan su fecha de vencimiento.');
    }

    public function revision(Request $request, OfertaComercial $oferta): RedirectResponse
    {
        $datos = $request->validate(['alta_centimos' => ['required', 'integer', 'min:0'], 'mensualidad_centimos' => ['required', 'integer', 'min:1'],
            'limite_sedes' => ['nullable', 'integer', 'between:1,2147483647'],
            'limite_personal' => ['nullable', 'integer', 'between:1,2147483647'],
            'limite_puntos_venta' => ['nullable', 'integer', 'between:1,2147483647'],
        ]);
        DB::transaction(function () use ($oferta, $datos) {
            $ultima = OfertaComercial::where('modalidad', $oferta->modalidad)->where('nivel', $oferta->nivel)->orderByDesc('revision')->lockForUpdate()->firstOrFail();
            abort_unless($ultima->is($oferta), 409, 'Recarga el catálogo antes de publicar.');
            $nueva = $ultima->replicate();
            $nueva->fill($datos);
            $nueva->revision++;
            $nueva->save();
            foreach ($ultima->funciones as $funcion) {
                $nueva->funciones()->create(['funcion' => $funcion->funcion]);
            }
        });

        return back()->with('exito', 'Nueva tarifa publicada. Los periodos anteriores mantienen su precio.');
    }
}
