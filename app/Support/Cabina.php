<?php

namespace App\Support;

final class Cabina
{
    public const FILAS = 30;

    public const COLUMNAS = ['A', 'B', 'C', 'D', 'E', 'F'];

    public const PRIMERA_FILA_ESTANDAR = 9;

    public static function capacidad(): int
    {
        return self::FILAS * count(self::COLUMNAS);
    }

    public static function tipoAsiento(int $fila): string
    {
        return match (true) {
            $fila <= 3 => 'planit_plus',
            $fila < self::PRIMERA_FILA_ESTANDAR => 'planit_one',
            $fila > self::FILAS - 2 => 'planit_space',
            default => 'estandar',
        };
    }
}
