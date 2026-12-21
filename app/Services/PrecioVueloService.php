<?php

namespace App\Services;

use App\Models\Vuelo;

class PrecioVueloService
{
    private const SUPLEMENTO_COMFORT = 70;

    public function precioVuelo(Vuelo $vuelo, string $plan = 'PLANIT EASY'): float
    {
        $precio = (float) ($vuelo->precio_base > 0 ? $vuelo->precio_base : $vuelo->precio);
        foreach ($vuelo->ofertas as $oferta) {
            if ($oferta->estaActiva()) {
                $precio = min($precio, (float) $oferta->precio_promocional);
            }
        }

        return round($precio + ($plan === 'PLANIT COMFORT' ? self::SUPLEMENTO_COMFORT : 0), 2);
    }

    public function pasajerosFacturables(array $pasajeros): int
    {
        return count($pasajeros['adultos']) + count($pasajeros['menores']);
    }

    public function totalTramo(float $precio, int $personas): float
    {
        return round($precio * $personas, 2);
    }

    public function cotizar(array $seleccion, string $tipoViaje, int $personas, bool $bloquear = false): array
    {
        $tramos = $tipoViaje === 'ida_vuelta' ? ['ida', 'vuelta'] : ['ida'];
        $ids = array_map(fn (string $tramo) => $seleccion["vuelo_{$tramo}_id"], $tramos);
        $consulta = Vuelo::with(['ciudadOrigen', 'ciudadDestino', 'estado']);
        if ($bloquear) {
            $consulta->lockForUpdate()->with(['ofertas' => fn ($query) => $query->lockForUpdate()]);
        } else {
            $consulta->with('ofertas');
        }
        $vuelosPorId = $consulta->findOrFail($ids)->keyBy('id');

        $total = 0;
        $vuelos = [];
        $seleccion['precio_vuelta'] = null;
        foreach ($tramos as $tramo) {
            $vuelo = $vuelosPorId[$seleccion["vuelo_{$tramo}_id"]];
            $vuelos[$tramo] = $vuelo;
            $precio = $this->precioVuelo($vuelo, $seleccion["plan_{$tramo}"]);
            $seleccion["precio_{$tramo}"] = $precio;
            $total += $this->totalTramo($precio, $personas);
        }

        return ['seleccion' => $seleccion, 'vuelos' => $vuelos, 'total' => round($total, 2)];
    }
}
