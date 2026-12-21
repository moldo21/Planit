<?php

namespace App\Support;

use Illuminate\Support\Str;

class CityName
{
    public static function label(?string $name): string
    {
        $name = preg_replace('/^Aeropuerto\s+(del?\s+)?/iu', '', trim($name ?? ''));

        $cities = trans('cities', [], 'en');
        if (app()->isLocale('en')) {
            return $cities[Str::ascii($name)] ?? $name;
        }

        return array_search($name, $cities, true) ?: $name;
    }

    /** Nombres guardados que coinciden con el texto mostrado en inglés. */
    public static function matching(string $text): array
    {
        $needle = strtolower(Str::ascii(trim($text)));
        if ($needle === '') {
            return [];
        }

        $names = [];
        foreach (trans('cities', [], 'en') as $name => $translation) {
            if (strtolower($translation) === $needle || (app()->isLocale('en') && str_contains(strtolower($translation), $needle))) {
                $names[] = $name;
                $names[] = "Aeropuerto de {$name}";
                $names[] = "Aeropuerto del {$name}";
            }
        }

        return $names;
    }
}
