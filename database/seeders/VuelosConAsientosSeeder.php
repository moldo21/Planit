<?php

namespace Database\Seeders;

use App\Services\AsientosService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class VuelosConAsientosSeeder extends Seeder
{
    public function run(AsientosService $asientos): void
    {
        // Precargar mapas opcionales sin crear vuelos ajenos al catálogo.
        $ids = DB::table('vuelos')
            ->where('codigo', 'like', 'PLT-%')
            ->whereNotNull('ruta_id')
            ->where('activo', true)
            ->where('fecha_salida', '>', now())
            ->orderBy('fecha_salida')
            ->orderBy('id')
            ->limit(20)
            ->pluck('id');

        foreach ($ids as $id) {
            $asientos->generarAsientosSiNoExisten($id);
        }
    }
}
