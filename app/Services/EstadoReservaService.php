<?php

namespace App\Services;

use App\Models\Reserva;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class EstadoReservaService
{
    public function sincronizarCompletadas(int $usuarioId, CarbonInterface $ahora): void
    {
        DB::transaction(function () use ($usuarioId, $ahora): void {
            $reservas = Reserva::query()
                ->where('user_id', $usuarioId)
                ->activas()
                ->where('fecha_llegada', '<', $ahora)
                ->with('vueloIda.estado')
                ->lockForUpdate()
                ->get();

            foreach ($reservas as $reserva) {
                if ($reserva->vueloCancelado() || $reserva->llegadaPrevista()->gte($ahora)) {
                    continue;
                }

                $estadoAnterior = $reserva->estado;
                $reserva->estado = 'completada';
                $reserva->save();

                $reserva->registrarCambioEstado(
                    $estadoAnterior,
                    'Completada automaticamente al superar la fecha de llegada.',
                );
            }
        });
    }
}
