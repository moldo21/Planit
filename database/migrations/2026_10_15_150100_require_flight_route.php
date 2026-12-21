<?php

use App\Services\CalculoRutaService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(fn () => $this->vincularHistoricos());
        $this->cambiarClave(true);
        $this->protegerTrayectos();
    }

    public function down(): void
    {
        foreach (['vuelos_ruta_insert', 'vuelos_ruta_update', 'rutas_con_vuelos', 'aeropuertos_con_vuelos', 'ciudades_con_vuelos'] as $nombre) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$nombre}");
        }
        $this->cambiarClave(false);
    }

    private function vincularHistoricos(): void
    {
        if (! DB::table('vuelos')->exists()) {
            return;
        }

        $aeropuertos = DB::table('aeropuertos')->get()->keyBy('id');
        $porCiudad = $aeropuertos->groupBy('ciudad_id');
        $porNombre = $aeropuertos->groupBy('ciudad');
        $rutas = DB::table('rutas')->get()->keyBy('id');
        $porPar = $rutas->keyBy(fn ($r) => "{$r->aeropuerto_origen_id}-{$r->aeropuerto_destino_id}");
        $catalogo = [];
        foreach (require database_path('data/rutas_directas.php') as [$a, $b]) {
            $catalogo["{$a}-{$b}"] = $catalogo["{$b}-{$a}"] = true;
        }
        $calculo = new CalculoRutaService();
        $geografia = require database_path('data/geografia_aeropuertos.php');
        $planit = DB::table('aerolineas')->where('codigo_iata', 'PT')->value('id');

        foreach (DB::table('vuelos')->lazyById(500) as $vuelo) {
            $ruta = $rutas->get($vuelo->ruta_id);
            $extremos = [];
            foreach (['origen', 'destino'] as $lado) {
                $ciudad = $vuelo->{"{$lado}_ciudad_id"};
                $opciones = $ciudad ? $porCiudad->get($ciudad) : $porNombre->get($vuelo->$lado);
                $aeropuerto = $ruta ? $aeropuertos->get($ruta->{"aeropuerto_{$lado}_id"})
                    : ($opciones?->count() === 1 ? $opciones->first() : null);
                if (! $aeropuerto?->ciudad_id || ($ciudad && $ciudad !== $aeropuerto->ciudad_id)) {
                    throw new RuntimeException("Vuelo {$vuelo->id}: revisa el aeropuerto de {$lado} antes de migrar.");
                }
                $extremos[] = $aeropuerto;
            }

            [$origen, $destino] = $extremos;
            if ($origen->id === $destino->id) {
                throw new RuntimeException("Vuelo {$vuelo->id}: el origen y el destino coinciden.");
            }
            $par = "{$origen->id}-{$destino->id}";
            if (! isset($porPar[$par])) {
                $a = $origen->codigo_iata;
                $b = $destino->codigo_iata;
                $id = DB::table('rutas')->insertGetId([
                    'aerolinea_id' => $vuelo->aerolinea_id ?? $planit,
                    'aeropuerto_origen_id' => $origen->id,
                    'aeropuerto_destino_id' => $destino->id,
                    'estado' => isset($catalogo["{$a}-{$b}"]),
                    ...(isset($geografia[$a], $geografia[$b]) ? $calculo->calcular($a, $b) : []),
                ]);
                $porPar[$par] = (object) ['id' => $id];
            }
            if (! $ruta || ! $vuelo->origen_ciudad_id || ! $vuelo->destino_ciudad_id) {
                DB::table('vuelos')->where('id', $vuelo->id)->update([
                    'ruta_id' => $porPar[$par]->id,
                    'origen_ciudad_id' => $origen->ciudad_id,
                    'destino_ciudad_id' => $destino->ciudad_id,
                    'origen' => $origen->ciudad,
                    'destino' => $destino->ciudad,
                ]);
            }
        }
    }

    private function cambiarClave(bool $obligatoria): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::withoutForeignKeyConstraints(function () use ($obligatoria): void {
                DB::transaction(function () use ($obligatoria): void {
                    Schema::table('vuelos', function (Blueprint $table) use ($obligatoria): void {
                        $table->dropForeign(['ruta_id']);
                        $table->unsignedBigInteger('ruta_id')->nullable(! $obligatoria)->change();
                        $table->foreign('ruta_id')->references('id')->on('rutas')
                            ->onDelete($obligatoria ? 'restrict' : 'set null')->cascadeOnUpdate();
                    });
                });
            });

            return;
        }

        // Permitir reintentar la migración si MySQL ya aplicó el ALTER antes de un fallo de DDL.
        $clave = collect(Schema::getForeignKeys('vuelos'))->firstWhere('columns', ['ruta_id']);
        $anterior = $obligatoria ? 'fk_vuelos_ruta' : 'fk_vuelos_ruta_obligatoria';
        $nueva = $obligatoria ? 'fk_vuelos_ruta_obligatoria' : 'fk_vuelos_ruta';
        if (($clave['name'] ?? null) === $nueva) {
            return;
        }
        $nullable = $obligatoria ? 'NOT NULL' : 'NULL';
        $borrado = $obligatoria ? 'RESTRICT' : 'SET NULL';
        DB::statement("ALTER TABLE vuelos DROP FOREIGN KEY {$anterior},
            MODIFY ruta_id BIGINT UNSIGNED {$nullable},
            ADD CONSTRAINT {$nueva} FOREIGN KEY (ruta_id) REFERENCES rutas(id)
            ON DELETE {$borrado} ON UPDATE CASCADE");
    }

    private function protegerTrayectos(): void
    {
        $incoherente = 'NOT EXISTS (SELECT 1 FROM rutas r
            JOIN aeropuertos o ON o.id = r.aeropuerto_origen_id
            JOIN aeropuertos d ON d.id = r.aeropuerto_destino_id
            WHERE r.id = NEW.ruta_id AND o.ciudad_id = NEW.origen_ciudad_id
            AND d.ciudad_id = NEW.destino_ciudad_id)';
        $this->validar('vuelos_ruta_insert', 'INSERT ON vuelos', $incoherente);
        $this->validar('vuelos_ruta_update', 'UPDATE ON vuelos', $incoherente);
        $this->validar('rutas_con_vuelos', 'UPDATE ON rutas', '(NEW.aeropuerto_origen_id <> OLD.aeropuerto_origen_id
            OR NEW.aeropuerto_destino_id <> OLD.aeropuerto_destino_id) AND EXISTS (SELECT 1 FROM vuelos WHERE ruta_id = OLD.id)');
        // MySQL no ejecuta los triggers de las tablas hijas al propagar ON DELETE SET NULL.
        $this->validar('ciudades_con_vuelos', 'DELETE ON ciudades', 'EXISTS (SELECT 1 FROM vuelos
            WHERE origen_ciudad_id = OLD.id OR destino_ciudad_id = OLD.id)');
        $this->validar('aeropuertos_con_vuelos', 'UPDATE ON aeropuertos', '(NEW.ciudad_id IS NULL OR NEW.ciudad_id <> OLD.ciudad_id)
            AND EXISTS (SELECT 1 FROM rutas r JOIN vuelos v ON v.ruta_id = r.id
            WHERE r.aeropuerto_origen_id = OLD.id OR r.aeropuerto_destino_id = OLD.id)');
    }

    private function validar(string $nombre, string $evento, string $condicion): void
    {
        $error = 'El trayecto del vuelo debe coincidir con su ruta';
        $cuerpo = DB::getDriverName() === 'sqlite'
            ? "WHEN {$condicion} BEGIN SELECT RAISE(ABORT, '{$error}'); END"
            : "BEGIN IF {$condicion} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$error}'; END IF; END";
        DB::unprepared("DROP TRIGGER IF EXISTS {$nombre}");
        DB::unprepared("CREATE TRIGGER {$nombre} BEFORE {$evento} FOR EACH ROW {$cuerpo}");
    }
};
