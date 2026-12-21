<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AeropuertosSeeder extends Seeder
{
    public function run(): void
    {
        $catalogo = require database_path('data/aeropuertos.php');
        $geografia = require database_path('data/geografia_aeropuertos.php');
        $ciudades = DB::table('ciudades')->get()->keyBy('codigo_iata');
        $filas = [];
        foreach ($geografia as $iata => $datos) {
            $ciudad = $ciudades[$iata];
            $filas[] = [
                'codigo_iata' => $iata,
                'codigo_icao' => $catalogo[$iata]['icao'],
                'nombre' => $catalogo[$iata]['nombre'],
                'ciudad' => $ciudad->nombre,
                'pais' => $ciudad->pais,
                'ciudad_id' => $ciudad->id,
                ...$datos,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('aeropuertos')->upsert($filas, ['codigo_iata'], [
            'codigo_icao', 'nombre', 'ciudad', 'pais', 'ciudad_id', 'latitud', 'longitud', 'zona_horaria', 'updated_at',
        ]);
    }
}
