<?php

namespace App\Modules\Inventario\Models;

use App\Models\Concerns\PerteneceAOrganizacion;
use App\Modules\Organizacion\Models\Sede;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Existencia extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'existencias';

    protected $hidden = ['costo_promedio_centimos'];

    public function incorporar(int $cantidad, ?string $costo, ?int $inicial = null): void
    {
        DB::update(<<<'SQL'
            UPDATE existencias SET costo_promedio_centimos =
                (COALESCE(costo_promedio_centimos, ?::numeric, CASE WHEN cantidad=0 THEN 0 END)*cantidad
                 + ?::numeric * ?::numeric) / (cantidad + ?::numeric),
                cantidad=cantidad+?
            WHERE id=?
        SQL, [$inicial, $costo, $cantidad, $cantidad, $cantidad, $this->id]);
    }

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
