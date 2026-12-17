<?php

namespace App\Modules\Ventas\Models;

use App\Modules\Inventario\Models\Producto;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PuntoVentaProducto extends Model
{
    protected $table = 'punto_venta_productos';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'sede_id',
        'punto_venta_id',
        'producto_id',
    ];

    public function puntoVenta(): BelongsTo
    {
        return $this->belongsTo(PuntoVenta::class, 'punto_venta_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }
}
