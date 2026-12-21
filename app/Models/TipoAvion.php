<?php

namespace App\Models;

use App\Support\Cabina;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TipoAvion extends Model
{
    protected $table = 'tipos_aviones';

    protected $fillable = ['codigo', 'modelo', 'fabricante'];

    protected static function booted(): void
    {
        static::saving(function (TipoAvion $tipo): void {
            $tipo->capacidad_pasajeros = Cabina::capacidad();
        });
    }

    public function aviones(): HasMany
    {
        return $this->hasMany(Avion::class, 'tipo_avion_id');
    }
}
