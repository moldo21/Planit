<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LogCambio extends Model
{
    protected $table = 'logs_cambios';

    protected $fillable = ['user_id', 'tabla_afectada', 'registro_id', 'accion', 'descripcion'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'user_id');
    }
}
