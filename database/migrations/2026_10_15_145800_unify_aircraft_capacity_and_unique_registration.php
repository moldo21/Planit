<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicada = DB::table('aviones')
            ->select('matricula')
            ->groupBy('matricula')
            ->havingRaw('COUNT(*) > 1')
            ->value('matricula');

        if ($duplicada !== null) {
            throw new RuntimeException("La matrícula {$duplicada} está repetida. Corrígela antes de migrar la flota.");
        }

        if (! Schema::hasIndex('aviones', 'aviones_matricula_unique')) {
            Schema::table('aviones', function (Blueprint $table): void {
                $table->unique('matricula');
            });
        }

        DB::transaction(function (): void {
            // Conservar los identificadores de los tipos, aviones y vuelos ya vinculados.
            DB::table('tipos_aviones')->where('codigo', 'E195')->update([
                'codigo' => 'A20N', 'modelo' => 'Airbus A320neo', 'fabricante' => 'Airbus',
            ]);
            DB::table('tipos_aviones')->update(['capacidad_pasajeros' => 180]);
        });
    }

    public function down(): void
    {
        // Las capacidades anteriores de cada instalación no se pueden reconstruir con seguridad.
        Schema::table('aviones', function (Blueprint $table): void {
            $table->dropUnique(['matricula']);
        });
    }
};
