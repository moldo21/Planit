<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->cambiarPesos(['20', '25', '30', '15']);

        if (DB::getDriverName() === 'sqlite') {
            // Añadir la referencia directamente conserva los CHECK de la tabla original.
            DB::statement('ALTER TABLE reserva_pasajeros ADD COLUMN pasajero_id INTEGER REFERENCES pasajeros(id) ON DELETE SET NULL ON UPDATE CASCADE');
        } else {
            Schema::table('reserva_pasajeros', function (Blueprint $table) {
                $table->foreignId('pasajero_id')->nullable()->constrained('pasajeros')
                    ->nullOnDelete()->cascadeOnUpdate();
            });
        }

        Schema::table('reserva_pasajeros', function (Blueprint $table) {
            $table->unique('pasajero_id');
        });

        $this->vincularPasajerosExistentes();
    }

    public function down(): void
    {
        if (DB::table('equipajes')->where('peso', '15')->exists()) {
            throw new RuntimeException('No se puede revertir la migración mientras existan equipajes de 15 kg.');
        }

        Schema::table('reserva_pasajeros', function (Blueprint $table) {
            if (DB::getDriverName() !== 'sqlite') {
                $table->dropForeign(['pasajero_id']);
            }
            $table->dropUnique(['pasajero_id']);
            $table->dropColumn('pasajero_id');
        });

        $this->cambiarPesos(['20', '25', '30']);
    }

    private function cambiarPesos(array $pesos): void
    {
        Schema::table('equipajes', function (Blueprint $table) use ($pesos) {
            // SQLite reconstruye la tabla y necesita volver a declarar ambos CHECK.
            if (DB::getDriverName() === 'sqlite') {
                $table->enum('tipo', ['mano', 'facturado'])->change();
            }
            $table->enum('peso', $pesos)->nullable()->change();
        });
    }

    private function vincularPasajerosExistentes(): void
    {
        // Agrupar reservas completas evita dividir pasajeros homónimos entre lotes.
        DB::table('reservas')->select('id')->chunkById(200, function (Collection $reservas) {
            $ids = $reservas->pluck('id');
            $clave = static fn (object $persona) => serialize([
                $persona->reserva_id,
                trim($persona->nombre),
                trim($persona->apellidos),
                $persona->fecha_nacimiento,
            ]);

            $compras = DB::table('pasajeros')->whereIn('reserva_id', $ids)->get()->groupBy($clave);
            $registros = DB::table('reserva_pasajeros')->whereIn('reserva_id', $ids)->get()->groupBy($clave);

            foreach ($registros as $identidad => $grupo) {
                $candidatos = $compras->get($identidad);
                if ($grupo->count() !== 1 || $candidatos?->count() !== 1) {
                    continue;
                }

                $registro = $grupo->first();
                $compra = $candidatos->first();
                $documento = strtoupper(str_replace(' ', '', (string) $compra->documento_identidad));
                $documentoCheckin = strtoupper(str_replace(' ', '', (string) ($registro->numero_documento_norm ?? $registro->numero_documento)));
                if ($documento !== '' && $documentoCheckin !== '' && $documento !== $documentoCheckin) {
                    continue;
                }

                DB::table('reserva_pasajeros')->where('id', $registro->id)->update([
                    'pasajero_id' => $compra->id,
                    'updated_at' => $registro->updated_at,
                ]);
            }
        });
    }
};
