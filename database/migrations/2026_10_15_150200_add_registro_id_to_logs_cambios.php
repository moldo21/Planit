<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('logs_cambios', function (Blueprint $table) {
            // La auditoría debe sobrevivir al borrado del registro original.
            $table->unsignedBigInteger('registro_id')->nullable()->index();
        });

        DB::table('pasajeros_frecuentes')->eachById(function (object $pasajero) {
            $id = $pasajero->id;
            $nombre = "{$pasajero->nombre} {$pasajero->apellidos}";
            $logs = DB::table('logs_cambios')->where('tabla_afectada', 'pasajeros_frecuentes')
                ->where('user_id', $pasajero->user_id);
            (clone $logs)->where('descripcion', 'like', "Actualizado pasajero ID {$id}: %")
                ->update(['registro_id' => $id]);

            // Las altas antiguas no guardaban el ID. Exigir también la fecha exacta de alta.
            if ($pasajero->created_at === null) {
                return;
            }
            $altas = $logs->where('accion', 'INSERT')->where('created_at', $pasajero->created_at)
                ->whereIn('descripcion', ["Nuevo pasajero: {$nombre}",
                    "Seeder PF: INSERT pasajero {$nombre} tipo=adulto",
                    "Seeder PF: INSERT pasajero {$nombre} tipo=nino",
                    "Seeder PF: INSERT pasajero {$nombre} tipo=bebe"])->pluck('id');
            if ($altas->count() === 1) {
                DB::table('logs_cambios')->where('id', $altas->first())->update(['registro_id' => $id]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('logs_cambios', function (Blueprint $table) {
            $table->dropIndex(['registro_id']);
            $table->dropColumn('registro_id');
        });
    }
};
