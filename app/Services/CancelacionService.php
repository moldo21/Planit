<?php

namespace App\Services;

use App\Models\Reserva;
use DomainException;
use Illuminate\Support\Facades\DB;

class CancelacionService
{
    public function cancelar(Reserva $reserva, string $motivo, bool $esInvitado): string
    {
        return DB::transaction(function () use ($reserva, $motivo, $esInvitado): string {
            $reserva = Reserva::query()->lockForUpdate()->findOrFail($reserva->id);

            if (in_array($reserva->estado, ['cancelada_usuario', 'cancelada_aerolinea'], true)) {
                throw new DomainException(__('La reserva ya se encuentra cancelada.'));
            }

            if ($reserva->estado === 'completada' || $reserva->fecha_salida->isPast()) {
                throw new DomainException(__('No se puede cancelar una reserva ya volada o completada.'));
            }

            if ($reserva->vuelo_id) {
                $reserva->vueloIda()->lockForUpdate()->firstOrFail();
            }
            $politica = $this->resolverPoliticaReembolso($reserva);
            $estadoAnterior = $reserva->estado;
            $reserva->estado = 'cancelada_usuario';
            $reserva->save();

            $reserva->cancelacion()->updateOrCreate([], [
                'tipo' => 'usuario',
                'motivo' => $motivo,
                'created_at' => now(),
            ]);

            $reserva->reembolso()->updateOrCreate([], [
                'estado' => $politica['estado_reembolso'],
                'cantidad' => $politica['cantidad'],
                'created_at' => now(),
            ]);

            $actor = $esInvitado ? 'invitado' : 'usuario';
            $reserva->registrarCambioEstado($estadoAnterior, "Cancelada por {$actor}: {$motivo}");
            PlazasService::liberar($reserva);
            if ($reserva->vuelo_id) {
                $anteriores = $reserva->pasajeros()->whereNotNull('asiento_codigo')->pluck('asiento_codigo')->all();
                app(AsientosService::class)->sincronizarOcupacion($reserva->vuelo_id, $anteriores);
            }

            BuzonDemo::notificarReserva($reserva);

            return $politica['mensaje'];
        });
    }

    private function resolverPoliticaReembolso(Reserva $reserva): array
    {
        $horasParaSalida = now()->diffInHours($reserva->fecha_salida, false);

        if ($horasParaSalida >= 168) {
            return [
                'estado_reembolso' => 'pendiente',
                'cantidad' => null,
                'mensaje' => __('Reembolso completo en tramitación.'),
            ];
        }

        if ($horasParaSalida >= 72) {
            return [
                'estado_reembolso' => 'pendiente',
                'cantidad' => null,
                'mensaje' => __('Reembolso parcial en tramitación.'),
            ];
        }

        return [
            'estado_reembolso' => 'no_aplicable',
            'cantidad' => null,
            'mensaje' => __('Esta tarifa no es reembolsable.'),
        ];
    }
}
