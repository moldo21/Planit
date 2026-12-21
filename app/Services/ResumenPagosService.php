<?php

namespace App\Services;

use App\Models\Pago;
use App\Models\Reserva;

class ResumenPagosService
{
    public function resumir(Reserva $reserva): array
    {
        $pagos = $reserva->pagos->where('estado', 'completado');
        $compras = $pagos->where('concepto', Pago::COMPRA_INICIAL);
        $extras = $pagos->where('concepto', Pago::EXTRAS_CHECKIN);
        $filas = [];
        if ($compras->isNotEmpty()) {
            $filas[] = [__('Compra inicial'), $reserva->nombrePlanTarifa(), $compras->sum('cantidad')];
        }

        if ($extras->isNotEmpty()) {
            $filas = array_merge($filas, $this->desglosarExtras($reserva, $extras->sum('cantidad')));
        }

        return [
            'filas' => $filas,
            'total' => $pagos->isEmpty() ? null : $pagos->sum('cantidad'),
            'sinCompra' => $compras->isEmpty(),
        ];
    }

    private function desglosarExtras(Reserva $reserva, float $total): array
    {
        $filas = [];
        $maletas = [];
        foreach ($reserva->checkinEventos->keyBy('reserva_pasajero_id') as $evento) {
            $datos = $evento->meta;
            if (($datos['importe_asiento'] ?? 0) > 0) {
                $tipo = match ($datos['tipo_asiento'] ?? null) {
                    'estandar' => __('Estándar'),
                    'planit_plus' => 'PlanIT+',
                    'planit_one' => 'PlanIT One',
                    'planit_space' => 'PlanIT Space',
                    default => null,
                };
                $detalle = implode(' · ', array_filter([$tipo, $datos['asiento'] ?? null]));
                $filas[] = [__('Selección de asiento'), $detalle, $datos['importe_asiento']];
            }

            if (($datos['maletas_extra'] ?? 0) > 0) {
                $peso = $datos['peso_equipaje'] ?? 15;
                $maletas[$peso]['cantidad'] = ($maletas[$peso]['cantidad'] ?? 0) + $datos['maletas_extra'];
                $maletas[$peso]['importe'] = ($maletas[$peso]['importe'] ?? 0) + ($datos['importe_equipaje'] ?? 0);
            }
        }

        foreach ($maletas as $peso => $grupo) {
            $filas[] = [__('Equipaje adicional'), "{$grupo['cantidad']} × {$peso} kg", $grupo['importe']];
        }

        // Si faltan datos históricos, mostrar el pago real sin aplicar tarifas actuales.
        if (! $filas || round(array_sum(array_column($filas, 2)), 2) !== round($total, 2)) {
            return [[__('Extras del check-in'), null, $total]];
        }

        return $filas;
    }
}
