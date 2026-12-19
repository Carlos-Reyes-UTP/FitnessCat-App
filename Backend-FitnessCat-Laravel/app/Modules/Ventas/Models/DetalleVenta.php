<?php

namespace App\Modules\Ventas\Models;

use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Producto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetalleVenta extends Model
{
    protected $table = 'detalles_venta';

    public $timestamps = false;

    protected $hidden = ['costo_unitario_centimos'];

    protected $fillable = [
        'organizacion_id',
        'sede_id',
        'venta_id',
        'punto_venta_id',
        'almacen_id',
        'producto_id',
        'nombre_ticket',
        'costo_unitario_centimos',
        'cantidad',
        'precio_unitario_centimos',
    ];

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'precio_unitario_centimos' => 'integer',
        ];
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }

    public function puntoVenta(): BelongsTo
    {
        return $this->belongsTo(PuntoVenta::class, 'punto_venta_id');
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
