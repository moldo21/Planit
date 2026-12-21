<?php

namespace App\Services;

use App\Models\Ruta;
use App\Models\Vuelo;
use App\Support\CityName;
use Illuminate\Validation\ValidationException;

class RutaVueloService
{
    public function opciones(?Vuelo $vuelo = null): array
    {
        $rutas = Ruta::query()
            ->with(['aeropuertoOrigen', 'aeropuertoDestino'])
            ->where('estado', true)
            ->when($vuelo, fn ($query) => $query->orWhere('id', $vuelo->ruta_id))
            ->get();

        $opciones = [];
        foreach ($rutas as $ruta) {
            $origen = $ruta->aeropuertoOrigen;
            $destino = $ruta->aeropuertoDestino;
            if (! $origen->ciudad_id || ! $destino->ciudad_id || $origen->ciudad_id === $destino->ciudad_id) {
                continue;
            }

            $desde = $origen->ciudad_id;
            $hasta = $destino->ciudad_id;
            $opciones[$desde]['nombre'] = CityName::label($origen->ciudad)." ({$origen->codigo_iata})";
            $opciones[$desde]['destinos'][$hasta] = [
                'nombre' => CityName::label($destino->ciudad)." ({$destino->codigo_iata})",
                'km' => $ruta->distancia_km,
                'minutos' => $ruta->duracion_estimada,
                'activa' => $ruta->estado,
            ];
        }

        return $opciones;
    }

    public function programar(Vuelo $vuelo, ?string $llegadaManual = null): void
    {
        $minutos = $vuelo->ruta?->duracion_estimada;
        if (! $minutos && ! $llegadaManual) {
            throw ValidationException::withMessages(['fecha_llegada' => __('Indica la llegada para esta ruta sin duración estimada.')]);
        }

        $vuelo->fecha_llegada = $minutos ? $vuelo->fecha_salida->copy()->addMinutes($minutos) : $llegadaManual;
        $vuelo->hora_salida_programada = $vuelo->fecha_salida;
        $vuelo->hora_llegada_programada = $vuelo->fecha_llegada;
    }

    public function vincular(Vuelo $vuelo): void
    {
        $consulta = Ruta::query()
            ->whereHas('aeropuertoOrigen', fn ($q) => $q->where('ciudad_id', $vuelo->origen_ciudad_id))
            ->whereHas('aeropuertoDestino', fn ($q) => $q->where('ciudad_id', $vuelo->destino_ciudad_id));

        // Conservar el aeropuerto exacto de un vuelo histórico al editar otros campos.
        if ($vuelo->exists && $vuelo->ruta_id && ! $vuelo->isDirty(['origen_ciudad_id', 'destino_ciudad_id'])) {
            $consulta->whereKey($vuelo->ruta_id);
        } else {
            $consulta->where('estado', true);
        }

        $rutas = $consulta->limit(2)->lockForUpdate()->get();
        if ($rutas->count() !== 1) {
            throw ValidationException::withMessages([
                'destino_ciudad_id' => $rutas->isEmpty()
                    ? __('No hay una ruta directa activa entre estas ciudades.')
                    : __('Hay varias rutas posibles. Revisa los aeropuertos de estas ciudades.'),
            ]);
        }

        $ruta = $rutas->first();
        $vuelo->ruta()->associate($ruta);
        $vuelo->aerolinea_id = $ruta->aerolinea_id ?? $vuelo->aerolinea_id;
        $vuelo->origen = $ruta->aeropuertoOrigen->ciudad;
        $vuelo->destino = $ruta->aeropuertoDestino->ciudad;
    }
}
