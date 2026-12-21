<?php

namespace App\Services;

use App\Models\PasajeroFrecuente;
use App\Models\Usuario;
use App\Models\Vuelo;
use Illuminate\Support\Facades\DB;

class PasajeroFrecuenteService
{
    public function crear(Usuario $usuario, array $datos): PasajeroFrecuente
    {
        return DB::transaction(function () use ($usuario, $datos) {
            $pasajero = $usuario->pasajerosFrecuentes()->create($datos);
            $this->registrar($pasajero, 'INSERT', 'Pasajero frecuente creado correctamente.');

            return $pasajero;
        });
    }

    public function actualizar(PasajeroFrecuente $pasajero, array $datos): void
    {
        DB::transaction(function () use ($pasajero, $datos) {
            $pasajero->update($datos + ['pais' => null]);
            $this->registrar($pasajero, 'UPDATE', 'Pasajero actualizado correctamente.');
        });
    }

    public function eliminar(PasajeroFrecuente $pasajero): void
    {
        DB::transaction(function () use ($pasajero) {
            $pasajero->delete();
            $this->registrar($pasajero, 'DELETE', 'Pasajero eliminado correctamente.');
        });
    }

    public function alternarFavorito(Usuario $usuario, string $id): bool
    {
        return DB::transaction(function () use ($usuario, $id) {
            $pasajero = $usuario->pasajerosFrecuentes()->lockForUpdate()->findOrFail($id);
            $pasajero->update(['favorito' => ! $pasajero->favorito]);
            $this->registrar($pasajero, 'UPDATE', $pasajero->favorito
                ? 'Pasajero marcado como favorito.' : 'Pasajero desmarcado como favorito.');

            return $pasajero->favorito;
        });
    }

    private function registrar(PasajeroFrecuente $pasajero, string $accion, string $descripcion): void
    {
        $pasajero->historial()->create([
            'user_id' => $pasajero->user_id,
            'tabla_afectada' => $pasajero->getTable(),
            'accion' => $accion,
            'descripcion' => $descripcion,
        ]);
    }

    public function paraCompra(?Usuario $usuario, array $vuelos): array
    {
        $grupos = ['adultos' => [], 'menores' => [], 'infantes' => []];
        if (! $usuario) {
            return $grupos;
        }

        $salida = collect($vuelos)->max(fn (Vuelo $vuelo) => $vuelo->salidaPrevista());
        $pasajeros = $usuario->pasajerosFrecuentes()->ordenar('favorito')
            ->get(['id', 'nombre', 'apellidos', 'fecha_nacimiento']);
        foreach ($pasajeros as $pasajero) {
            $grupo = $pasajero->tipoEn($salida ?? today())->grupo();
            $grupos[$grupo][] = [
                ...$pasajero->only(['id', 'nombre', 'apellidos']),
                'fecha_nacimiento' => $pasajero->fecha_nacimiento->toDateString(),
            ];
        }

        return $grupos;
    }
}
