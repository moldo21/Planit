<?php

namespace App\Support;

class CountryName
{
    // Los registros antiguos pueden contener nombres sin tildes ni eñes.
    private const ALIASES = [
        'Arabia Saudi' => 'Arabia Saudí',
        'Belgica' => 'Bélgica',
        'Canada' => 'Canadá',
        'Emiratos Arabes Unidos' => 'Emiratos Árabes Unidos',
        'Espana' => 'España',
        'Hungria' => 'Hungría',
        'Japon' => 'Japón',
        'Mexico' => 'México',
        'Paises Bajos' => 'Países Bajos',
        'Peru' => 'Perú',
        'Republica Checa' => 'República Checa',
        'Rumania' => 'Rumanía',
        'Sudafrica' => 'Sudáfrica',
        'Turquia' => 'Turquía',
    ];

    public static function canonical(?string $country): string
    {
        return self::ALIASES[$country] ?? $country ?? '';
    }

    public static function label(?string $country): string
    {
        $name = self::canonical($country);

        return app()->isLocale('en') ? (__('countries')[$name] ?? $name) : $name;
    }
}
