<?php

namespace App\Support;

enum TipoPasajero: string
{
    case Bebe = 'bebe';
    case Nino = 'nino';
    case Adulto = 'adulto';

    public static function segunEdad(int $anos): self
    {
        return match (true) {
            $anos < 2 => self::Bebe,
            $anos < 16 => self::Nino,
            default => self::Adulto,
        };
    }

    public function grupo(): string
    {
        return match ($this) {
            self::Bebe => 'infantes',
            self::Nino => 'menores',
            self::Adulto => 'adultos',
        };
    }
}
