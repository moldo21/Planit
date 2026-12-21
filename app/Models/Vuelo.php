<?php

namespace App\Models;

use App\Services\EstadoVueloService;
use App\Support\Cabina;
use App\Support\CityName;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Vuelo extends Model
{
    use HasFactory;

    protected $table = 'vuelos';

    protected $fillable = [
        'codigo',
        'origen',
        'destino',
        'fecha_salida',
        'fecha_llegada',
        'es_schengen',
        'precio_base',
        'origen_ciudad_id',
        'destino_ciudad_id',
        'precio',
        'asientos_disponibles',
        'activo',
        'terminal',
        'tipo_tarifa',
        'numero_vuelo',
        'aerolinea_id',
        'ruta_id',
        'estado_id',
        'motivo_cancelacion',
        'hora_salida_programada',
        'hora_salida_estimada',
        'hora_salida_real',
        'hora_llegada_programada',
        'hora_llegada_estimada',
        'hora_llegada_real',
        'avion_id',
        'puerta_salida',
        'puerta_llegada',
        'terminal_salida',
        'terminal_llegada',
        'pasajeros_confirmados',
        'tripulacion_cantidad',
    ];

    protected $casts = [
        'fecha_salida' => 'datetime',
        'fecha_llegada' => 'datetime',
        'es_schengen' => 'boolean',
        'precio_base' => 'decimal:2',
        'precio' => 'decimal:2',
        'activo' => 'boolean',
        'hora_salida_programada' => 'datetime',
        'hora_salida_estimada' => 'datetime',
        'hora_salida_real' => 'datetime',
        'hora_llegada_programada' => 'datetime',
        'hora_llegada_estimada' => 'datetime',
        'hora_llegada_real' => 'datetime',
    ];

    public const SALIDA_SQL = 'COALESCE(hora_salida_programada, fecha_salida)';

    public const SALIDA_PREVISTA_SQL = 'COALESCE(hora_salida_estimada, hora_salida_programada, fecha_salida)';

    public function ruta(): BelongsTo
    {
        return $this->belongsTo(Ruta::class, 'ruta_id');
    }

    public function avion(): BelongsTo
    {
        return $this->belongsTo(Avion::class, 'avion_id');
    }

    public function salidaPrevista(): ?CarbonInterface
    {
        return $this->hora_salida_estimada ?? $this->hora_salida_programada ?? $this->fecha_salida;
    }

    public function llegadaProgramada(): ?CarbonInterface
    {
        return $this->hora_llegada_programada ?? $this->fecha_llegada;
    }

    public function llegadaPrevista(): ?CarbonInterface
    {
        if ($this->hora_llegada_estimada) {
            return $this->hora_llegada_estimada;
        }

        $salida = $this->hora_salida_programada ?? $this->fecha_salida;
        $llegada = $this->llegadaProgramada();
        if ($salida && $this->hora_salida_estimada && $llegada) {
            return $llegada->copy()->addSeconds($salida->diffInSeconds($this->hora_salida_estimada, false));
        }

        return $llegada;
    }

    public function admiteVuelta(self $vuelta): bool
    {
        $llegada = $this->llegadaPrevista();
        $salida = $vuelta->salidaPrevista();

        return $llegada && $salida && $salida->gt($llegada);
    }

    public function cancelado(): bool
    {
        return $this->motivo_cancelacion !== null || $this->estado?->codigo === 'cancelado';
    }

    public function admiteOperacionesPrevias(CarbonInterface $ahora): bool
    {
        if ($this->hora_salida_real || $this->hora_llegada_real || $this->cancelado()
            || in_array($this->estado?->codigo, ['en_vuelo', 'aterrizado'], true)) {
            return false;
        }

        return match (app(EstadoVueloService::class)->resolver($this, $ahora)) {
            'programado' => $this->salidaPrevista()?->gt($ahora) ?? false,
            'retrasado' => $this->hora_salida_estimada?->gt($ahora) ?? false,
            default => false,
        };
    }

    public function scopeFiltrarRuta(Builder $query, ?string $origen, ?string $destino): Builder
    {
        foreach (['origen' => $origen, 'destino' => $destino] as $campo => $texto) {
            if ($texto === null || $texto === '') {
                continue;
            }

            $relacion = $campo === 'origen' ? 'ciudadOrigen' : 'ciudadDestino';
            $nombres = CityName::matching($texto);
            $query->where(function (Builder $ruta) use ($campo, $texto, $relacion, $nombres) {
                $ruta->where($campo, 'like', "%{$texto}%")
                    ->orWhereIn($campo, $nombres)
                    ->orWhereHas($relacion, fn (Builder $ciudad) => $ciudad
                        ->where('nombre', 'like', "%{$texto}%")
                        ->orWhereIn('nombre', $nombres));
            });
        }

        return $query;
    }

    public function scopeConPlazas(Builder $query, int $plazas = 1): Builder
    {
        return $query->whereBetween('asientos_disponibles', [max(1, $plazas), Cabina::capacidad()]);
    }

    public function scopeEnVenta(Builder $query): Builder
    {
        $ahora = now();
        $embarque = $ahora->copy()->addMinutes(EstadoVueloService::MINUTOS_EMBARQUE);

        // La misma ventana operativa del check-in, aplicada también al descuento atómico de plazas.
        return $query->where('activo', true)
            ->whereNull('motivo_cancelacion')
            ->whereNull('hora_salida_real')
            ->whereNull('hora_llegada_real')
            ->whereRaw(self::SALIDA_PREVISTA_SQL . ' > ?', [$ahora])
            ->where(function (Builder $opciones) use ($embarque) {
                $opciones->where(function (Builder $normal) use ($embarque) {
                    $normal->whereDoesntHave('estado', fn (Builder $estado) => $estado->where('codigo', '!=', 'programado'))
                        ->where(fn (Builder $hora) => $hora->whereRaw(self::SALIDA_PREVISTA_SQL . ' > ?', [$embarque])
                            ->orWhereRaw('hora_salida_estimada > ' . self::SALIDA_SQL));
                })->orWhere(function (Builder $demora) {
                    $demora->whereNotNull('hora_salida_estimada')
                        ->whereHas('estado', fn (Builder $estado) => $estado->where('codigo', 'retrasado'));
                });
            });
    }

    public function estado(): BelongsTo
    {
        return $this->belongsTo(EstadoVuelo::class, 'estado_id');
    }

    public function reservasIda()
    {
        return $this->hasMany(Reserva::class, 'vuelo_id');
    }

    public function reservasVuelta()
    {
        return $this->hasMany(Reserva::class, 'vuelo_vuelta_id');
    }

    public function asientos()
    {
        return $this->hasMany(Asiento::class, 'vuelo_id');
    }

    public function equipajes()
    {
        return $this->hasMany(Equipaje::class, 'vuelo_id');
    }

    public function ciudadOrigen()
    {
        return $this->belongsTo(Ciudad::class, 'origen_ciudad_id');
    }

    public function ciudadDestino()
    {
        return $this->belongsTo(Ciudad::class, 'destino_ciudad_id');
    }

    public function ofertas()
    {
        return $this->hasMany(Oferta::class, 'vuelo_id');
    }
}
