<?php

namespace App\Services;

use App\Models\Ciudad;
use App\Models\Vuelo;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CalendarioVueloService
{
    public function __construct(private PrecioVueloService $precios) {}

    public function mesEnRango(?string $mes, Carbon $inicio, Carbon $fin): string
    {
        $primero = $inicio->format('Y-m');
        $ultimo = $fin->format('Y-m');
        $clave = max($primero, min($mes ?: $primero, $ultimo));

        return preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $clave) ? $clave : $primero;
    }

    public function construirCalendarioRuta(
        int $origenId,
        int $destinoId,
        Carbon $hoy,
        Carbon $mesInicio,
        Carbon $mesFin,
        int $plazas = 1,
    ): array {
        $vuelos = $this->vuelosActivos($origenId, $hoy, $mesFin, $plazas)
            ->where('destino_ciudad_id', $destinoId)
            ->get();

        $precios = [];
        foreach ($vuelos as $vuelo) {
            $salida = $vuelo->salidaPrevista();
            $clave = $salida->format('Y-m');
            $dia = $salida->day;
            $precio = $this->precios->precioVuelo($vuelo);
            $precios[$clave][$dia] = min($precios[$clave][$dia] ?? $precio, $precio);
        }

        $meses = [];
        $cursor = $mesInicio->copy()->startOfMonth();
        while ($cursor->lte($mesFin)) {
            $clave = $cursor->format('Y-m');
            $dias = $precios[$clave] ?? [];
            ksort($dias);
            $minimo = $dias ? min($dias) : null;
            $meses[$clave] = [
                'mes' => $cursor->copy(),
                'precios' => $dias,
                'min' => $minimo,
                'mejor_dia' => $minimo === null ? null : array_search($minimo, $dias, true),
            ];
            $cursor->addMonthNoOverflow();
        }

        return $meses;
    }

    public function ofertasInspirate(Ciudad $origen, Collection $ciudades, Carbon $hoy, string $mes, int $plazas = 1): Collection
    {
        $inicio = Carbon::parse($mes . '-01', $hoy->timezone)->startOfDay();
        $vuelos = $this->vuelosActivos($origen->id, $inicio->max($hoy), $inicio, $plazas)
            ->get();

        $precios = [];
        foreach ($vuelos as $vuelo) {
            $id = $vuelo->destino_ciudad_id;
            $precio = $this->precios->precioVuelo($vuelo);
            $precios[$id] = min($precios[$id] ?? $precio, $precio);
        }

        return $ciudades
            ->filter(fn (Ciudad $ciudad) => isset($precios[$ciudad->id]))
            ->map(fn (Ciudad $destino) => [
                'origen' => $origen,
                'origen_id' => $origen->id,
                'destino' => $destino,
                'destino_id' => $destino->id,
                'precio' => $precios[$destino->id],
            ])
            ->sortBy('precio')
            ->take(4)
            ->values();
    }

    private function vuelosActivos(int $origenId, Carbon $desde, Carbon $ultimoMes, int $plazas): Builder
    {
        return Vuelo::query()
            ->where('origen_ciudad_id', $origenId)
            ->enVenta()
            ->conPlazas($plazas)
            ->whereRaw(Vuelo::SALIDA_PREVISTA_SQL . ' >= ?', [$desde])
            ->whereRaw(Vuelo::SALIDA_PREVISTA_SQL . ' < ?', [$ultimoMes->copy()->startOfMonth()->addMonth()])
            ->with('ofertas');
    }
}
