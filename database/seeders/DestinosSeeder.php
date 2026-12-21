<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DestinosSeeder extends Seeder
{
    public function run(): void
    {
        $catalogo = require database_path('data/ciudades.php');
        $ciudades = [];
        foreach ($catalogo as $iata => [$nombre, $pais, $latitud, $longitud, $imagen]) {
            $ciudades[] = [
                'codigo_iata' => $iata,
                'nombre' => $nombre,
                'pais' => $pais,
                'latitud' => $latitud,
                'longitud' => $longitud,
                'imagen' => $imagen,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('ciudades')->upsert($ciudades, ['codigo_iata'], ['nombre', 'pais', 'latitud', 'longitud', 'imagen', 'updated_at']);
    }
}
