<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $rutaInvalida = DB::table('rutas')
            ->whereColumn('aeropuerto_origen_id', 'aeropuerto_destino_id')
            ->value('id');

        if ($rutaInvalida !== null) {
            throw new RuntimeException("Corrige la ruta {$rutaInvalida}: el origen y el destino coinciden.");
        }

        // SQLite no admite añadir un CHECK a la tabla existente y en MySQL
        // ambas claves foráneas tienen ON UPDATE CASCADE.
        $validacion = match (DB::getDriverName()) {
            'sqlite' => <<<'SQL'
                WHEN NEW.aeropuerto_origen_id = NEW.aeropuerto_destino_id
                BEGIN
                    SELECT RAISE(ABORT, 'Los aeropuertos de origen y destino deben ser distintos');
                END
                SQL,
            'mysql', 'mariadb' => <<<'SQL'
                BEGIN
                    IF NEW.aeropuerto_origen_id = NEW.aeropuerto_destino_id THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los aeropuertos de origen y destino deben ser distintos';
                    END IF;
                END
                SQL,
        };

        foreach (['INSERT', 'UPDATE'] as $evento) {
            $nombre = 'rutas_validar_' . strtolower($evento);
            DB::unprepared("CREATE TRIGGER {$nombre} BEFORE {$evento} ON rutas FOR EACH ROW {$validacion}");
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS rutas_validar_update');
        DB::unprepared('DROP TRIGGER IF EXISTS rutas_validar_insert');
    }
};
