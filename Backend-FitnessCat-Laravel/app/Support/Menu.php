<?php

namespace App\Support;

use App\Modules\Membresias\Services\PlanComercialService;
use App\Modules\Personal\Models\Personal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Construye el menú lateral filtrando por ruta existente, permisos y función del plan.
 *
 * Cada entrada del sidebar puede agrupar varias vistas internas (pestañas horizontales):
 * el enlace apunta a la primera vista accesible y la entrada queda activa en cualquiera
 * de ellas.
 */
final class Menu
{
    /** @var list<array{grupo: string, items: list<array<string, mixed>>}>|null */
    private ?array $grupos = null;

    public function __construct(
        private readonly Request $request,
        private readonly PlanComercialService $plan,
    ) {}

    /** Solo para vistas. Las autorizaciones siguen consultando directamente el plan. */
    public function tieneFuncion(string $funcion): bool
    {
        $atributos = $this->request->attributes;
        $organizacionId = $atributos->get('organizacion_actual_id');
        if (! $organizacionId) {
            return false;
        }

        $estado = $atributos->get('estado_licencia');
        if ($this->request->isMethod('GET')
            && $atributos->get('estado_licencia_organizacion_id') === (int) $organizacionId
            && is_array($estado['funciones'] ?? null)) {
            return in_array($funcion, $estado['funciones'], true);
        }

        return $this->plan->tieneFuncion((int) $organizacionId, $funcion);
    }

    /**
     * @return list<array{grupo: string, items: list<array<string, mixed>>}>
     */
    public function construir(): array
    {
        $grupos = [];

        foreach ($this->gruposAccesibles() as $grupo) {
            $items = [];

            foreach ($grupo['items'] as $item) {
                $items[] = [
                    'titulo' => $item['titulo'],
                    'icono' => $item['icono'],
                    'url' => route($item['items'][0]['ruta']),
                    'activo' => $this->esActiva($item['items'], $item['rutas_activas'] ?? []),
                ];
            }

            if ($items !== []) {
                $grupos[] = ['grupo' => $grupo['grupo'], 'items' => $items];
            }
        }

        return $grupos;
    }

    /**
     * Lista plana de todas las vistas accesibles, para el buscador rápido (Ctrl + K).
     *
     * @return list<array{titulo: string, grupo: string, glifo: string, url: string}>
     */
    public function destinos(): array
    {
        $destinos = [];

        foreach ($this->gruposAccesibles() as $grupo) {
            foreach ($grupo['items'] as $item) {
                foreach ($item['items'] as $vista) {
                    $destinos[] = [
                        'titulo' => $vista['titulo'],
                        'grupo' => $grupo['grupo'],
                        'glifo' => Iconos::glifo($item['icono']),
                        'url' => route($vista['ruta']),
                    ];
                }
            }
        }

        return $destinos;
    }

    /**
     * Filtra el menú declarativo según ruta existente, permisos y función del plan.
     *
     * @return list<array{grupo: string, items: list<array<string, mixed>>}>
     */
    private function gruposAccesibles(): array
    {
        if ($this->grupos !== null) {
            return $this->grupos;
        }

        /** @var Personal|null $personal */
        $personal = $this->request->attributes->get('personal_actual');
        $organizacionId = $this->request->attributes->get('organizacion_actual_id');

        if (! $personal || ! $organizacionId) {
            return $this->grupos = [];
        }

        $grupos = [];

        foreach (config('navegacion', []) as $grupo) {
            $items = [];

            foreach ($grupo['items'] as $item) {
                $vistas = [];

                foreach ($item['items'] as $vista) {
                    if (! Route::has($vista['ruta'])) {
                        continue;
                    }

                    $permisos = $vista['permisos'] ?? [];
                    if ($permisos !== [] && ! $personal->tieneAlgunPermiso($permisos)) {
                        continue;
                    }

                    $modalidad = $vista['modalidad'] ?? null;
                    if ($modalidad !== null && config('fitnesscat.modalidad') !== $modalidad) {
                        continue;
                    }

                    $funcion = $vista['funcion'] ?? null;
                    if ($funcion !== null && ! $this->tieneFuncion($funcion)) {
                        continue;
                    }

                    $vistas[] = $vista;
                }

                if ($vistas !== []) {
                    $item['items'] = $vistas;
                    $items[] = $item;
                }
            }

            if ($items !== []) {
                $grupos[] = ['grupo' => $grupo['grupo'], 'items' => $items];
            }
        }

        return $this->grupos = $grupos;
    }

    /**
     * La entrada está activa si la ruta actual pertenece a cualquiera de sus vistas
     * o a alguno de sus patrones secundarios declarados en `rutas_activas`.
     *
     * @param  list<array<string, mixed>>  $vistas
     * @param  list<string>  $rutasActivas
     */
    private function esActiva(array $vistas, array $rutasActivas = []): bool
    {
        foreach ($vistas as $vista) {
            $prefijo = explode('.', $vista['ruta'])[0];

            if ($this->request->routeIs($prefijo.'.*') || $this->request->routeIs($vista['ruta'])) {
                return true;
            }
        }

        foreach ($rutasActivas as $patron) {
            if ($this->request->routeIs($patron)) {
                return true;
            }
        }

        return false;
    }
}
