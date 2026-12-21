<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $geografia = require database_path('data/geografia_aeropuertos.php');

        Schema::table('aeropuertos', function (Blueprint $table): void {
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->string('zona_horaria', 64)->nullable();
        });

        // Mantener los aeropuertos ajenos al catálogo sin inventar coordenadas.
        foreach (DB::table('aeropuertos')->pluck('codigo_iata') as $iata) {
            if (isset($geografia[$iata])) {
                DB::table('aeropuertos')
                    ->where('codigo_iata', $iata)
                    ->update($geografia[$iata]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('aeropuertos', function (Blueprint $table): void {
            $table->dropColumn(['latitud', 'longitud', 'zona_horaria']);
        });
    }
};
