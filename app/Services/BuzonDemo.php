<?php

namespace App\Services;

use App\Models\Reserva;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BuzonDemo
{
    public static function disponible(): bool
    {
        return app()->environment('local')
            && config('planit.demo')
            && request()->hasSession()
            && in_array(request()->ip(), ['127.0.0.1', '::1'], true)
            && config('session.driver') !== 'cookie';
    }

    public static function mensajes(): array
    {
        return self::disponible() ? session('buzon_demo', []) : [];
    }

    public static function guardar(string $para, string $asunto, string $html, ?string $pdf = null, ?string $archivo = null): void
    {
        if (! self::disponible()) {
            return;
        }

        $id = (string) Str::uuid();
        $mensaje = [
            'para' => $para,
            'asunto' => $asunto,
            'html' => $html,
            'fecha' => now()->format('d/m/Y H:i'),
            'leido' => false,
            'pdf' => $pdf !== null ? base64_encode($pdf) : null,
            'archivo' => $archivo,
        ];
        session(['buzon_demo' => array_slice([$id => $mensaje] + self::mensajes(), 0, 10, true)]);
    }

    public static function notificarReserva(Reserva $reserva): void
    {
        if (! self::disponible() || ! $reserva->email_contacto) {
            return;
        }

        $asunto = $reserva->estado === 'confirmada'
            ? __('Reserva confirmada: :code', ['code' => $reserva->localizador])
            : __('Reserva cancelada: :code', ['code' => $reserva->localizador]);
        $html = view('emails.reserva-demo', compact('reserva', 'asunto'))->render();
        DB::afterCommit(fn () => self::guardar($reserva->email_contacto, $asunto, $html));
    }
}
