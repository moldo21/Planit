<?php

namespace App\Services;

use App\Models\Reserva;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

class VinculacionReservaService
{
    private const MINUTOS_EXPIRACION = 15;
    private const SEGUNDOS_ENTRE_ENVIOS = 60;
    private const MAX_INTENTOS = 5;
    private const MINUTOS_BLOQUEO = 5;

    public function __construct(private MailService $correo)
    {
    }

    public function solicitar(string $localizador, int $usuarioId): void
    {
        $reserva = $this->buscarReservaEnlazable($localizador, $usuarioId);
        $email = $this->validarCorreo($reserva->email_contacto);
        $registro = DB::table('verificaciones_enlace_reserva')
            ->where('reserva_id', $reserva->id)
            ->first();

        $this->comprobarEspera($registro, reenvio: false);
        $codigo = $this->generarCodigo();
        DB::table('verificaciones_enlace_reserva')->updateOrInsert(
            ['reserva_id' => $reserva->id],
            $this->datosCodigo($codigo, $email) + [
                'user_id' => $usuarioId,
                'created_at' => $registro->created_at ?? now(),
            ],
        );

        $this->enviarCodigo($email, $localizador, $codigo, reenvio: false);
    }

    public function reenviar(string $localizador, int $usuarioId): void
    {
        $reserva = $this->buscarReservaEnlazable($localizador, $usuarioId);
        $registro = DB::table('verificaciones_enlace_reserva')
            ->where('reserva_id', $reserva->id)
            ->where('user_id', $usuarioId)
            ->first();

        if (! $registro) {
            throw new DomainException(__('Primero debes solicitar el token de enlace para esta reserva.'));
        }

        $this->comprobarEspera($registro, reenvio: true);
        $email = $this->validarCorreo($registro->email_contacto ?: $reserva->email_contacto);
        $codigo = $this->generarCodigo();
        DB::table('verificaciones_enlace_reserva')
            ->where('id', $registro->id)
            ->update($this->datosCodigo($codigo, $email));

        $this->enviarCodigo($email, $localizador, $codigo, reenvio: true);
    }

    public function verificar(string $localizador, int $usuarioId, string $codigo): void
    {
        $reserva = $this->buscarReservaEnlazable($localizador, $usuarioId);
        $registro = DB::table('verificaciones_enlace_reserva')
            ->where('reserva_id', $reserva->id)
            ->where('user_id', $usuarioId)
            ->where('usado', false)
            ->first();

        if (! $registro) {
            throw new DomainException(__('No hay un token activo para esta reserva. Solicita uno nuevo.'));
        }

        $this->comprobarBloqueo($registro);
        if (now()->gt($registro->expira_en)) {
            throw new DomainException(__('El token ha caducado. Solicita un nuevo token para enlazar la reserva.'));
        }

        if (! hash_equals($registro->hash_token, hash('sha256', $codigo))) {
            $this->registrarIntentoFallido($registro);
        }

        DB::transaction(function () use ($reserva, $registro, $usuarioId): void {
            Reserva::query()
                ->where('id', $reserva->id)
                ->update(['user_id' => $usuarioId, 'enlazada_en' => now(), 'updated_at' => now()]);

            DB::table('verificaciones_enlace_reserva')
                ->where('id', $registro->id)
                ->update([
                    'usado' => true,
                    'intentos' => 0,
                    'bloqueado_hasta' => null,
                    'updated_at' => now(),
                ]);
        });
    }

    private function buscarReservaEnlazable(string $localizador, int $usuarioId): Reserva
    {
        $reserva = Reserva::query()
            ->whereRaw('UPPER(localizador) = ?', [$localizador])
            ->first();

        if (! $reserva) {
            throw new DomainException(__('No existe ninguna reserva con ese localizador.'));
        }

        if ($reserva->user_id !== null) {
            throw new DomainException((int) $reserva->user_id === $usuarioId
                ? __('La reserva ya está enlazada a tu cuenta.')
                : __('La reserva ya está enlazada a otra cuenta y no se puede volver a asociar.'));
        }

        $estado = strtolower(trim((string) $reserva->estado));
        $excluidos = ['cancelada_usuario', 'cancelada_aerolinea', 'cancelada', 'anulada', 'eliminada'];
        $atributos = $reserva->getAttributes();
        if (in_array($estado, $excluidos, true) || isset($atributos['deleted_at'])
            || isset($atributos['anulada_at']) || isset($atributos['eliminada_at'])) {
            throw new DomainException(__('Solo se pueden enlazar reservas válidas (no canceladas, no anuladas y no eliminadas).'));
        }

        return $reserva;
    }

    private function validarCorreo(?string $correo): string
    {
        $email = trim((string) $correo);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException(__('La reserva no tiene un email de contacto válido para verificar la vinculación.'));
        }

        return $email;
    }

    private function comprobarBloqueo(object $registro): void
    {
        if ($registro->bloqueado_hasta && now()->lt($registro->bloqueado_hasta)) {
            throw new DomainException(__('Has superado los intentos permitidos. El enlace de reservas está bloqueado 5 minutos.'));
        }
    }

    private function comprobarEspera(?object $registro, bool $reenvio): void
    {
        if (! $registro) {
            return;
        }

        $this->comprobarBloqueo($registro);
        $segundos = $this->segundosEsperaRestantes($registro->ultimo_envio_en);
        if ($segundos > 0) {
            throw new DomainException(trans_choice($reenvio ? 'counts.resend' : 'counts.request', $segundos));
        }
    }

    private function segundosEsperaRestantes(?string $ultimoEnvio): int
    {
        if (! $ultimoEnvio) {
            return 0;
        }

        try {
            $siguiente = Carbon::parse($ultimoEnvio)->addSeconds(self::SEGUNDOS_ENTRE_ENVIOS);
        } catch (Throwable) {
            return 0;
        }

        $restantes = $siguiente->getTimestamp() - now()->getTimestamp();

        return max(0, min(self::SEGUNDOS_ENTRE_ENVIOS, $restantes));
    }

    private function generarCodigo(): string
    {
        return (string) random_int(100000, 999999);
    }

    private function datosCodigo(string $codigo, string $email): array
    {
        return [
            'email_contacto' => $email,
            'hash_token' => hash('sha256', $codigo),
            'expira_en' => now()->addMinutes(self::MINUTOS_EXPIRACION),
            'usado' => false,
            'intentos' => 0,
            'bloqueado_hasta' => null,
            'ultimo_envio_en' => now(),
            'updated_at' => now(),
        ];
    }

    private function registrarIntentoFallido(object $registro): never
    {
        $intentos = (int) $registro->intentos + 1;
        $datos = ['intentos' => $intentos, 'updated_at' => now()];
        $restantes = self::MAX_INTENTOS - $intentos;
        if ($restantes <= 0) {
            $datos['bloqueado_hasta'] = now()->addMinutes(self::MINUTOS_BLOQUEO);
            $datos['usado'] = true;
        }

        DB::table('verificaciones_enlace_reserva')->where('id', $registro->id)->update($datos);

        if ($restantes <= 0) {
            throw new DomainException(__('Has superado los 5 intentos. El enlace queda bloqueado 5 minutos y debes solicitar un nuevo token.'));
        }

        throw new DomainException(trans_choice('counts.invalid_code', $restantes));
    }

    private function enviarCodigo(string $email, string $localizador, string $codigo, bool $reenvio): void
    {
        $asunto = $reenvio ? __('Nuevo código para vincular tu reserva') : __('Código para vincular tu reserva');
        $html = view('emails.codigo', [
            'asunto' => $asunto,
            'introduccion' => __('Introduce este código para vincular la reserva a tu cuenta de Planit.'),
            'codigo' => $codigo,
            'minutos' => self::MINUTOS_EXPIRACION,
            'localizador' => $localizador,
        ])->render();

        try {
            $this->correo->enviarEmail($email, $asunto, $html);
        } catch (Throwable $e) {
            report($e);
            throw new DomainException($reenvio
                ? __('No se pudo reenviar el token por correo. Revisa la configuración SMTP e inténtalo de nuevo.')
                : __('No se pudo enviar el token por correo. Revisa la configuración SMTP e inténtalo de nuevo.'), 0, $e);
        }
    }
}
