<?php

namespace App\Services;

use InvalidArgumentException;

class CalculoRutaService
{
    private const RadioTierraKm = 6371;
    private const VelocidadEfectivaKmh = 750;
    private const MinutosRodajeDespegueAterrizaje = 35;
    private const MinutosPorSentido = [
        'AMS-HAM' => 65,
        'HAM-AMS' => 65,
    ];

    private array $aeropuertos;

    public function __construct()
    {
        // Los primeros vuelos se generan antes de poblar la tabla de aeropuertos.
        $this->aeropuertos = require database_path('data/geografia_aeropuertos.php');
    }

    /** @return array{distancia_km: float, duracion_estimada: int} */
    public function calcular(string $origen, string $destino): array
    {
        if ($origen === $destino) {
            throw new InvalidArgumentException('Los aeropuertos de la ruta deben ser distintos.');
        }

        $salida = $this->aeropuertos[$origen] ?? throw new InvalidArgumentException("Faltan coordenadas para {$origen}.");
        $llegada = $this->aeropuertos[$destino] ?? throw new InvalidArgumentException("Faltan coordenadas para {$destino}.");
        $km = $this->distanciaHaversine($salida, $llegada);
        $minutos = self::MinutosRodajeDespegueAterrizaje + 60 * $km / self::VelocidadEfectivaKmh;

        return [
            'distancia_km' => round($km, 2),
            'duracion_estimada' => self::MinutosPorSentido["{$origen}-{$destino}"] ?? (int) round($minutos / 5) * 5,
        ];
    }

    private function distanciaHaversine(array $salida, array $llegada): float
    {
        $latitudOrigen = deg2rad($salida['latitud']);
        $latitudDestino = deg2rad($llegada['latitud']);
        $deltaLongitud = deg2rad($llegada['longitud'] - $salida['longitud']);
        $a = sin(($latitudDestino - $latitudOrigen) / 2) ** 2
            + cos($latitudOrigen) * cos($latitudDestino) * sin($deltaLongitud / 2) ** 2;

        return 2 * self::RadioTierraKm * asin(sqrt(min(1, $a)));
    }
}
