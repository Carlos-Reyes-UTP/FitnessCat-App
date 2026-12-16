<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MovimientoInventario extends Model
{
    protected $table = 'movimientos_inventario';

    public $timestamps = false;

    public const TIPOS_MANUALES = ['apertura', 'ingreso', 'merma', 'ajuste'];

    protected $fillable = [
        'organizacion_id',
        'sede_id',
        'personal_id',
        'producto_id',
        'almacen_id',
        'detalle_venta_id',
        'variacion',
        'tipo',
        'ocurrido_en',
        'nota',
        'clave_solicitud',
    ];

    protected function casts(): array
    {
        return [
            'variacion' => 'integer',
            'ocurrido_en' => 'datetime',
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

    public function detalleVenta(): BelongsTo
    {
        return $this->belongsTo(DetalleVenta::class, 'detalle_venta_id');
    }
}
