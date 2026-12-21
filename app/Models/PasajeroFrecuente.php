<?php

namespace App\Models;

use App\Support\TipoPasajero;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PasajeroFrecuente extends Model
{
    use HasFactory;

    protected $table = 'pasajeros_frecuentes';

    protected $fillable = [
        'user_id',
        'nombre',
        'apellidos',
        'tipo_documento',
        'numero_documento',
        'numero_documento_norm',
        'fecha_nacimiento',
        'pais',
        'favorito',
    ];

    protected $casts = [
        'fecha_nacimiento' => 'date',
        'favorito' => 'boolean',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'user_id');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(LogCambio::class, 'registro_id')
            ->where('tabla_afectada', $this->getTable())
            ->latest()->orderByDesc('id');
    }

    protected function edad(): Attribute
    {
        return Attribute::get(function (): array {
            $edad = $this->fecha_nacimiento->diff(today());

            return ['anos' => $edad->y, 'meses' => $edad->m, 'dias' => $edad->d];
        });
    }

    protected function tipoPasajero(): Attribute
    {
        return Attribute::get(fn () => $this->tipoEn(today())->value);
    }

    public function tipoEn(CarbonInterface $fecha): TipoPasajero
    {
        return TipoPasajero::segunEdad($this->fecha_nacimiento->diff($fecha)->y);
    }

    public function scopeFiltrar(Builder $query, string $nombre, string $pais, string $favorito): void
    {
        if ($nombre !== '') {
            $query->where(fn (Builder $q) => $q->whereLike('nombre', "%{$nombre}%")
                ->orWhereLike('apellidos', "%{$nombre}%"));
        }
        if ($pais !== '') {
            $query->where('pais', $pais);
        }
        if (in_array($favorito, ['0', '1'], true)) {
            $query->where('favorito', (bool) $favorito);
        }
    }

    public function scopeOrdenar(Builder $query, string $orden): void
    {
        match ($orden) {
            'nombre_desc' => $query->orderByDesc('apellidos')->orderByDesc('nombre'),
            'fecha_asc' => $query->orderBy('fecha_nacimiento'),
            'fecha_desc' => $query->orderByDesc('fecha_nacimiento'),
            'favorito' => $query->orderByDesc('favorito')->orderBy('nombre')->orderBy('apellidos'),
            'no_favorito' => $query->orderBy('favorito')->orderBy('nombre'),
            default => $query->orderBy('nombre')->orderBy('apellidos'),
        };
    }
}
