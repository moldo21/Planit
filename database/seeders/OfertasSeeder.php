<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OfertasSeeder extends Seeder
{
    public function run(): void
    {
        // Una promoción por origen en vuelos que salen dentro de una a tres semanas.
        $ids = DB::table('vuelos')
            ->where('codigo', 'like', 'PLT-%')
            ->whereNotNull('ruta_id')
            ->where('activo', true)
            ->whereBetween('fecha_salida', [today()->addWeek(), today()->addWeeks(3)])
            ->groupBy('origen_ciudad_id')
            ->selectRaw('MIN(id) as vuelo_id')
            ->pluck('vuelo_id');
        $vuelos = DB::table('vuelos')->whereIn('id', $ids)->get();
        foreach ($vuelos as $vuelo) {
            DB::table('ofertas')->updateOrInsert([
                'vuelo_id' => $vuelo->id,
                'nombre' => 'Planit -15%',
            ], [
                'descuento' => 15,
                'precio_promocional' => round($vuelo->precio_base * 0.85, 2),
                'fecha_inicio' => today(),
                'fecha_fin' => today()->addDays(6),
                'cupo' => 20,
                'activo' => true,
                'updated_at' => now(),
            ]);
        }
    }
}
