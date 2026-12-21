<?php

namespace App\Services;

use App\Models\Reserva;
use App\Models\Vuelo;
use App\Support\Cabina;
use DomainException;
use Illuminate\Support\Facades\DB;

class PlazasService
{
    // La condición y el descuento se ejecutan en una sola escritura dentro de la compra.
    public static function reservar(int $vueloId, int $plazas): void
    {
        if ($plazas < 1 || $plazas > Cabina::capacidad() || ! Vuelo::query()
            ->enVenta()
            ->whereKey($vueloId)
            ->conPlazas($plazas)
            ->toBase()
            ->decrement('asientos_disponibles', $plazas)) {
            if (! Vuelo::query()->enVenta()->whereKey($vueloId)->exists()) {
                throw new DomainException(__('Este vuelo ya no está a la venta. Busca otro vuelo.'));
            }

            throw new DomainException(__('No quedan suficientes plazas. Busca otro vuelo.'));
        }
    }

    public static function liberar(Reserva $reserva): void
    {
        if ($reserva->vuelo_id && $reserva->plazas_reservadas > 0) {
            self::devolver($reserva->vuelo_id, $reserva->plazas_reservadas);
        }
    }

    public static function devolver(int $vueloId, int $plazas): void
    {
        if ($plazas <= 0) {
            return;
        }

        $capacidad = Cabina::capacidad();
        DB::update(
            'UPDATE vuelos SET asientos_disponibles = CASE WHEN asientos_disponibles + ? > ? THEN ? ELSE asientos_disponibles + ? END WHERE id = ?',
            [$plazas, $capacidad, $capacidad, $plazas, $vueloId],
        );
    }

    public static function inicializarReservas(bool $migracion = false): void
    {
        $pendientes = [];
        $validacion = app(ValidacionCheckinService::class);
        Reserva::query()
            ->whereNotNull('vuelo_id')
            ->whereNull('plazas_reservadas')
            ->with('pasajeros')
            ->chunkById(200, function ($reservas) use ($validacion, &$pendientes) {
                foreach ($reservas as $reserva) {
                    $plazas = $reserva->pasajeros->reject(
                        fn ($pasajero) => $validacion->esBebeEnReserva($pasajero, $reserva)
                    )->count();
                    if (! in_array($reserva->estado, ['cancelada_usuario', 'cancelada_aerolinea'], true)) {
                        $id = $reserva->vuelo_id;
                        $pendientes[$id] = ($pendientes[$id] ?? 0) + $plazas;
                    }
                    DB::table('reservas')->where('id', $reserva->id)->update(['plazas_reservadas' => $plazas]);
                }
            });

        // Antes del cambio, el check-in ya descontaba los asientos asignados del mapa.
        foreach ($pendientes as $vueloId => $vendidas) {
            $disponibles = DB::table('vuelos')->where('id', $vueloId)->value('asientos_disponibles');
            $yaDescontados = 0;
            if ($migracion) {
                $mapa = DB::table('asientos_vuelo')->where('vuelo_id', $vueloId);
                $capacidad = $mapa->count();
                $ocupados = $mapa->where('ocupado', true)->count();
                if ($capacidad && (int) $disponibles === $capacidad - $ocupados) {
                    $yaDescontados = $ocupados;
                }
            }
            $libres = max(0, $disponibles - max(0, $vendidas - $yaDescontados));
            DB::table('vuelos')->where('id', $vueloId)->update(['asientos_disponibles' => $libres]);
        }
    }
}
