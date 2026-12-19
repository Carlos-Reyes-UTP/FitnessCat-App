<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegistrarMembresiaRequest;
use App\Modules\Membresias\Models\Membresia;
use App\Modules\Membresias\Models\Plan;
use App\Modules\Membresias\Services\MembresiaService;
use App\Modules\Membresias\Services\PoliticaMembresias;
use App\Modules\Socios\Models\Socio;
use App\Support\Dinero;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MembresiaWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['membresias.renovar', 'membresias.cobrar', 'socios.asignados']);
        $hoy = $this->hoyLima();

        $query = Membresia::conSaldo()->with(MembresiaService::RELACIONES)->withCount('entradas')
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);
        $actor = $request->attributes->get('personal_actual');
        $alcances = array_map(fn ($permiso) => $actor->sedeIdsConPermiso($permiso), ['membresias.renovar', 'membresias.cobrar', 'socios.asignados']);
        if (! in_array(null, $alcances, true)) {
            $query->whereIn('sede_id', array_merge(...$alcances));
        }

        $estado = $request->string('estado', 'vigentes')->toString();
        if ($estado === 'vigentes') {
            $query->whereNull('cancelado_en')->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy)->sinPausa($hoy);
        } elseif ($estado === 'por_vencer') {
            $limite = Carbon::parse($hoy)->addDays(7)->toDateString();
            $query->whereNull('cancelado_en')->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy)->sinPausa($hoy)->where('fin_exclusivo', '<=', $limite);
        } elseif ($estado === 'programadas') {
            $query->whereNull('cancelado_en')->where('fecha_inicio', '>', $hoy);
        } elseif ($estado === 'pausadas') {
            $query->whereNull('cancelado_en')->whereHas('pausas', fn ($q) => $q->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy));
        } elseif ($estado === 'vencidas') {
            $query->whereNull('cancelado_en')->where('fin_exclusivo', '<=', $hoy);
        } elseif ($estado === 'canceladas') {
            $query->whereNotNull('cancelado_en');
        }

        if ($request->filled('q')) {
            $termino = '%'.trim($request->string('q')->toString()).'%';
            $query->whereHas('socio', static function ($s) use ($termino): void {
                $s->where('nombre_completo', 'ilike', $termino)->orWhere('numero_socio', 'ilike', $termino);
            });
        }

        return view('membresias.index', [
            'membresias' => $query->orderByDesc('id')->paginate(15)->withQueryString(),
            'socioSeleccionado' => Socio::where('organizacion_id', $organizacionId)->whereNull('desactivado_en')->find((int) $request->old('socio_id')),
            'promociones' => DB::table('promociones')->where('organizacion_id', $organizacionId)
                ->whereNull('retirada_en')->where('hasta', '>=', $hoy)->orderBy('desde')->get(),
            'planes' => Plan::where('organizacion_id', $organizacionId)->whereNull('retirado_en')->orderBy('id')->get(),
            'sedes' => $request->attributes->get('sedes_disponibles', collect()),
            'sedeActivaId' => $request->attributes->get('sede_activa_id'),
            'hoy' => $hoy,
            'politica' => PoliticaMembresias::consultar($organizacionId),
            'editaPolitica' => $actor->cubrePermiso('precios.cambiar'),
            'filtros' => [
                'estado' => $estado,
                'q' => $request->string('q')->toString(),
            ],
        ]);
    }

    public function store(RegistrarMembresiaRequest $request, MembresiaService $servicio): RedirectResponse
    {
        [$m,$nueva] = $servicio->registrar($request->attributes->get('personal_actual'), $request->validated());
        $mensaje = "Membresía asignada a {$m->socio->nombre_completo} hasta el ".$m->fin_exclusivo->copy()->subDay()->format('d/m/Y').'.';

        if ($m->matricula_centimos > 0) {
            $mensaje .= ' Total '.Dinero::formato($m->precio_centimos).' con matrícula de '.Dinero::formato($m->matricula_centimos).'.';
        }

        return (str_contains(url()->previous(), '/qr') ? redirect()->route('socios.index') : back())->with('exito', $mensaje);
    }

    public function cancelar(Request $request, MembresiaService $servicio, int $id): RedirectResponse
    {
        $m = $servicio->cancelar($request->attributes->get('personal_actual'), $id);

        return back()->with('exito', 'Membresía cancelada.');
    }

    public function pausar(Request $request, MembresiaService $servicio, int $id): RedirectResponse
    {
        $datos = $request->validate(['dias' => ['required', 'integer', 'min:1', 'max:3650'], 'motivo' => ['required', 'string', 'max:255']]);
        $m = $servicio->pausar($request->attributes->get('personal_actual'), $id, $datos);

        return back()->with('exito', 'Pausa registrada. Se amplió la vigencia de la membresía.');
    }
}
