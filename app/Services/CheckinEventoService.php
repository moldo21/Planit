<?php

namespace App\Services;

use App\Models\CheckinEvento;
use Illuminate\Support\Facades\Auth;

class CheckinEventoService
{
    public function registrar(
        int $reservaId,
        ?int $pasajeroId,
        string $tipo,
        array $meta = [],
    ): void {
        CheckinEvento::create([
            'reserva_id' => $reservaId,
            'reserva_pasajero_id' => $pasajeroId,
            'tipo' => $tipo,
            'actor_tipo' => Auth::check() ? 'usuario' : 'invitado',
            'actor_user_id' => Auth::id(),
            'descripcion' => $tipo,
            'meta' => $meta ?: null,
        ]);
    }
}
