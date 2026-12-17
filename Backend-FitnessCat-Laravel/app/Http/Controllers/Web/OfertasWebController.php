<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\OfertaComercial;
use Illuminate\View\View;

class OfertasWebController extends Controller
{
    public function index(): View
    {
        $ofertas = OfertaComercial::with('funciones')
            ->orderBy('modalidad')
            ->orderBy('mensualidad_centimos')
            ->get()
            ->groupBy('modalidad');

        return view('public.planes-saas', [
            'ofertasPorModalidad' => $ofertas,
        ]);
    }
}
