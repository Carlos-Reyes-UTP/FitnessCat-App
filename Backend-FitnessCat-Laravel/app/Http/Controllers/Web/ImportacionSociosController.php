<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\Plan;
use App\Modules\Socios\Services\ImportacionSocios;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportacionSociosController extends Controller
{
    public function plantilla(): StreamedResponse
    {
        return response()->streamDownload(function () {
            echo "\xEF\xBB\xBF".implode(';', ImportacionSocios::CAMPOS)."\r\n";
        }, 'plantilla-socios.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function importar(Request $request, ImportacionSocios $servicio): View|RedirectResponse
    {
        $actor = $request->attributes->get('personal_actual');
        $org = $actor->organizacion_id;
        $sedes = DB::table('sedes')->where('organizacion_id', $org)->get(['id', 'nombre'])
            ->filter(fn ($s) => $actor->cubrePermiso('personal.gestionar', $s->id) && $actor->cubrePermiso('socios.registrar', $s->id));
        abort_if($sedes->isEmpty(), 403);
        $sede = $request->integer('sede_id');
        if ($request->isMethod('get')) {
            $planes = Plan::where('organizacion_id', $org)->whereNull('retirado_en')->orderBy('nombre')->get();

            return view('socios.importar', compact('sedes', 'planes'));
        }
        abort_unless($sedes->contains('id', $sede), 403);
        $contexto = [$org, $actor->id, $sede];
        if ($request->routeIs('socios.confirmar')) {
            try {
                $datos = json_decode(Crypt::decryptString($request->string('token')->toString()), true);
            } catch (DecryptException) {
                $datos = null;
            }
            if (($datos['contexto'] ?? null) !== $contexto || ($datos['vence'] ?? 0) <= now()->timestamp) {
                throw ValidationException::withMessages(['archivo' => 'Vista previa inválida o vencida. Revisa el archivo otra vez.']);
            }
            try {
                $servicio->confirmar($actor, $sede, $datos['filas']);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['archivo' => 'Conflicto con registros existentes. Revisa el archivo otra vez.']);
            }

            return redirect()->route('socios.index')->with('exito', count($datos['filas']).' socios importados.');
        }
        $request->validate(['archivo' => 'required|file|max:256']);
        $filas = $servicio->revisar($actor, $sede, $servicio->leer($request->file('archivo')->getPathname()));
        $token = Crypt::encryptString(json_encode(['contexto' => $contexto, 'filas' => $filas, 'vence' => now()->addMinutes(15)->timestamp], JSON_THROW_ON_ERROR));

        return view('socios.importar', compact('sedes', 'sede', 'filas', 'token'));
    }
}
