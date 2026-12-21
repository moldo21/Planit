<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EstadoVuelo extends Model
{
    protected $table = 'estados_vuelo';

    protected $fillable = ['codigo', 'descripcion'];

    public function vuelos(): HasMany
    {
        return $this->hasMany(Vuelo::class, 'estado_id');
    }
}
