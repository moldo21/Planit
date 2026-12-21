<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Avion extends Model
{
    protected $table = 'aviones';

    protected $fillable = [
        'matricula', 'tipo_avion_id', 'aerolinea_id', 'año_fabricacion', 'horas_vuelo', 'estado',
    ];

    public function tipoAvion(): BelongsTo
    {
        return $this->belongsTo(TipoAvion::class, 'tipo_avion_id');
    }

    public function vuelos(): HasMany
    {
        return $this->hasMany(Vuelo::class, 'avion_id');
    }
}
