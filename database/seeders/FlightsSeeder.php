<?php

namespace Database\Seeders;

use App\Services\AsignacionAvionService;
use App\Services\EstadoVueloService;
use App\Support\Cabina;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FlightsSeeder extends Seeder
{
    private const InicioJornada = 6 * 60;
    private const FinJornada = 23 * 60 + 45;
    private const Bases = ['MAD', 'BCN', 'LPA', 'TFS', 'AMS', 'CDG', 'FRA', 'LHR', 'FCO'];
    private const FueraSchengen = ['CAI', 'CMN', 'CZL', 'DUB', 'FEZ', 'IST', 'LHR', 'NDR', 'RAK', 'TIA', 'TNG'];

    // Prefijo, número, terminales de salida y llegada, tripulación.
    private const Configuracion = [
        'BCN-LPA' => ['PT', 3004, 'T1', 'T2', 6],
        'LPA-BCN' => ['PT', 3010, 'T1', 'T2', 6],
        'MAD-LPA' => ['PT', 3020, 'T4', 'T2', 6],
        'BCN-MAD' => ['PT', 3030, 'T1', 'T4', 6],
        'MAD-CDG' => ['PT', 2001, 'T4', 'T2E', 7],
        'BCN-LHR' => ['PT', 5001, 'T1', 'T5', 6],
        'LIS-BCN' => ['PT', 3040, 'T1', 'T1', 6],
        'CDG-MAD' => ['PT', 2003, 'T2E', 'T4', 7],
        'BCN-LIS' => ['PT', 5005, 'T1', 'T1', 6],
        'MAD-BCN' => ['PT', 2010, 'T4', 'T1', 7],
        'BCN-AMS' => ['PT', 3050, 'T1', 'T3', 6],
        'AMS-BCN' => ['PT', 3055, 'T3', 'T1', 6],
        'MAD-DUB' => ['PT', 2020, 'T4', 'T1', 7],
        'DUB-MAD' => ['PT', 2025, 'T1', 'T4', 7],
        'BCN-FCO' => ['PT', 4001, 'T2', 'T3', 5],
        'FCO-BCN' => ['PT', 4005, 'T3', 'T2', 5],
        'MAD-ZRH' => ['PT', 2030, 'T4', 'TA', 7],
        'ZRH-MAD' => ['PT', 2035, 'TA', 'T4', 7],
        'BCN-DUB' => ['PT', 5010, 'T1', 'T1', 6],
        'MAD-FCO' => ['PT', 2040, 'T4', 'T3', 7],
        'MAD-AMS' => ['PT', 2050, 'T4', 'T3', 7],
        'LHR-BCN' => ['PT', 5015, 'T5', 'T1', 6],
        'LPA-MAD' => ['PT', 3060, 'T2', 'T4', 6],
    ];

    public function run(EstadoVueloService $estados): void
    {
        $ahora = CarbonImmutable::now()->startOfMinute();
        $ids = DB::table('estados_vuelo')->pluck('id', 'codigo');
        $rutas = DB::table('rutas as r')
            ->join('aeropuertos as o', 'o.id', '=', 'r.aeropuerto_origen_id')
            ->join('aeropuertos as d', 'd.id', '=', 'r.aeropuerto_destino_id')
            ->where('r.estado', true)
            ->get(['r.*', 'o.codigo_iata as origen', 'd.codigo_iata as destino',
                'o.ciudad_id as origen_id', 'd.ciudad_id as destino_id', 'o.ciudad as desde', 'd.ciudad as hasta'])
            ->keyBy(fn ($ruta) => "{$ruta->origen}-{$ruta->destino}");

        $semana = $this->rotaciones($rutas);
        $inicio = $ahora->startOfDay()->addDay();
        $existentes = DB::table('vuelos')
            ->where('codigo', 'like', 'PLT-%')
            ->pluck('codigo')
            ->flip();
        $programados = DB::table('vuelos')
            ->where('codigo', 'like', 'PLT-%')
            ->whereBetween('fecha_salida', [$inicio, $inicio->addWeeks(12)])
            ->select(['ruta_id', 'fecha_salida'])
            ->cursor()
            ->mapWithKeys(fn ($vuelo) => [$vuelo->ruta_id.':'.substr($vuelo->fecha_salida, 0, 10) => true])
            ->all();

        $lote = [];
        for ($dia = 0; $dia < 84; $dia++) {
            $fecha = $inicio->addDays($dia);
            foreach ($semana[$fecha->dayOfWeekIso] as [$ruta, $minuto]) {
                $salida = $fecha->addMinutes($minuto);
                $codigo = "PLT-{$ruta->origen}{$ruta->destino}-".$salida->format('ymdH');
                if ($existentes->has($codigo) || isset($programados[$ruta->id.':'.$fecha->toDateString()])) {
                    continue;
                }

                $lote[] = $this->vuelo($ruta, $salida, $codigo, $ids['programado']);
                if (count($lote) === 30) {
                    DB::table('vuelos')->insert($lote);
                    $lote = [];
                }
            }
        }
        if ($lote) {
            DB::table('vuelos')->insert($lote);
        }

        $this->ejemplos($rutas, $ids, $ahora, $estados);
    }

    private function rotaciones(Collection $rutas): array
    {
        $semana = array_fill(1, 7, []);
        $turnos = [];
        $pares = require database_path('data/rutas_directas.php');
        $escala = AsignacionAvionService::MINUTOS_ESCALA;

        // Colocar primero los trayectos largos y completar los huecos con los cortos.
        $duracion = fn ($par) => $rutas->get(implode('-', $par))?->duracion_estimada ?? 0;
        usort($pares, fn ($a, $b) => $duracion($b) <=> $duracion($a));
        foreach ($pares as [$base, $destino]) {
            $ida = $rutas->get("{$base}-{$destino}");
            $vuelta = $rutas->get("{$destino}-{$base}");
            if (! $ida || ! $vuelta) {
                continue;
            }

            $principal = in_array($base, self::Bases, true) && in_array($destino, self::Bases, true);
            $frecuente = $principal || in_array("{$base}-{$destino}", ['AMS-HAM', 'AMS-DUS'], true);
            $patron = $frecuente ? [0, 2, 4] : [0, 3];
            $bloque = $ida->duracion_estimada + $vuelta->duracion_estimada + 2 * $escala;
            $turnos[$base] ??= array_fill(1, 7, []);
            $dias = $this->diasDeServicio($patron, $turnos[$base], $semana);
            foreach ($dias as $dia) {
                $disponibles = $turnos[$base][$dia];
                arsort($disponibles);
                $turno = count($disponibles);
                $margen = self::FinJornada - self::InicioJornada - $bloque + $escala;
                $desfase = 15 * (($turno + $dia + ord($base[0])) % 6);
                $salida = self::InicioJornada + min($desfase, max(0, $margen));
                foreach ($disponibles as $indice => $libre) {
                    if ($libre + $bloque - $escala <= self::FinJornada) {
                        $turno = $indice;
                        $salida = $libre;
                        break;
                    }
                }

                $semana[$dia][] = [$ida, $salida];
                $semana[$dia][] = [$vuelta, $salida + $ida->duracion_estimada + $escala];
                $turnos[$base][$dia][$turno] = $salida + $bloque;
            }
        }

        return $semana;
    }

    private function diasDeServicio(array $patron, array $turnos, array $semana): array
    {
        $mejor = null;
        $elegidos = [];
        for ($inicio = 0; $inicio < 7; $inicio++) {
            $dias = array_map(fn ($offset) => 1 + ($inicio + $offset) % 7, $patron);
            $carga = 0;
            $salidas = 0;
            foreach ($dias as $dia) {
                $carga += array_sum($turnos[$dia]) - count($turnos[$dia]) * self::InicioJornada;
                $salidas += count($semana[$dia]);
            }
            if ($mejor === null || [$carga, $salidas] < $mejor) {
                $mejor = [$carga, $salidas];
                $elegidos = $dias;
            }
        }

        return $elegidos;
    }

    private function vuelo(object $ruta, CarbonImmutable $salida, string $codigo, int $estado): array
    {
        $clave = "{$ruta->origen}-{$ruta->destino}";
        [$prefijo, $numero, $desde, $hasta, $tripulacion] = self::Configuracion[$clave]
            ?? ['PT', 6000 + $ruta->id, 'T1', 'T1', 6];
        $precio = round(24 + $ruta->distancia_km * 0.065, 2);
        $llegada = $salida->addMinutes((int) $ruta->duracion_estimada);

        return [
            'codigo' => $codigo,
            'numero_vuelo' => $prefijo.$numero,
            'ruta_id' => $ruta->id,
            'aerolinea_id' => $ruta->aerolinea_id,
            'origen_ciudad_id' => $ruta->origen_id,
            'destino_ciudad_id' => $ruta->destino_id,
            'origen' => $ruta->desde,
            'destino' => $ruta->hasta,
            'fecha_salida' => $salida,
            'fecha_llegada' => $llegada,
            'hora_salida_programada' => $salida,
            'hora_llegada_programada' => $llegada,
            'terminal' => $desde,
            'terminal_salida' => $desde,
            'terminal_llegada' => $hasta,
            'tripulacion_cantidad' => $tripulacion,
            'estado_id' => $estado,
            'activo' => true,
            'es_schengen' => ! array_intersect([$ruta->origen, $ruta->destino], self::FueraSchengen),
            'precio_base' => $precio,
            'precio' => $precio,
            'tipo_tarifa' => 'planit_easy',
            'asientos_disponibles' => Cabina::capacidad(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function ejemplos(Collection $rutas, Collection $ids, CarbonImmutable $ahora, EstadoVueloService $estados): void
    {
        // Número, trayecto, minutos hasta la salida y demora prevista.
        $ejemplos = [
            ['PT9001', 'MAD-BCN', -180, 0],
            ['PT9002', 'BCN-LPA', -60, 0],
            ['PT9003', 'MAD-CDG', 30, 0],
            ['PT9004', 'BCN-FCO', -20, 90],
            ['PT9005', 'MAD-FCO', 120, 0],
            ['PT9010', 'TFS-AMS', 720, 0],
            ['PT9011', 'AGP-AMS', 960, 0],
            ['PT9012', 'TFS-FCO', -4320, 0],
        ];

        foreach ($ejemplos as [$numero, $clave, $minutos, $demora]) {
            $codigo = "DEMO-{$numero}";
            $reservado = DB::table('vuelos')
                ->where('codigo', $codigo)
                ->whereExists(function ($query) {
                    $query->selectRaw('1')->from('reservas')
                        ->whereColumn('reservas.vuelo_id', 'vuelos.id')
                        ->orWhereColumn('reservas.vuelo_vuelta_id', 'vuelos.id');
                })->exists();
            if ($reservado || ! $rutas->has($clave)) {
                continue;
            }

            $salida = $ahora->addMinutes($minutos);
            $datos = $this->vuelo($rutas[$clave], $salida, $codigo, $ids['programado']);
            $llegada = $datos['fecha_llegada'];
            $datos['numero_vuelo'] = $numero;
            $datos['hora_salida_estimada'] = $demora ? $salida->addMinutes($demora) : null;
            $datos['hora_llegada_estimada'] = $demora ? $llegada->addMinutes($demora) : null;
            $datos['hora_salida_real'] = $salida->addMinutes($demora)->lte($ahora) ? $salida->addMinutes($demora) : null;
            $datos['hora_llegada_real'] = $llegada->addMinutes($demora)->lte($ahora) ? $llegada->addMinutes($demora) : null;
            if ($numero === 'PT9005') {
                $datos['activo'] = false;
                $datos['motivo_cancelacion'] = 'Cancelación operativa del vuelo por la aerolínea';
                $datos['terminal_llegada'] = null;
                $datos['estado_id'] = $ids['cancelado'];
            } else {
                $datos['estado_id'] = $ids[$estados->resolver((object) $datos, $ahora)];
            }

            DB::table('vuelos')->updateOrInsert(['codigo' => $codigo], $datos);
        }
    }
}
