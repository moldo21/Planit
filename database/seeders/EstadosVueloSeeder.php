<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EstadosVueloSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('estados_vuelo')->upsert([
            ['codigo' => 'programado',  'descripcion' => 'Vuelo programado', 'created_at' => now(), 'updated_at' => now()],
            ['codigo' => 'embarcando',  'descripcion' => 'En proceso de embarque', 'created_at' => now(), 'updated_at' => now()],
            ['codigo' => 'en_vuelo',    'descripcion' => 'Actualmente en vuelo', 'created_at' => now(), 'updated_at' => now()],
            ['codigo' => 'retrasado',   'descripcion' => 'Vuelo retrasado', 'created_at' => now(), 'updated_at' => now()],
            ['codigo' => 'aterrizado',  'descripcion' => 'Vuelo finalizado', 'created_at' => now(), 'updated_at' => now()],
            ['codigo' => 'cancelado',   'descripcion' => 'Vuelo cancelado', 'created_at' => now(), 'updated_at' => now()],
        ], ['codigo'], ['descripcion', 'updated_at']);
    }
}
