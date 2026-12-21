<?php

namespace App\Services;

use App\Models\Asiento;
use App\Models\Reserva;
use App\Models\ReservaPasajero;
use App\Support\Cabina;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class AsientosService
{
    public const PRECIOS = [
        'estandar' => 5,
        'planit_plus' => 10,
        'planit_one' => 15,
        'planit_space' => 20,
    ];

    public function mapaAsientosDisponibles(Reserva $reserva, array $propios = []): array
    {
        $vueloId = $reserva->vuelo_id;
        if ($vueloId) {
            $this->generarAsientosSiNoExisten((int) $vueloId);
        }

        $reservaIdsMismoVuelo = $this->reservaIdsMismoVuelo($reserva);

        $asientosOcupados = ReservaPasajero::query()->toBase()
            ->whereIn('reserva_id', $reservaIdsMismoVuelo)
            ->when($propios, fn ($query) => $query->where('reserva_id', '!=', $reserva->id))
            ->whereNotNull('asiento_codigo')
            ->pluck('asiento_codigo')
            ->map(fn ($a) => strtoupper((string) $a))
            ->toArray();

        // Leer asientos desde asientos_vuelo (con tipo)
        if ($vueloId) {
            $asientosDb = Asiento::query()
                ->where('vuelo_id', (int) $vueloId)
                ->get(['codigo', 'tipo', 'ocupado']);

            $mapa = [];
            foreach ($asientosDb as $a) {
                $codigo = strtoupper($a->codigo);
                if (($a->ocupado && ! in_array($codigo, $propios, true)) || in_array($codigo, $asientosOcupados, true)) {
                    $estado = 'ocupado';
                } else {
                    $estado = 'libre';
                }
                $mapa[$codigo] = ['estado' => $estado, 'tipo' => $a->tipo];
            }

            return $mapa;
        }

        // Fallback si no hay vuelo_id: cabina estándar sin tipos
        $mapa = [];
        foreach (range(1, Cabina::FILAS) as $fila) {
            foreach (Cabina::COLUMNAS as $col) {
                $codigo = $fila . $col;
                if (in_array($codigo, $asientosOcupados, true)) {
                    $estado = 'ocupado';
                } else {
                    $estado = 'libre';
                }
                $mapa[$codigo] = ['estado' => $estado, 'tipo' => 'estandar'];
            }
        }

        return $mapa;
    }

    public function generarAsientosSiNoExisten(int $vueloId): void
    {
        if (Asiento::query()->where('vuelo_id', $vueloId)->count('*') === Cabina::capacidad()) {
            return;
        }

        $ahora = now();
        $registros = [];

        foreach (range(1, Cabina::FILAS) as $fila) {
            $tipo = Cabina::tipoAsiento($fila);
            foreach (Cabina::COLUMNAS as $col) {
                $registros[] = [
                    'vuelo_id' => $vueloId,
                    'codigo' => $fila . $col,
                    'tipo' => $tipo,
                    'ocupado' => false,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }
        }

        // Otra solicitud puede haber creado los mismos asientos mientras se preparaba el mapa.
        Asiento::query()->insertOrIgnore($registros);
    }

    /** Validar de nuevo dentro de la transacción, con el vuelo bloqueado. */
    public function validarAsignacion(Reserva $reserva, array $codigos, array $propios): array
    {
        $mapa = $this->mapaAsientosDisponibles($reserva, $propios);
        if (count($codigos) !== count(array_unique($codigos))) {
            throw ValidationException::withMessages(['pasajeros' => __('No se puede repetir el mismo asiento para dos pasajeros de la reserva.')]);
        }
        foreach ($codigos as $codigo) {
            if (! isset($mapa[$codigo])) {
                throw ValidationException::withMessages(['checkin' => __('El asiento seleccionado no existe en este vuelo.')]);
            }
            if ($mapa[$codigo]['estado'] !== 'libre') {
                throw ValidationException::withMessages(['checkin' => __('El asiento ya está ocupado por otro pasajero de este vuelo.')]);
            }
        }

        return $mapa;
    }

    public function sincronizarOcupacion(int $vueloId, array $anteriores): void
    {
        $pasajeros = DB::table('reserva_pasajeros')
            ->join('reservas', 'reservas.id', '=', 'reserva_pasajeros.reserva_id')
            ->where('reservas.vuelo_id', $vueloId)
            ->whereNotIn('reservas.estado', ['cancelada_usuario', 'cancelada_aerolinea'])
            ->get(['asiento_codigo', 'checkin_confirmado_en']);
        $ocupados = $pasajeros->pluck('asiento_codigo')->filter()->map(fn ($codigo) => strtoupper($codigo))->all();
        $asientos = Asiento::query()->where('vuelo_id', $vueloId);
        $liberados = array_diff($anteriores, $ocupados);
        if ($liberados) {
            $asientos->clone()
                ->whereIn('codigo', $liberados, 'and', false)
                ->update(['ocupado' => false]);
        }
        if ($ocupados) {
            $asientos->clone()
                ->whereIn('codigo', $ocupados, 'and', false)
                ->where('ocupado', false)
                ->update(['ocupado' => true]);
        }

        // Los bebés cuentan como confirmados, pero no consumen una plaza.
        DB::table('vuelos')->where('id', $vueloId)->update([
            'pasajeros_confirmados' => $pasajeros->whereNotNull('checkin_confirmado_en')->count(),
        ]);
    }

    public function reservaIdsMismoVuelo(Reserva $reserva): array
    {
        $salida = CarbonImmutable::parse($reserva->fecha_salida);
        $porHorario = function (Builder $query) use ($reserva, $salida): void {
            $query
                ->where('origen', $reserva->origen)
                ->where('destino', $reserva->destino)
                ->whereBetween('fecha_salida', [$salida->startOfMinute(), $salida->endOfMinute()]);
        };

        $reservas = Reserva::query()
            ->where('estado', '<>', 'cancelada_usuario')
            ->where('estado', '<>', 'cancelada_aerolinea');

        if ($reserva->vuelo_id === null) {
            $reservas->where($porHorario);
        } else {
            // Las reservas antiguas sin identificador solo se pueden asociar por ruta y hora.
            $reservas->where(function (Builder $query) use ($reserva, $porHorario): void {
                $query
                    ->where('vuelo_id', $reserva->vuelo_id)
                    ->orWhere(function (Builder $legacy) use ($porHorario): void {
                        $legacy->whereNull('vuelo_id')->where($porHorario);
                    });
            });
        }

        $ids = $reservas->pluck('id')->all();

        return $ids ?: [$reserva->id];
    }

    public function asignarAsientoAutomatico(array $asientosUsados): string
    {
        $ocupados = array_values(array_unique(array_map(fn ($a) => strtoupper((string) $a), $asientosUsados)));

        // Primero asientos estándar (filas 9-28), luego space (29-30), luego premium (1-8)
        $orden = array_merge(
            range(Cabina::PRIMERA_FILA_ESTANDAR, Cabina::FILAS),
            range(1, Cabina::PRIMERA_FILA_ESTANDAR - 1),
        );

        foreach ($orden as $fila) {
            foreach (Cabina::COLUMNAS as $col) {
                $codigo = $fila . $col;
                if (!in_array($codigo, $ocupados, true)) {
                    return $codigo;
                }
            }
        }

        throw new RuntimeException(__('No quedan asientos disponibles para asignación automática.'));
    }
}
