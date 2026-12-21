<?php

namespace App\Support;

class Formato
{
    public static function euros(float $importe): string
    {
        return app()->isLocale('en')
            ? '€'.number_format($importe, 2, '.', ',')
            : number_format($importe, 2, ',', '.').' €';
    }

    public static function edad(int $anios, ?int $meses = null): string
    {
        $years = trans_choice('counts.years', $anios);
        if ($meses === null || $meses === 0) {
            return $years;
        }

        $months = trans_choice('counts.months', $meses);

        return $anios === 0 ? $months : __(':years y :months', compact('years', 'months'));
    }

    public static function motivoCancelacion(string $motivo): string
    {
        if ($motivo === 'Cancelacion operativa del vuelo por la aerolinea') {
            $motivo = 'Cancelación operativa del vuelo por la aerolínea';
        }

        return __($motivo);
    }

    public static function plan(string $nombre): string
    {
        return match ($nombre) {
            'PLANIT EASY' => 'Planit Easy',
            'PLANIT COMFORT' => 'Planit Comfort',
            default => $nombre,
        };
    }

    public static function estado(string $estado): string
    {
        return match ($estado) {
            'programado' => __('Programado'),
            'embarcando' => __('Embarcando'),
            'en_vuelo' => __('En vuelo'),
            'retrasado' => __('Retrasado'),
            'aterrizado' => __('Aterrizado'),
            'cancelado' => __('Cancelado'),
            'confirmada' => __('Confirmada'),
            'datos_pendientes' => __('Datos pendientes'),
            'completada' => __('Completada'),
            'cancelada_usuario' => __('Cancelada por usuario'),
            'cancelada_aerolinea' => __('Cancelada por aerolínea'),
            'pendiente' => __('Pendiente'),
            'completado' => __('Completado'),
            'no_aplicable' => __('No aplicable'),
            default => __(ucfirst(str_replace('_', ' ', $estado))),
        };
    }
}
