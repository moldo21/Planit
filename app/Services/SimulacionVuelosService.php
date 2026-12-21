<?php

namespace App\Services;

use App\Models\EstadoVuelo;
use App\Models\Vuelo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SimulacionVuelosService
{
    public function __construct(private EstadoVueloService $estados) {}

    public function actualizar(): int
    {
        $ahora = CarbonImmutable::now();
        $ids = EstadoVuelo::query()->pluck('id', 'codigo')->all();
        $necesarios = ['programado', 'embarcando', 'retrasado', 'en_vuelo', 'aterrizado', 'cancelado'];
        if (array_diff($necesarios, array_keys($ids))) {
            throw new RuntimeException('Faltan estados de vuelo en el catálogo de Planit.');
        }

        $limite = $ahora->addMinutes(EstadoVueloService::MINUTOS_EMBARQUE);
        $candidatos = Vuelo::query()
            ->whereNull('motivo_cancelacion')
            ->where(function (Builder $query) use ($ids) {
                $query->whereNull('estado_id')
                    ->orWhereNotIn('estado_id', [$ids['cancelado'], $ids['aterrizado']]);
            })
            ->where(function (Builder $query) use ($limite, $ids) {
                $query->whereRaw(Vuelo::SALIDA_SQL.' <= ?', [$limite])
                    ->orWhereNull('estado_id')
                    ->orWhere('estado_id', '<>', $ids['programado'])
                    ->orWhereNotNull('hora_salida_estimada')
                    ->orWhereNotNull('hora_salida_real');
            });

        $actualizados = 0;
        $consultaIds = $candidatos->clone()->select('id');
        $consultaIds->chunkById(100, function ($lote) use ($candidatos, $ahora, $ids, &$actualizados): void {
            // Volver a comprobar el estado bajo bloqueo por si administración acaba de cancelar el vuelo.
            $actualizados += DB::transaction(function () use ($candidatos, $lote, $ahora, $ids): int {
                $vuelos = $candidatos->clone()
                    ->whereKey($lote->modelKeys())
                    ->with(['estado', 'avion'])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $cambios = 0;
                foreach ($vuelos as $vuelo) {
                    $this->completarHorarios($vuelo, $ahora);
                    $vuelo->estado_id = $ids[$this->estados->resolver($vuelo, $ahora)];
                    if ($vuelo->isDirty()) {
                        $vuelo->save();
                        $cambios++;
                    }
                }

                return $cambios;
            }, 3);
        });

        return $actualizados;
    }

    private function completarHorarios(Vuelo $vuelo, CarbonImmutable $ahora): void
    {
        $programada = $vuelo->hora_salida_programada ?? $vuelo->fecha_salida;
        if (! $vuelo->hora_salida_real) {
            if ($vuelo->aerolinea_id && $vuelo->avion?->estado !== 'activo') {
                return;
            }
            if ($vuelo->estado?->codigo === 'retrasado' && ! $vuelo->hora_salida_estimada) {
                return;
            }

            $salida = $vuelo->hora_salida_estimada ?? $programada;
            if ($salida->gt($ahora)) {
                return;
            }

            $vuelo->hora_salida_real = $salida;
        }

        if ($vuelo->hora_llegada_real || $vuelo->hora_salida_real->gt($ahora)) {
            return;
        }

        $llegada = $vuelo->hora_llegada_estimada;
        $finProgramado = $vuelo->llegadaProgramada();
        if (! $llegada && $finProgramado) {
            // Sin previsión de llegada, conservar la duración original tras una demora.
            $duracion = $finProgramado->getTimestamp() - $programada->getTimestamp();
            $llegada = $vuelo->hora_salida_real->copy()->addSeconds($duracion);
        }

        if ($llegada && $llegada->gt($vuelo->hora_salida_real) && $llegada->lte($ahora)) {
            $vuelo->hora_llegada_real = $llegada;
        }
    }
}
