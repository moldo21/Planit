<?php

use App\Services\PlazasService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->unsignedSmallInteger('plazas_reservadas')->nullable();
        });

        DB::transaction(fn () => PlazasService::inicializarReservas(migracion: true));
    }

    public function down(): void
    {
        Schema::table('reservas', function (Blueprint $table) {
            $table->dropColumn('plazas_reservadas');
        });
    }
};
