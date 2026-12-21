<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\JwtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $request, JwtService $jwt): JsonResponse
    {
        $datos = $request->validate([
            'email' => ['nullable', 'email', 'max:150', 'required_without:username'],
            'username' => ['nullable', 'string', 'max:150', 'required_without:email'],
            'password' => ['required', 'string'],
        ]);

        $email = $datos['email'] ?? $datos['username'];
        $usuario = Usuario::where('email', (string) $email)->first();

        if (! $usuario) {
            return response()->json([
                'message' => __('Credenciales inválidas.'),
            ], 401);
        }

        if ($usuario->bloqueado_hasta && now()->lt($usuario->bloqueado_hasta)) {
            return response()->json([
                'message' => __('Cuenta temporalmente bloqueada.'),
            ], 423);
        }

        if (! $usuario->esta_activo) {
            return response()->json([
                'message' => __('Cuenta desactivada.'),
            ], 403);
        }

        if (! $usuario->esta_verificado) {
            return response()->json([
                'message' => __('Debes verificar tu correo antes de iniciar sesión.'),
            ], 403);
        }

        if (! Hash::check($datos['password'], $usuario->password)) {
            $usuario->intentos_fallidos = (int) $usuario->intentos_fallidos + 1;

            if ($usuario->intentos_fallidos >= 3) {
                $usuario->bloqueado_hasta = now()->addMinutes(10);
                $usuario->intentos_fallidos = 0;
            }

            $usuario->save();

            return response()->json([
                'message' => __('Credenciales inválidas.'),
            ], 401);
        }

        $tokenJwt = $jwt->emitir($usuario);

        $usuario->intentos_fallidos = 0;
        $usuario->bloqueado_hasta = null;
        $usuario->save();

        return response()->json([
            'message' => __('Inicio de sesión correcto.'),
            'token' => $tokenJwt,
            'token_type' => 'Bearer',
            'expires_in' => JwtService::DURACION_SEGUNDOS,
            'user' => $this->perfil($usuario),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->perfil($request->user())]);
    }

    private function perfil(Usuario $usuario): array
    {
        return [
            'id' => $usuario->id,
            'nombre' => $usuario->nombre,
            'apellidos' => $usuario->apellidos,
            'email' => $usuario->email,
            'rol_id' => $usuario->rol_id,
            'esta_verificado' => (bool) $usuario->esta_verificado,
            'esta_activo' => (bool) $usuario->esta_activo,
        ];
    }

    public function logout(): JsonResponse
    {
        return response()->json([
            'message' => __('Sesión cerrada en el cliente. El token debe eliminarse del almacenamiento local.'),
        ]);
    }
}
