<?php

namespace App\Services;

use App\Models\Equipaje;
use App\Models\Pasajero;
use App\Models\Reserva;
use App\Models\ReservaPasajero;
use Illuminate\Database\Eloquent\Collection;

class EquipajeService
{
    public const PESO_CHECKIN = 15;
    public const PRECIO_CHECKIN = 25.00;

    public function guardarExtraCheckin(Reserva $reserva, ReservaPasajero $pasajero, int $cantidad): void
    {
        // Sin vuelo asociado, el evento individual conserva la cantidad histórica.
        if ($reserva->vuelo_id === null) {
            return;
        }

        if ($pasajero->pasajero_id === null) {
            if ($cantidad === 0) {
                return;
            }

            $this->vincularPasajero($reserva, $pasajero);
        }

        $clave = [
            'pasajero_id' => $pasajero->pasajero_id,
            'vuelo_id' => $reserva->vuelo_id,
            'tipo' => 'facturado',
            'peso' => (string) self::PESO_CHECKIN,
        ];

        if ($cantidad === 0) {
            Equipaje::query()->where($clave)->delete();

            return;
        }

        Equipaje::query()->updateOrCreate($clave, [
            'cantidad' => $cantidad,
            'precio' => self::PRECIO_CHECKIN,
        ]);
    }

    private function vincularPasajero(Reserva $reserva, ReservaPasajero $pasajero): void
    {
        // La confirmación ya ha guardado y bloqueado esta fila dentro de la transacción.
        $pasajero->refresh();
        if ($pasajero->pasajero_id !== null) {
            return;
        }

        $edad = $pasajero->fecha_nacimiento->diffInYears($reserva->fecha_salida);
        $compra = Pasajero::create([
            'reserva_id' => $reserva->id,
            'nombre' => $pasajero->nombre,
            'apellidos' => $pasajero->apellidos,
            'fecha_nacimiento' => $pasajero->fecha_nacimiento,
            'documento_identidad' => $pasajero->numero_documento,
            'tipo' => match (true) {
                $edad < 2 => 'bebe',
                $edad < 16 => 'nino',
                default => 'adulto',
            },
        ]);

        $pasajero->pasajero_id = $compra->id;
        $pasajero->save();
    }

    public function resumenParaGuardar(Reserva $reserva): string
    {
        return $this->resumenReserva($reserva)['resumen_base'];
    }

    public function resumenReserva(Reserva $reserva): array
    {
        return $this->resumenReservas(new Collection([$reserva]))[$reserva->id];
    }

    /** Devuelve los resúmenes por ID de reserva, con los pasajeros por ID de check-in. */
    public function resumenReservas(Collection $reservas): array
    {
        if ($reservas->isEmpty()) {
            return [];
        }

        // Las listas pueden tener pasajeros precargados sin pasajero_id. Cargar los
        // datos completos en copias evita sustituir las relaciones de esas vistas.
        $copias = $reservas->map(fn (Reserva $reserva) => $reserva->withoutRelations());
        $copias->load([
            'pasajeros',
            'checkinEventos' => fn ($query) => $query
                ->where('tipo', 'checkin_confirmado')
                ->whereNotNull('reserva_pasajero_id')
                ->orderBy('id')
                ->select(['id', 'reserva_id', 'reserva_pasajero_id', 'meta']),
        ]);

        $copias->filter(fn (Reserva $reserva) => $reserva->vuelo_id !== null)
            ->load([
                'pasajerosCompra:id,reserva_id',
                'pasajerosCompra.equipajes' => fn ($query) => $query->where('tipo', 'facturado'),
            ]);

        return $copias->mapWithKeys(fn (Reserva $reserva) => [
            $reserva->id => $this->desglosar($reserva),
        ])->all();
    }

    private function desglosar(Reserva $reserva): array
    {
        $incluido = match ($reserva->planTarifaNormalizado()) {
            'planit_comfort', 'planit comfort' => [23 => 1],
            default => [],
        };
        $eventos = $reserva->checkinEventos->keyBy('reserva_pasajero_id');
        $extras = [];
        $compradores = $reserva->vuelo_id === null ? [] : $reserva->pasajerosCompra;
        foreach ($compradores as $comprador) {
            foreach ($comprador->equipajes as $maleta) {
                if ((int) $maleta->vuelo_id !== (int) $reserva->vuelo_id) {
                    continue;
                }

                $peso = (int) $maleta->peso;
                if ($peso > 0 && $maleta->cantidad > 0) {
                    $extras[$comprador->id][$peso] = ($extras[$comprador->id][$peso] ?? 0) + $maleta->cantidad;
                }
            }
        }

        $pasajeros = [];
        $total = $this->grupos();
        foreach ($reserva->pasajeros as $pasajero) {
            $compraId = $pasajero->pasajero_id ?? null;
            $pesos = $extras[$compraId] ?? [];
            unset($extras[$compraId]);

            // Antes de guardar las piezas de 15 kg, solo constaban en el último evento individual.
            $evento = $eventos->get($pasajero->id);
            $cantidad = $pesos[self::PESO_CHECKIN] ?? (int) ($evento?->meta['maletas_extra'] ?? 0);
            unset($pesos[self::PESO_CHECKIN]);

            $grupos = $this->grupos($pesos, $cantidad);
            $grupos['cabina'] = [10 => 1];
            $grupos['incluido'] = $incluido;
            $pasajeros[$pasajero->id] = [
                'nombre' => trim("{$pasajero->nombre} {$pasajero->apellidos}"),
                ...$this->resumir($grupos),
            ];
            $this->acumular($total, $grupos);
        }

        // En reservas antiguas puede haber compras sin una correspondencia individual segura.
        $sinAsignar = $this->grupos();
        foreach ($extras as $pesos) {
            $cantidad = $pesos[self::PESO_CHECKIN] ?? 0;
            unset($pesos[self::PESO_CHECKIN]);
            $this->acumular($sinAsignar, $this->grupos($pesos, $cantidad));
        }
        $this->acumular($total, $sinAsignar);

        return [
            'pasajeros' => $pasajeros,
            'sin_asignar' => $this->resumir($sinAsignar),
            ...$this->resumir($total),
        ];
    }

    /** Cada grupo usa el peso en kg como clave y el número de piezas como valor. */
    private function grupos(array $compra = [], int $checkin = 0): array
    {
        return [
            'cabina' => [],
            'incluido' => [],
            'compra' => $compra,
            'checkin' => $checkin > 0 ? [self::PESO_CHECKIN => $checkin] : [],
        ];
    }

    private function acumular(array &$total, array $grupos): void
    {
        foreach ($grupos as $grupo => $piezas) {
            foreach ($piezas as $peso => $cantidad) {
                $total[$grupo][$peso] = ($total[$grupo][$peso] ?? 0) + $cantidad;
            }
        }
    }

    private function resumir(array $grupos): array
    {
        $facturado = [];
        foreach (['incluido', 'compra', 'checkin'] as $grupo) {
            foreach ($grupos[$grupo] as $peso => $cantidad) {
                $facturado[$peso] = ($facturado[$peso] ?? 0) + $cantidad;
            }
        }

        $partes = [];
        if ($grupos['cabina']) {
            $partes[] = 'Mano: ' . $this->formatear($grupos['cabina']);
        }
        if ($facturado) {
            $partes[] = 'Facturado: ' . $this->formatear($facturado);
        }
        $texto = implode(' | ', $partes);

        return [
            ...$grupos,
            'facturado' => $facturado,
            'total_piezas' => array_sum($grupos['cabina']) + array_sum($facturado),
            'resumen_base' => $texto,
            'resumen' => app()->isLocale('en') ? strtr($texto, __('booking')) : $texto,
        ];
    }

    private function formatear(array $piezas): string
    {
        ksort($piezas);
        $lineas = [];
        foreach ($piezas as $peso => $cantidad) {
            $lineas[] = "{$cantidad} × {$peso} kg";
        }

        return implode(', ', $lineas);
    }
}
