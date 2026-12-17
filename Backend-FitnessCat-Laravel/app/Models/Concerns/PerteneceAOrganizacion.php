<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait PerteneceAOrganizacion
{
    public static function bootPerteneceAOrganizacion(): void
    {
        static::addGlobalScope('organizacion', static function (Builder $builder): void {
            $organizacionId = self::resolverOrganizacionActualId();

            if ($organizacionId !== null) {
                $builder->where($builder->getModel()->qualifyColumn('organizacion_id'), $organizacionId);
            }
        });

        static::creating(static function (Model $model): void {
            if (empty($model->organizacion_id)) {
                $organizacionId = self::resolverOrganizacionActualId();

                if ($organizacionId !== null) {
                    $model->setAttribute('organizacion_id', $organizacionId);
                }
            }
        });
    }

    private static function resolverOrganizacionActualId(): ?int
    {
        if (! app()->bound('request')) {
            return null;
        }

        $id = request()->attributes->get('organizacion_actual_id');

        return is_numeric($id) ? (int) $id : null;
    }
}
