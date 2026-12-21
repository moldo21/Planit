<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Services\MailService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    private const MINUTOS_EXPIRACION_TOKEN_EMAIL = 15;
    private const SEGUNDOS_ENFRIAMIENTO_REENVIO = 60;
    private const MAX_INTENTOS_TOKEN = 5;
    private const MINUTOS_BLOQUEO_TOKEN = 5;

    public function enviarCorreo(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:usuarios,email',
        ]);

        $usuario = Usuario::where('email', $request->email)->first();

        if (!$usuario || !$usuario->esta_activo) {
            return back()->withErrors([
                'email' => __('No existe una cuenta activa con ese correo.'),
            ]);
        }

        $tokenRecuperacion = strtoupper(Str::random(6));

        DB::table('reseteos_contrasena')
            ->where('expira_en', '<', now())
            ->delete();

        DB::table('reseteos_contrasena')->updateOrInsert(
            ['user_id' => $usuario->id],
            [
                'hash_token' => hash('sha256', $tokenRecuperacion),
                'expira_en' => now()->addMinutes(self::MINUTOS_EXPIRACION_TOKEN_EMAIL),
                'usado' => false,
                'intentos' => 0,
                'bloqueado_hasta' => null,
                'ultimo_envio_en' => now(),
                'created_at' => now(),
            ]
        );

        try {
            $mail = new MailService();
            $asunto = __('Código de recuperación de contraseña');
            $html = view('emails.codigo', [
                'asunto' => $asunto,
                'introduccion' => __('Introduce este código para restablecer tu contraseña de Planit.'),
                'codigo' => $tokenRecuperacion,
                'minutos' => self::MINUTOS_EXPIRACION_TOKEN_EMAIL,
            ])->render();
            $mail->enviarEmail($usuario->email, $asunto, $html);
        } catch (\Throwable $e) {
            report($e);
            return back()->withErrors([
                'email' => __('No se pudo enviar el correo de recuperación. Revisa la configuración SMTP e inténtalo de nuevo.'),
            ]);
        }

        $request->session()->put('email_recuperacion', $usuario->email);

        return redirect()->route('password.reset.form', ['email' => $usuario->email])
            ->with('status', __('Se ha enviado un código de recuperación a tu correo.'));
    }

    public function reenviarCodigo()
    {
        $email = session('email_recuperacion');

        if (!$email) {
            return redirect()->route('password.request')
                ->with('status', __('Primero solicita un código ingresando tu correo.'));
        }

        $usuario = Usuario::where('email', $email)->first();

        if (!$usuario || !$usuario->esta_activo) {
            return redirect()->route('password.request')
                ->withErrors(['email' => __('No existe una cuenta activa con ese correo.')]);
        }

        $registro = DB::table('reseteos_contrasena')
            ->where('user_id', $usuario->id)
            ->first();

        if ($registro && $registro->bloqueado_hasta && now()->lt($registro->bloqueado_hasta)) {
            return back()->withErrors([
                'token' => __('Demasiados intentos. Espera 5 minutos antes de solicitar otro código.'),
            ]);
        }

        if ($registro && $registro->bloqueado_hasta && now()->gte($registro->bloqueado_hasta)) {
            DB::table('reseteos_contrasena')
                ->where('user_id', $usuario->id)
                ->update([
                    'intentos' => 0,
                    'bloqueado_hasta' => null,
                ]);

            $registro = DB::table('reseteos_contrasena')
                ->where('user_id', $usuario->id)
                ->first();
        }

        if ($registro && $registro->ultimo_envio_en) {
            $segundosDesdeUltimoEnvio = Carbon::parse($registro->ultimo_envio_en)->diffInSeconds(now());
            if ($segundosDesdeUltimoEnvio < self::SEGUNDOS_ENFRIAMIENTO_REENVIO) {
                $segundosRestantes = self::SEGUNDOS_ENFRIAMIENTO_REENVIO - $segundosDesdeUltimoEnvio;
                return back()->withErrors([
                    'token' => trans_choice('counts.resend', (int) ceil($segundosRestantes)),
                ]);
            }
        }

        $tokenRecuperacion = strtoupper(Str::random(6));

        DB::table('reseteos_contrasena')
            ->where('expira_en', '<', now())
            ->delete();

        DB::table('reseteos_contrasena')->updateOrInsert(
            ['user_id' => $usuario->id],
            [
                'hash_token' => hash('sha256', $tokenRecuperacion),
                'expira_en' => now()->addMinutes(self::MINUTOS_EXPIRACION_TOKEN_EMAIL),
                'usado' => false,
                'intentos' => 0,
                'bloqueado_hasta' => null,
                'ultimo_envio_en' => now(),
                'created_at' => now(),
            ]
        );

        try {
            $mail = new MailService();
            $asunto = __('Nuevo código de recuperación de contraseña');
            $html = view('emails.codigo', [
                'asunto' => $asunto,
                'introduccion' => __('Introduce este código para restablecer tu contraseña de Planit.'),
                'codigo' => $tokenRecuperacion,
                'minutos' => self::MINUTOS_EXPIRACION_TOKEN_EMAIL,
            ])->render();
            $mail->enviarEmail($email, $asunto, $html);
        } catch (\Throwable $e) {
            report($e);
            return back()->withErrors([
                'email' => __('No se pudo reenviar el correo de recuperación. Revisa la configuración SMTP e inténtalo de nuevo.'),
            ]);
        }

        return redirect()->route('password.reset.form', ['email' => $email])
            ->with('status', __('Se ha reenviado un código de recuperación a tu correo.'));
    }

    public function restablecer(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email|exists:usuarios,email',
            'password' => [
                'required',
                'confirmed',
                'min:5',
                function ($attribute, $value, $fail) {
                    $texto = (string) $value;
                    if (!$this->contieneMayuscula($texto) || !$this->contieneNumero($texto)) {
                        $fail(__('La contraseña debe incluir al menos una mayúscula y un número.'));
                    }
                },
            ],
        ]);

        $usuario = Usuario::where('email', $request->email)->first();

        if (!$usuario || !$usuario->esta_activo) {
            return back()->withErrors([
                'email' => __('No existe una cuenta activa con ese correo.'),
            ]);
        }

        $registro = DB::table('reseteos_contrasena')
            ->where('user_id', $usuario->id)
            ->where('usado', false)
            ->first();

        if (!$registro) {
            return back()->withErrors([
                'email' => __('No hay solicitud de recuperación para este correo.'),
            ]);
        }

        if ($registro->bloqueado_hasta && now()->lt($registro->bloqueado_hasta)) {
            return back()->withErrors([
                'token' => __('Has superado los intentos permitidos. Inténtalo de nuevo en 5 minutos.'),
            ]);
        }

        if ($registro->bloqueado_hasta && now()->gte($registro->bloqueado_hasta)) {
            DB::table('reseteos_contrasena')
                ->where('user_id', $usuario->id)
                ->update([
                    'intentos' => 0,
                    'bloqueado_hasta' => null,
                ]);

            $registro = DB::table('reseteos_contrasena')
                ->where('user_id', $usuario->id)
                ->where('usado', false)
                ->first();
        }

        if (now()->gt($registro->expira_en)) {
            return back()->withErrors([
                'token' => __('El código ha expirado. Solicita un reenvío para recibir uno nuevo.'),
            ]);
        }

        if (!hash_equals($registro->hash_token, hash('sha256', $request->token))) {
            $intentos = ((int) $registro->intentos) + 1;
            $actualizacion = ['intentos' => $intentos];

            if ($intentos >= self::MAX_INTENTOS_TOKEN) {
                $actualizacion['bloqueado_hasta'] = now()->addMinutes(self::MINUTOS_BLOQUEO_TOKEN);
            }

            DB::table('reseteos_contrasena')
                ->where('user_id', $usuario->id)
                ->update($actualizacion);

            if ($intentos >= self::MAX_INTENTOS_TOKEN) {
                return back()->withErrors([
                    'token' => __('Has superado los intentos permitidos. Inténtalo de nuevo en 5 minutos.'),
                ]);
            }

            return back()->withErrors([
                'token' => trans_choice('counts.invalid_code', self::MAX_INTENTOS_TOKEN - $intentos),
            ]);
        }

        DB::table('historial_contrasenas')->insert([
            'user_id' => $usuario->id,
            'hash_contrasena' => $usuario->password,
            'created_at' => now(),
        ]);

        $usuario->password = Hash::make($request->password);
        $usuario->save();

        DB::table('reseteos_contrasena')
            ->where('user_id', $usuario->id)
            ->update([
                'usado' => true,
                'intentos' => 0,
                'bloqueado_hasta' => null,
            ]);

        $request->session()->forget('email_recuperacion');

        return redirect()->route('login')
            ->with('status', __('Contraseña cambiada correctamente. Ahora puedes iniciar sesión.'));
    }

    private function contieneMayuscula(string $texto): bool
    {
        return $texto !== strtolower($texto);
    }

    private function contieneNumero(string $texto): bool
    {
        $longitud = strlen($texto);
        for ($i = 0; $i < $longitud; $i++) {
            if (ctype_digit($texto[$i])) {
                return true;
            }
        }

        return false;
    }
}
