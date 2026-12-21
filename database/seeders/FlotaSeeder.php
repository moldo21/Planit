<?php

namespace Database\Seeders;

use App\Models\Avion;
use App\Models\TipoAvion;
use App\Services\AsignacionAvionService;
use App\Support\Cabina;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FlotaSeeder extends Seeder
{
    private const Modelos = [
        'A320' => ['Airbus', 'Airbus A320'],
        'A321' => ['Airbus', 'Airbus A321'],
        'B737' => ['Boeing', 'Boeing 737'],
        'A20N' => ['Airbus', 'Airbus A320neo'],
    ];

    public function run(AsignacionAvionService $asignacion): void
    {
        DB::transaction(function () use ($asignacion): void {
            $aerolinea = DB::table('aerolineas')->where('codigo_iata', 'PT')->lockForUpdate()->first();
            if (! $aerolinea) {
                throw new RuntimeException('Falta la aerolínea Planit. Carga primero el catálogo de vuelos.');
            }

            $tipos = [];
            foreach (self::Modelos as $codigo => [$fabricante, $modelo]) {
                $tipo = TipoAvion::updateOrCreate(['codigo' => $codigo], [
                    'fabricante' => $fabricante, 'modelo' => $modelo, 'capacidad_pasajeros' => Cabina::capacidad(),
                ]);
                $tipos[] = $tipo->id;
            }

            $asignacion->reorganizar($aerolinea->id, function (int $turnos) use ($aerolinea, $tipos): void {
                $necesarios = max(count($tipos), $turnos);
                $this->completarFlota($aerolinea->id, $tipos, $necesarios);
                $this->command?->info("Planit: {$turnos} turnos de avión según aeropuertos y horarios.");
            });
        }, 3);
    }

    private function completarFlota(int $aerolineaId, array $tipos, int $necesarios): void
    {
        $flota = Avion::where('aerolinea_id', $aerolineaId)
            ->whereHas('tipoAvion', fn ($query) => $query->where('capacidad_pasajeros', Cabina::capacidad()))
            ->get(['id', 'estado']);
        $matriculas = array_fill_keys(Avion::pluck('matricula')->map(fn ($valor) => strtoupper($valor))->all(), true);
        $objetivos = ['activo' => $necesarios, 'mantenimiento' => max(1, (int) ceil($necesarios / 20)), 'fuera_de_servicio' => 1];
        $totalFlota = $flota->count();
        $secuencia = 0;
        $nuevos = [];
        $ahora = now();
        foreach ($objetivos as $estado => $cantidad) {
            $existentes = $flota->where('estado', $estado)->count();
            for ($i = $existentes; $i < $cantidad; $i++) {
                do {
                    $matricula = $this->matricula($secuencia++);
                } while (isset($matriculas[$matricula]));

                $indice = $totalFlota + count($nuevos);
                $tipo = $tipos[$indice % count($tipos)];
                $antiguedad = 1 + ($indice * 5 % 9);
                $nuevos[] = [
                    'matricula' => $matricula,
                    'tipo_avion_id' => $tipo,
                    'aerolinea_id' => $aerolineaId,
                    'año_fabricacion' => $ahora->year - $antiguedad,
                    'horas_vuelo' => $antiguedad * (2100 + ($indice * 137 % 1100)),
                    'estado' => $estado,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }
        }

        foreach (array_chunk($nuevos, 100) as $lote) {
            Avion::insert($lote);
        }
    }

    private function matricula(int $numero): string
    {
        if ($numero >= 26 ** 3) {
            throw new RuntimeException('Se han agotado las matrículas de demostración.');
        }

        return 'EC-'.chr(65 + intdiv($numero, 676)).chr(65 + intdiv($numero, 26) % 26).chr(65 + $numero % 26);
    }
}
