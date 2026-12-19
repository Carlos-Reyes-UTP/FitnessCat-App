<?php

namespace App\Modules\Inventario\Models;

use App\Models\Concerns\PerteneceAOrganizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\DetalleVenta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MovimientoInventario extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'movimientos_inventario';

    public $timestamps = false;

    public const SALIDAS = ['merma', 'consumo', 'cortesia', 'vencimiento', 'dano', 'perdida'];

    public const TIPOS_MANUALES = ['apertura', 'ingreso', 'ajuste', ...self::SALIDAS];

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

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'personal_id');
    }
}
