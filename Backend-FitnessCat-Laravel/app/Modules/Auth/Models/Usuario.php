<?php

namespace App\Modules\Auth\Models;

use App\Modules\Personal\Models\Personal;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class Usuario extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $table = 'usuarios';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    protected $fillable = [
        'nombre',
        'correo',
        'correo_verificado_en',
        'contrasena',
        'token_recuerdo',
    ];

    protected $hidden = [
        'version_sesion',
        'contrasena',
        'token_recuerdo',
    ];

    protected function casts(): array
    {
        return [
            'version_sesion' => 'integer',
            'correo_verificado_en' => 'datetime',
            'contrasena' => 'hashed',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (Usuario $usuario): void {
            if ($usuario->isDirty('correo')) {
                $usuario->correo_verificado_en = null;
                DB::table('password_reset_tokens')->where('usuario_id', $usuario->id)->delete();
            }
        });
    }

    public function getAuthPassword(): string
    {
        return $this->contrasena;
    }

    public function getRememberTokenName(): string
    {
        return 'token_recuerdo';
    }

    public function personal(): HasMany
    {
        return $this->hasMany(Personal::class, 'usuario_id');
    }

    public function personalActivo(): HasMany
    {
        return $this->personal()->whereNull('desactivado_en');
    }
}
