<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\Membresia;
use App\Modules\Membresias\Models\MembresiaSede;
use App\Modules\Membresias\Models\Plan;
use App\Modules\Personal\Models\Personal;
use App\Modules\Socios\Models\Socio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MembresiaWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['membresias.renovar', 'membresias.cobrar', 'socios.asignados']);
        $hoy = $this->hoyLima();

        $query = Membresia::with(['socio', 'plan', 'sede', 'sedesPermitidas'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        $estado = $request->string('estado', 'vigentes')->toString();
        if ($estado === 'vigentes') {
            $query->whereNull('cancelado_en')->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy);
        } elseif ($estado === 'por_vencer') {
            $limite = Carbon::parse($hoy)->addDays(7)->toDateString();
            $query->whereNull('cancelado_en')->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy)->where('fin_exclusivo', '<=', $limite);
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
            'planes' => Plan::where('organizacion_id', $organizacionId)->whereNull('retirado_en')->orderBy('id')->get(),
            'sedes' => $request->attributes->get('sedes_disponibles', collect()),
            'sedeActivaId' => $request->attributes->get('sede_activa_id'),
            'hoy' => $hoy,
            'filtros' => [
                'estado' => $estado,
                'q' => $request->string('q')->toString(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'socio_id' => ['required', 'integer', Rule::exists('socios', 'id')->where('organizacion_id', $organizacionId)],
            'plan_id' => ['required', 'integer', Rule::exists('planes', 'id')->where('organizacion_id', $organizacionId)],
            'periodos' => ['nullable', 'integer', 'min:1', 'max:36'],
            'fecha_inicio' => ['nullable', 'date'],
            'sede_ids' => ['nullable', 'array', 'min:1'],
            'sede_ids.*' => ['integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
        ]);

        $this->autorizarPermiso($request, 'membresias.renovar', (int) $data['sede_id']);
        foreach ($data['sede_ids'] ?? [] as $sedePermitidaId) {
            $this->autorizarSede($request, (int) $sedePermitidaId);
        }

        $plan = Plan::where('organizacion_id', $organizacionId)->findOrFail($data['plan_id']);
        if ($plan->retirado_en !== null) {
            return back()->with('error', 'La tarifa seleccionada ya fue retirada.');
        }

        $socio = Socio::where('organizacion_id', $organizacionId)->findOrFail($data['socio_id']);
        if ($socio->desactivado_en !== null) {
            return back()->with('error', 'No se puede asignar una membresía a un socio desactivado.');
        }

        $periodos = (int) ($data['periodos'] ?? 1);
        $duracionTotal = $plan->duracion * $periodos;
        $precioTotal = $plan->precio_centimos * $periodos;

        $hoy = $this->hoyLima();
        $ultimoFin = Membresia::where('organizacion_id', $organizacionId)
            ->where('socio_id', $socio->id)
            ->whereNull('cancelado_en')
            ->where('fin_exclusivo', '>', $hoy)
            ->max('fin_exclusivo');

        $fechaInicio = ! empty($data['fecha_inicio'])
            ? Carbon::parse($data['fecha_inicio'])->startOfDay()
            : Carbon::parse($ultimoFin && $ultimoFin > $hoy ? $ultimoFin : $hoy)->startOfDay();

        $finExclusivo = $plan->unidad === 'mes'
            ? $fechaInicio->copy()->addMonths($duracionTotal)
            : $fechaInicio->copy()->addDays($duracionTotal);

        $solapada = Membresia::where('organizacion_id', $organizacionId)
            ->where('socio_id', $socio->id)
            ->whereNull('cancelado_en')
            ->where('fecha_inicio', '<', $finExclusivo->toDateString())
            ->where('fin_exclusivo', '>', $fechaInicio->toDateString())
            ->exists();

        if ($solapada) {
            return back()->with('error', 'La membresía se cruza con otra vigente del socio. Deja la fecha en blanco para acumular días automáticamente.');
        }

        $sedesPermitidas = $data['sede_ids'] ?? [$data['sede_id']];

        DB::transaction(function () use ($data, $organizacionId, $personalActual, $plan, $fechaInicio, $finExclusivo, $sedesPermitidas, $precioTotal): void {
            $membresia = Membresia::create([
                'organizacion_id' => $organizacionId,
                'sede_id' => $data['sede_id'],
                'socio_id' => $data['socio_id'],
                'plan_id' => $plan->id,
                'personal_id' => $personalActual->id,
                'fecha_inicio' => $fechaInicio->toDateString(),
                'fin_exclusivo' => $finExclusivo->toDateString(),
                'precio_centimos' => $precioTotal,
                'registrado_en' => now(),
                'clave_solicitud' => Str::uuid()->toString(),
            ]);

            foreach (array_unique($sedesPermitidas) as $sedeId) {
                MembresiaSede::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $sedeId,
                    'membresia_id' => $membresia->id,
                ]);
            }
        });

        $mensaje = "Membresía asignada a {$socio->nombre_completo} hasta el ".$finExclusivo->copy()->subDay()->format('d/m/Y').'.';

        if (str_contains(url()->previous(), '/qr')) {
            return redirect()->route('socios.index')->with('exito', $mensaje);
        }

        return back()->with('exito', $mensaje);
    }

    public function cancelar(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $membresia = Membresia::where('organizacion_id', $organizacionId)->findOrFail($id);
        $this->autorizarPermiso($request, 'membresias.renovar', (int) $membresia->sede_id);

        if ($membresia->cancelado_en !== null) {
            return back()->with('error', 'La membresía ya estaba cancelada.');
        }

        $membresia->update(['cancelado_en' => now()]);

        return back()->with('exito', 'Membresía cancelada.');
    }
}
