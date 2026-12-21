<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Aeropuerto extends Model
{
    protected $table = 'aeropuertos';

    protected $fillable = [
        'nombre',
        'ciudad',
        'pais',
        'codigo_iata',
        'codigo_icao',
        'ciudad_id',
        'latitud',
        'longitud',
        'zona_horaria',
    ];

    protected $casts = [
        'latitud' => 'float',
        'longitud' => 'float',
    ];

    // La columna ciudad contiene el nombre en texto.
    public function ciudadAsociada(): BelongsTo
    {
        return $this->belongsTo(Ciudad::class, 'ciudad_id');
    }

    public function rutasOrigen(): HasMany
    {
        return $this->hasMany(Ruta::class, 'aeropuerto_origen_id');
    }

    public function rutasDestino(): HasMany
    {
        return $this->hasMany(Ruta::class, 'aeropuerto_destino_id');
    }
}
