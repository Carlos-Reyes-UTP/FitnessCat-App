<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Organizacion\Models\Sede;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Existencia extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'existencias';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'sede_id',
        'almacen_id',
        'producto_id',
        'cantidad',
        'minimo',
        'fecha_vencimiento',
    ];

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'minimo' => 'integer',
            'fecha_vencimiento' => 'date:Y-m-d',
        ];
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'sede_id');
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }
}
