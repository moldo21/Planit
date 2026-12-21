<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('estados_vuelo', function (Blueprint $table) {
            $table->renameColumn('nombre', 'codigo');
            $table->dropColumn(['color_badge', 'icono']);
        });

        Schema::table('vuelos', function (Blueprint $table) {
            $table->dateTime('hora_salida_estimada')->nullable();
            $table->dateTime('hora_llegada_estimada')->nullable();
            $table->string('motivo_cancelacion')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vuelos', function (Blueprint $table) {
            $table->dropColumn(['hora_salida_estimada', 'hora_llegada_estimada', 'motivo_cancelacion']);
        });

        Schema::table('estados_vuelo', function (Blueprint $table) {
            $table->renameColumn('codigo', 'nombre');
            $table->string('color_badge', 20)->nullable();
            $table->string('icono', 20)->nullable();
        });

        $colores = [
            'programado' => '#28a745', 'embarcando' => '#17a2b8', 'en_vuelo' => '#007bff',
            'retrasado' => '#ffc107', 'aterrizado' => '#6c757d', 'cancelado' => '#dc3545',
        ];
        foreach ($colores as $nombre => $color) {
            DB::table('estados_vuelo')->where('nombre', $nombre)->update(['color_badge' => $color]);
        }
    }
};
