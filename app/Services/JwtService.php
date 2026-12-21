<?php

namespace App\Services;

use App\Models\Usuario;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use UnexpectedValueException;

final class JwtService
{
    public const DURACION_SEGUNDOS = 3600;

    private const ALGORITMO = 'HS256';

    public function emitir(Usuario $usuario): string
    {
        $ahora = now()->timestamp;

        return JWT::encode([
            'iss' => config('app.url'),
            'sub' => $usuario->id,
            'iat' => $ahora,
            'exp' => $ahora + self::DURACION_SEGUNDOS,
            'typ' => 'access',
        ], app('encrypter')->getKey(), self::ALGORITMO);
    }

    public function usuarioId(string $token): int
    {
        $datos = JWT::decode($token, new Key(app('encrypter')->getKey(), self::ALGORITMO));
        $id = $datos->sub ?? null;
        if ((! is_int($id) && ! is_string($id)) || ($datos->typ ?? null) !== 'access'
            || ($datos->iss ?? null) !== config('app.url') || ! isset($datos->exp)) {
            throw new UnexpectedValueException;
        }

        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new UnexpectedValueException;
        }

        return $id;
    }
}
