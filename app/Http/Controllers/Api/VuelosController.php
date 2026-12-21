<?php

namespace App\Http\Controllers\Api;

use App\Models\Oferta;
use App\Models\Vuelo;
use App\Services\EstadoVueloService;
use App\Services\PrecioVueloService;
use App\Support\Cabina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VuelosController extends ApiController
{
    public function index(Request $request, PrecioVueloService $precios, EstadoVueloService $estados): JsonResponse
    {
        $datos = $request->validate([
            ...self::PAGINACION,
            'origen' => ['nullable', 'string', 'max:100'],
            'destino' => ['nullable', 'string', 'max:100'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'pasajeros' => ['integer', 'min:1', 'max:'.Cabina::capacidad()],
            'orden' => ['in:fecha,precio'],
        ]);

        $consulta = Vuelo::query()->with(['estado', 'ofertas', 'ciudadOrigen', 'ciudadDestino'])
            ->enVenta()
            ->conPlazas((int) ($datos['pasajeros'] ?? 1))
            ->filtrarRuta($datos['origen'] ?? null, $datos['destino'] ?? null);

        if (isset($datos['fecha'])) {
            $consulta->whereDate(DB::raw(Vuelo::SALIDA_PREVISTA_SQL), $datos['fecha']);
        }

        if (($datos['orden'] ?? 'fecha') === 'precio') {
            // Ordenar por el precio Easy efectivo antes de limitar la página.
            $hoy = today()->toDateString();
            $ofertas = Oferta::query()->selectRaw('vuelo_id, MIN(precio_promocional) AS promocion')
                ->where('activo', true)->where('cupo', '>', 0)
                ->where('fecha_inicio', '<=', $hoy)->where('fecha_fin', '>=', $hoy)
                ->groupBy('vuelo_id');
            $base = 'CASE WHEN precio_base > 0 THEN precio_base ELSE precio END';
            $consulta->select('vuelos.*')
                ->leftJoinSub($ofertas, 'oferta_activa', 'oferta_activa.vuelo_id', '=', 'vuelos.id')
                ->orderByRaw("CASE WHEN promocion < ($base) THEN promocion ELSE ($base) END");
        }

        $pagina = $consulta->orderByRaw(Vuelo::SALIDA_PREVISTA_SQL)->orderBy('vuelos.id')
            ->paginate((int) ($datos['per_page'] ?? 30));

        return $this->pagina($pagina, function (Vuelo $vuelo) use ($precios, $estados): array {
            $salida = $vuelo->salidaPrevista();
            $llegada = $vuelo->llegadaPrevista();

            return [
                'id' => $vuelo->id,
                'origen' => $vuelo->origen ?? $vuelo->ciudadOrigen?->nombre,
                'destino' => $vuelo->destino ?? $vuelo->ciudadDestino?->nombre,
                'fecha_salida' => $salida?->toIso8601String(),
                'fecha_llegada' => $llegada?->toIso8601String(),
                'duracion_minutos' => $salida && $llegada ? max(0, (int) $salida->diffInMinutes($llegada, false)) : null,
                'estado' => $estados->resolver($vuelo),
                'asientos_disponibles' => (int) $vuelo->asientos_disponibles,
                'tipo_tarifa' => $vuelo->tipo_tarifa,
                'precio' => $precios->precioVuelo($vuelo),
                'precio_comfort' => $precios->precioVuelo($vuelo, 'PLANIT COMFORT'),
                'moneda' => 'EUR',
            ];
        });
    }
}
