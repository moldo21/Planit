<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use App\Services\JwtService;
use Closure;
use DomainException;
use Firebase\JWT\ExpiredException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use UnexpectedValueException;

class JwtAuthenticate
{
    public function __construct(private JwtService $jwt) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (! $token) {
            return response()->json(['message' => __('Token requerido.')], 401);
        }

        try {
            $id = $this->jwt->usuarioId($token);
        } catch (ExpiredException) {
            return response()->json(['message' => __('Token expirado.')], 401);
        } catch (UnexpectedValueException|DomainException) {
            return response()->json(['message' => __('Token inválido.')], 401);
        }

        $usuario = Usuario::query()->find($id);
        if (! $usuario) {
            return response()->json(['message' => __('Token inválido: usuario no encontrado.')], 401);
        }

        if (! $usuario->esta_activo) {
            return response()->json(['message' => __('Cuenta desactivada.')], 403);
        }

        $request->setUserResolver(fn () => $usuario);

        return $next($request);
    }
}
