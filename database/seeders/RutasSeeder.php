<?php

namespace Database\Seeders;

use App\Services\CalculoRutaService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RutasSeeder extends Seeder
{
    public function run(CalculoRutaService $calculo): void
    {
        $aerolineaId = DB::table('aerolineas')->where('codigo_iata', 'PT')->value('id');
        if (! $aerolineaId) {
            $aerolineaId = DB::table('aerolineas')->insertGetId([
                'codigo_iata' => 'PT', 'codigo_icao' => 'PLT', 'nombre' => 'Planit',
                'descripcion' => 'Aerolinea oficial Planit', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $pares = require database_path('data/rutas_directas.php');
        $aeropuertos = DB::table('aeropuertos')->pluck('id', 'codigo_iata');
        $ahora = now();
        $rutas = [];

        foreach ($pares as [$a, $b]) {
            foreach ([[$a, $b], [$b, $a]] as [$origen, $destino]) {
                $rutas[] = [
                    'aerolinea_id' => $aerolineaId,
                    'aeropuerto_origen_id' => $aeropuertos[$origen],
                    'aeropuerto_destino_id' => $aeropuertos[$destino],
                    ...$calculo->calcular($origen, $destino),
                    'estado' => true,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ];
            }
        }

        // Limitar los parámetros por consulta para la demo en SQLite.
        foreach (array_chunk($rutas, 100) as $lote) {
            DB::table('rutas')->upsert($lote, ['aeropuerto_origen_id', 'aeropuerto_destino_id'], [
                'aerolinea_id', 'distancia_km', 'duracion_estimada', 'updated_at',
            ]);
        }
    }
}
