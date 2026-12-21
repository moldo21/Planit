<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Reserva extends Model
{
    use HasFactory;

    private const ESTADOS_CANCELADOS = ['cancelada_usuario', 'cancelada_aerolinea'];

    protected $table = 'reservas';

    protected $fillable = [
        'user_id',
        'enlazada_en',
        'localizador',
        'vuelo_id',
        'vuelo_vuelta_id',
        'plazas_reservadas',
        'origen',
        'destino',
        'fecha_salida',
        'fecha_llegada',
        'estado',
        'plan_tarifa',
        'precio_total',
        'email_contacto',
        'checkin_disponible_desde',
        'checkin_realizado_en',
        'checkin_estado',
        'tarjetas_emitidas',
        'checkin_correo_intentado_en',
        'checkin_correo_estado',
        'checkin_correo_error',
        'equipaje_resumen',
        'asientos_resumen',
        'meteorologia_resumen',
    ];

    protected $casts = [
        'enlazada_en' => 'datetime',
        'fecha_salida' => 'datetime',
        'fecha_llegada' => 'datetime',
        'checkin_disponible_desde' => 'datetime',
        'checkin_realizado_en' => 'datetime',
        'checkin_correo_intentado_en' => 'datetime',
        'tarjetas_emitidas' => 'boolean',
        'precio_total' => 'decimal:2',
    ];

    protected $attributes = [
        'plan_tarifa' => 'planit_easy',
    ];

    public function scopeActivas(Builder $query): Builder
    {
        return $query->whereNotIn('estado', [...self::ESTADOS_CANCELADOS, 'completada']);
    }

    public function scopeProximas(Builder $query, CarbonInterface $ahora): Builder
    {
        return $query
            ->activas()
            ->where('fecha_llegada', '>=', $ahora);
    }

    public function scopeVoladas(Builder $query, CarbonInterface $ahora): Builder
    {
        return $query
            ->whereNotIn('estado', self::ESTADOS_CANCELADOS)
            ->where(function (Builder $viajes) use ($ahora): void {
                $viajes
                    ->where('estado', 'completada')
                    ->orWhere('fecha_llegada', '<', $ahora);
            });
    }

    public function scopeCanceladas(Builder $query): Builder
    {
        return $query->whereIn('estado', self::ESTADOS_CANCELADOS);
    }

    public function scopeFiltrarViajes(Builder $query, array $filtros): Builder
    {
        foreach (['localizador', 'origen', 'destino'] as $campo) {
            $valor = $filtros[$campo] ?? '';
            if ($valor !== '') {
                $query->where(function (Builder $filtro) use ($campo, $valor) {
                    $filtro->where($campo, 'like', "%{$valor}%");
                    if ($campo !== 'localizador') {
                        $filtro->orWhereIn($campo, \App\Support\CityName::matching($valor));
                    }
                });
            }
        }

        $fecha = $filtros['fecha'] ?? '';
        if ($fecha === '') {
            return $query;
        }

        try {
            $salida = Carbon::createFromFormat('Y-m-d', $fecha);
        } catch (InvalidFormatException) {
            // Una fecha ilegible no debe impedir consultar el resto de viajes.
            return $query;
        }

        return $salida ? $query->whereDate('fecha_salida', $salida->toDateString()) : $query;
    }

    public function scopePorEstadoReembolso(Builder $query, string $estado): Builder
    {
        if ($estado === '') {
            return $query;
        }

        return $query->where(function (Builder $reservas) use ($estado): void {
            $reservas->whereHas('reembolso', fn (Builder $reembolso) => $reembolso->where('estado', $estado));

            if ($estado === 'no_aplicable') {
                $reservas->orWhereDoesntHave('reembolso');
            }
        });
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'user_id');
    }

    /** @return HasMany<ReservaPasajero, $this> */
    public function pasajeros(): HasMany
    {
        return $this->hasMany(ReservaPasajero::class, 'reserva_id');
    }

    /** @return HasOne<Cancelacion, $this> */
    public function cancelacion(): HasOne
    {
        return $this->hasOne(Cancelacion::class, 'reserva_id');
    }

    public function reembolso()
    {
        return $this->hasOne(Reembolso::class, 'reserva_id');
    }

    public function historialEstados()
    {
        return $this->hasMany(ReservaEstadoHistorial::class, 'reserva_id');
    }

    public function registrarCambioEstado(?string $estadoAnterior, string $motivo): void
    {
        $this->historialEstados()->create([
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo' => $this->estado,
            'motivo' => $motivo,
            'changed_at' => now(),
        ]);
    }

    public function checkinEventos()
    {
        return $this->hasMany(\App\Models\CheckinEvento::class, 'reserva_id');
    }

    public function vueloIda()
    {
        return $this->belongsTo(Vuelo::class, 'vuelo_id');
    }

    public function vueloVuelta()
    {
        return $this->belongsTo(Vuelo::class, 'vuelo_vuelta_id');
    }

    public function pasajerosCompra()
    {
        return $this->hasMany(Pasajero::class, 'reserva_id');
    }

    public function pagos()
    {
        return $this->hasMany(Pago::class, 'reserva_id');
    }

    public function salidaPrevista(): ?CarbonInterface
    {
        return $this->vueloIda?->salidaPrevista() ?? $this->fecha_salida;
    }

    public function llegadaPrevista(): ?CarbonInterface
    {
        return $this->vueloIda?->llegadaPrevista() ?? $this->fecha_llegada;
    }

    public function vueloCancelado(): bool
    {
        return $this->vueloIda?->cancelado() ?? false;
    }

    public function puedeDescargarTarjetas(): bool
    {
        return $this->tarjetas_emitidas && ! $this->vueloCancelado()
            && ! in_array($this->estado, self::ESTADOS_CANCELADOS, true);
    }

    public function checkinCerrado(): bool
    {
        if (in_array($this->estado, [...self::ESTADOS_CANCELADOS, 'completada'], true)) {
            return true;
        }

        if ($this->vuelo_id) {
            return ! $this->vueloIda?->admiteOperacionesPrevias(now());
        }

        return ! $this->fecha_salida?->isFuture();
    }

    public function duracionMinutos(): int
    {
        $salida = $this->salidaPrevista();
        $llegada = $this->llegadaPrevista();
        if (! $salida || ! $llegada) {
            return 0;
        }

        return max(0, (int) $salida->diffInMinutes($llegada, false));
    }

    public function duracionTexto(): string
    {
        $minutos = $this->duracionMinutos();
        $horas = intdiv($minutos, 60);
        $resto = $minutos % 60;

        if ($horas > 0 && $resto > 0) {
            return $horas . ' h ' . $resto . ' min';
        }

        if ($horas > 0) {
            return $horas . ' h';
        }

        return $resto . ' min';
    }

    public function checkinDisponibleDesdeCalculado(): Carbon
    {
        // Las reservas antiguas pueden guardar la apertura automática de Easy como fecha fija.
        $desde = $this->checkin_disponible_desde;
        if ($desde && ($this->asientosIncluidosEnPlan() || ! $desde->equalTo($this->fecha_salida->copy()->subHours(24)))) {
            return $desde->copy();
        }

        if ($this->asientosIncluidosEnPlan()) {
            $fechaCreacion = $this->created_at;
            if (!$fechaCreacion) {
                $fechaCreacion = now();
            }

            return $fechaCreacion->copy();
        }

        return $this->salidaPrevista()->copy()->subHours(24);
    }

    public function planTarifaNormalizado(): string
    {
        return mb_strtolower(trim((string) $this->plan_tarifa), 'UTF-8');
    }

    public function nombrePlanTarifa(): string
    {
        $planTarifa = trim((string) $this->plan_tarifa);
        if ($planTarifa === '') {
            $planTarifa = __('Plan no definido');
        }

        return match ($this->planTarifaNormalizado()) {
            'planit_comfort', 'planit comfort' => 'Planit Comfort',
            'planit_easy', 'planit easy' => 'Planit Easy',
            default => $planTarifa,
        };
    }

    public function asientosIncluidosEnPlan(): bool
    {
        return $this->nombrePlanTarifa() === 'Planit Comfort';
    }

    public function checkinRealizado(): bool
    {
        return $this->checkin_estado === 'confirmada' || !is_null($this->checkin_realizado_en);
    }

    public function checkinDisponibleAhora(): bool
    {
        return ! $this->checkinRealizado() && ! $this->checkinCerrado()
            && now()->greaterThanOrEqualTo($this->checkinDisponibleDesdeCalculado());
    }

    public function checkinTiempoRestanteTexto(): ?string
    {
        if ($this->checkinRealizado() || $this->checkinCerrado()) {
            return null;
        }

        $ahora = now();
        $desde = $this->checkinDisponibleDesdeCalculado();

        if ($desde->lessThanOrEqualTo($ahora)) {
            return null;
        }

        $totalMinutos = $ahora->diffInMinutes($desde);
        $dias = intdiv($totalMinutos, 1440);
        $horas = intdiv($totalMinutos % 1440, 60);
        $minutos = $totalMinutos % 60;

        $partes = [];

        if ($dias > 0) {
            $partes[] = $dias . ' d';
        }
        if ($horas > 0) {
            $partes[] = $horas . ' h';
        }
        if ($dias === 0 && $minutos > 0) {
            $partes[] = $minutos . ' min';
        }

        return implode(' ', $partes);
    }
}
