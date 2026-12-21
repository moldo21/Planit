<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ruta extends Model
{
    protected $table = 'rutas';

    protected $fillable = [
        'aerolinea_id',
        'aeropuerto_origen_id',
        'aeropuerto_destino_id',
        'distancia_km',
        'duracion_estimada',
        'estado',
    ];

    protected $casts = [
        'distancia_km' => 'decimal:2',
        'duracion_estimada' => 'integer',
        'estado' => 'boolean',
    ];

    public function aeropuertoOrigen(): BelongsTo
    {
        return $this->belongsTo(Aeropuerto::class, 'aeropuerto_origen_id');
    }

    public function aeropuertoDestino(): BelongsTo
    {
        return $this->belongsTo(Aeropuerto::class, 'aeropuerto_destino_id');
    }

    public function vuelos(): HasMany
    {
        return $this->hasMany(Vuelo::class, 'ruta_id');
    }
}
