<?php

namespace App\Services;

use App\Models\Ciudad;
use App\Support\CityName;
use App\Support\CountryName;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class BusquedaCiudadService
{
    private const CARACTERES = [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n',
        'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n',
    ];

    public function __construct(private InformacionDestinoService $informacion)
    {
    }

    public function buscarOrigen(string $texto): ?Ciudad
    {
        if ($texto === '') {
            return null;
        }

        return $this->buscar($texto, incluirPais: false)->first();
    }

    public function destinosDesde(int $origenId, string $texto): Collection
    {
        $activos = $this->vuelosDesde($origenId);

        return $this->buscar($texto)
            ->whereHas('vuelosDestino', $activos)
            ->with(['vuelosDestino' => $activos])
            ->orderBy('nombre')
            ->get()
            ->each(function (Ciudad $destino) {
                $vuelos = $destino->vuelosDestino;
                $destino->vuelos_disponibles = $vuelos->count();
                $destino->vuelo_mas_economico = $vuelos->sortBy('precio')->first();
                $destino->precio_estimado = $destino->vuelo_mas_economico?->precio;
                $destino->vuelo_mas_cercano = $vuelos->sortBy(fn ($vuelo) => $vuelo->salidaPrevista())->first();
            });
    }

    public function seleccionarDestino(Collection $destinos, ?int $id, string $texto): ?Ciudad
    {
        $seleccion = $id === null ? null : $destinos->firstWhere('id', $id);
        if ($seleccion || $texto === '') {
            return $seleccion;
        }

        $valor = $this->normalizar($texto);

        return $destinos->first(fn (Ciudad $ciudad) => $this->normalizar($ciudad->nombre) === $valor
            || $this->normalizar(CityName::label($ciudad->nombre)) === $valor
            || $this->normalizar($ciudad->codigo_iata) === $valor);
    }

    public function sugerencias(string $texto, ?int $origenId = null): Collection
    {
        $consulta = $this->buscar($texto);
        if ($origenId !== null) {
            $consulta->whereHas('vuelosDestino', $this->vuelosDesde($origenId));
        }

        return $consulta->get()->map(fn (Ciudad $ciudad) => [
            'id' => $ciudad->id,
            'nombre' => $this->informacion->limpiarNombreCiudad($ciudad->nombre),
            'pais' => CountryName::label($ciudad->pais),
            'codigo_iata' => $ciudad->codigo_iata,
        ])->sortBy('nombre')->values();
    }

    private function vuelosDesde(int $origenId): Closure
    {
        return fn ($query) => $query->where('origen_ciudad_id', $origenId)->enVenta()->conPlazas();
    }

    private function buscar(string $texto, bool $incluirPais = true): Builder
    {
        $consulta = Ciudad::query();
        if ($texto === '') {
            return $consulta;
        }

        $valor = $this->normalizar($texto);
        $patron = "%{$valor}%";

        return $consulta->where(function (Builder $query) use ($valor, $patron, $incluirPais) {
            $query->whereRaw("{$this->campoNormalizado('nombre')} LIKE ?", [$patron])
                ->orWhereRaw('LOWER(codigo_iata) LIKE ?', [$patron])
                ->orWhereIn('nombre', CityName::matching($valor));

            if ($incluirPais) {
                $query->orWhereRaw("{$this->campoNormalizado('pais')} LIKE ?", [$patron])
                    ->orWhereIn('pais', $this->paisesTraducidos($valor));
            }
        });
    }

    private function normalizar(string $texto): string
    {
        return strtr(mb_strtolower($texto, 'UTF-8'), self::CARACTERES);
    }

    private function campoNormalizado(string $campo): string
    {
        foreach (self::CARACTERES as $caracter => $letra) {
            $campo = "REPLACE({$campo}, '{$caracter}', '{$letra}')";
        }

        return "LOWER({$campo})";
    }

    private function paisesTraducidos(string $valor): array
    {
        if (! app()->isLocale('en')) {
            return [];
        }

        $paises = [];
        foreach (__('countries') as $nombre => $traduccion) {
            if (str_contains($this->normalizar($traduccion), $valor)) {
                $paises[] = $nombre;
                $paises[] = Str::ascii($nombre);
            }
        }

        return array_unique($paises);
    }
}
