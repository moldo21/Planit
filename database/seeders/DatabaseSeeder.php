<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesSeeder::class,
            UsuariosSeeder::class,
            PasajerosFrecuentesSeeder::class,
            DestinosSeeder::class,
            AeropuertosSeeder::class,
            RutasSeeder::class,
            EstadosVueloSeeder::class,
            FlightsSeeder::class,
            OfertasSeeder::class,
            FlotaSeeder::class,
            ReservasSeeder::class,
        ]);
    }
}
