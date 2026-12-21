<?php

namespace App\Services;

use App\Models\Avion;
use App\Models\Vuelo;
use App\Support\Cabina;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AsignacionAvionService
{
    public const MINUTOS_ESCALA = 45;

    /**
     * La demo puede ampliar la flota. En operación, conservar los vuelos que ya despegaron.
     * Devuelve el número de vuelos que siguen sin aeronave disponible.
     */
    public function reorganizar(int $aerolineaId, ?callable $ampliarFlota = null, ?int $despegue = null): int
    {
        return DB::transaction(function () use ($aerolineaId, $ampliarFlota, $despegue): int {
            DB::table('aerolineas')->where('id', $aerolineaId)->lockForUpdate()->first();
            $activos = $this->avionesActivos($aerolineaId);
            $sinUbicacion = array_fill_keys($activos, true);
            $ubicaciones = $ultimoDestino = $cambios = $nuevos = [];
            $faltan = $pendientes = 0;
            $vuelos = Vuelo::query()
                ->where('aerolinea_id', $aerolineaId)
                ->with('estado')
                ->when(! $ampliarFlota, fn ($query) => $query->orderByRaw('CASE WHEN hora_salida_real IS NULL THEN 1 ELSE 0 END'))
                ->orderByRaw('COALESCE(hora_salida_real, '.Vuelo::SALIDA_PREVISTA_SQL.')')
                ->orderBy('id')
                ->lockForUpdate()
                ->lazy(500);

            // La ruta identifica el aeropuerto exacto. Sin ruta, usar solo ciudades con un aeropuerto inequívoco.
            $rutas = DB::table('rutas')->get()->keyBy('id');
            $aeropuertos = DB::table('aeropuertos')->whereNotNull('ciudad_id')
                ->groupBy('ciudad_id')->havingRaw('COUNT(*) = 1')
                ->selectRaw('ciudad_id, MIN(id) AS aeropuerto')->pluck('aeropuerto', 'ciudad_id');

            foreach ($vuelos as $vuelo) {
                $anterior = $vuelo->avion_id;
                if ($vuelo->cancelado()) {
                    if ($anterior !== null) {
                        $cambios[0][] = $vuelo->id;
                    }
                    continue;
                }

                $ruta = $rutas->get($vuelo->ruta_id);
                $origen = $ruta?->aeropuerto_origen_id ?? $aeropuertos->get($vuelo->origen_ciudad_id);
                $destino = $ruta?->aeropuerto_destino_id ?? $aeropuertos->get($vuelo->destino_ciudad_id);
                $salida = $vuelo->hora_salida_real ?? $vuelo->salidaPrevista();
                $instante = $salida->getTimestamp();
                $avion = null;
                if (! $ampliarFlota && $vuelo->hora_salida_real && $vuelo->id !== $despegue) {
                    if (! $anterior || ! in_array($anterior, $activos, true)) {
                        continue;
                    }
                    $avion = $anterior;
                } else {
                    // Reutilizar primero un avión que ya haya llegado al aeropuerto de salida.
                    if (! $ampliarFlota && isset($sinUbicacion[$anterior])) {
                        $avion = $anterior;
                    }
                    foreach ($ubicaciones[$origen] ?? [] as $id => $disponibleDesde) {
                        if ($disponibleDesde <= $instante) {
                            $avion ??= $id;
                            if ($id === $anterior) {
                                $avion = $id;
                                break;
                            }
                        }
                    }
                    $avion ??= isset($sinUbicacion[$anterior]) ? $anterior : array_key_first($sinUbicacion);
                    if ($avion === null && $ampliarFlota) {
                        // Identificador provisional para dimensionar la flota en una sola pasada.
                        $avion = -(++$faltan);
                    }
                }

                if ($avion === null) {
                    $pendientes++;
                } else {
                    unset($sinUbicacion[$avion]);
                    if (isset($ultimoDestino[$avion])) {
                        unset($ubicaciones[$ultimoDestino[$avion]][$avion]);
                    }
                    $ultimoDestino[$avion] = $destino;
                    $disponible = $this->disponibleDesde($vuelo, $instante);
                    if ($destino !== null && $disponible !== null) {
                        $ubicaciones[$destino][$avion] = $disponible;
                    }
                }
                if ($avion !== $anterior) {
                    $cambios[$avion ?? 0][] = $vuelo->id;
                }
            }

            if ($ampliarFlota) {
                $ampliarFlota(count($activos) - count($sinUbicacion) + $faltan);
                $nuevos = array_values(array_diff($this->avionesActivos($aerolineaId), $activos));
                if (count($nuevos) < $faltan) {
                    throw new \RuntimeException('La flota generada no cubre todos los turnos.');
                }
            }
            foreach ($cambios as $id => $ids) {
                $avionId = $id < 0 ? $nuevos[-$id - 1] : ($id ?: null);
                DB::table('vuelos')->whereIn('id', $ids)->update(['avion_id' => $avionId]);
            }

            return $pendientes;
        }, 3);
    }

    public function compatibles(Vuelo $vuelo, ?int $elegido = null): Collection
    {
        if (! $vuelo->aerolinea_id || $vuelo->hora_salida_real || $vuelo->cancelado()) {
            return collect();
        }
        $inicio = $vuelo->salidaPrevista()->getTimestamp();
        $fin = $this->disponibleDesde($vuelo, $inicio);
        $rutas = DB::table('rutas')->get()->keyBy('id');
        $aeropuertos = DB::table('aeropuertos')->whereNotNull('ciudad_id')
            ->groupBy('ciudad_id')->havingRaw('COUNT(*) = 1')
            ->selectRaw('ciudad_id, MIN(id) AS aeropuerto')->pluck('aeropuerto', 'ciudad_id');
        $origen = fn ($v) => $rutas->get($v->ruta_id)?->aeropuerto_origen_id ?? $aeropuertos->get($v->origen_ciudad_id);
        $destino = fn ($v) => $rutas->get($v->ruta_id)?->aeropuerto_destino_id ?? $aeropuertos->get($v->destino_ciudad_id);
        if (! $origen($vuelo) || ! $destino($vuelo) || ! $fin) {
            return collect();
        }

        $aviones = Avion::query()->where('aerolinea_id', $vuelo->aerolinea_id)
            ->where('estado', 'activo')->when($elegido, fn ($q) => $q->whereKey($elegido))
            ->whereHas('tipoAvion', fn ($q) => $q->where('capacidad_pasajeros', Cabina::capacidad()))
            ->with(['tipoAvion', 'vuelos' => fn ($q) => $q->with('estado')
                ->when($vuelo->id, fn ($q) => $q->where('id', '!=', $vuelo->id))
                ->orderByRaw('COALESCE(hora_salida_real, '.Vuelo::SALIDA_PREVISTA_SQL.')')])
            ->orderBy('matricula')->get();

        return $aviones->filter(function (Avion $avion) use ($vuelo, $inicio, $fin, $origen, $destino): bool {
            $previo = null;
            foreach ($avion->vuelos as $otro) {
                if ($otro->cancelado()) {
                    continue;
                }
                $salida = ($otro->hora_salida_real ?? $otro->salidaPrevista())->getTimestamp();
                if ($salida >= $inicio) {
                    if ($salida < $fin || $destino($vuelo) !== $origen($otro)) {
                        return false;
                    }
                    break;
                }
                $previo = $otro;
            }
            if (! $previo) {
                return true;
            }
            $salida = ($previo->hora_salida_real ?? $previo->salidaPrevista())->getTimestamp();
            $libre = $this->disponibleDesde($previo, $salida);

            return $libre !== null && $libre <= $inicio && $destino($previo) === $origen($vuelo);
        });
    }

    public function asignar(Vuelo $vuelo, ?int $elegido): void
    {
        if ($elegido !== null) {
            DB::table('aerolineas')->where('id', $vuelo->aerolinea_id)->lockForUpdate()->first();
            Avion::whereKey($elegido)->lockForUpdate()->first();
            if ($this->compatibles($vuelo, $elegido)->isEmpty()) {
                throw ValidationException::withMessages(['avion_id' => __('El avión ya no es compatible con esta ruta y horario.')]);
            }
            $vuelo->avion_id = $elegido;
            $vuelo->save();
        }
        if ($vuelo->aerolinea_id) {
            $this->reorganizar($vuelo->aerolinea_id);
        }
        if ($elegido !== null && (int) $vuelo->refresh()->avion_id !== $elegido) {
            throw ValidationException::withMessages(['avion_id' => __('El avión ya no es compatible con esta ruta y horario.')]);
        }
    }

    private function avionesActivos(int $aerolineaId): array
    {
        return Avion::query()
            ->where('aerolinea_id', $aerolineaId)
            ->where('estado', 'activo')
            ->whereHas('tipoAvion', fn ($query) => $query->where('capacidad_pasajeros', Cabina::capacidad()))
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->all();
    }

    private function disponibleDesde(Vuelo $vuelo, int $salida): ?int
    {
        if (! $vuelo->hora_salida_real && $vuelo->estado?->codigo === 'retrasado' && ! $vuelo->hora_salida_estimada) {
            return null;
        }

        $llegada = $vuelo->hora_llegada_real ?? $vuelo->hora_llegada_estimada;
        if (! $llegada && $vuelo->llegadaProgramada()) {
            $inicio = $vuelo->hora_salida_programada ?? $vuelo->fecha_salida;
            $duracion = $vuelo->llegadaProgramada()->getTimestamp() - $inicio->getTimestamp();
            $fin = $salida + $duracion;
        } else {
            $fin = $llegada?->getTimestamp();
        }

        return $fin > $salida ? $fin + self::MINUTOS_ESCALA * 60 : null;
    }
}
