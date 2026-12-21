<?php

namespace App\Http\Controllers\Api;

use App\Models\Pago;
use App\Models\Reserva;
use App\Models\ReservaPasajero;
use App\Services\EquipajeService;
use App\Services\EstadoVueloService;
use App\Support\Cabina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReservaController extends ApiController
{
    public function __construct(private EstadoVueloService $estados) {}

    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            ...self::PAGINACION,
            'estado' => ['nullable', Rule::in(['confirmada', 'datos_pendientes', 'completada', 'cancelada_usuario', 'cancelada_aerolinea'])],
        ]);

        $pagina = Reserva::query()->with('vueloIda.estado')
            ->where('user_id', $request->user()->id)
            ->when($datos['estado'] ?? null, fn ($query, $estado) => $query->where('estado', $estado))
            ->orderByDesc('fecha_salida')->orderByDesc('id')
            ->paginate((int) ($datos['per_page'] ?? 30));

        return $this->pagina($pagina, $this->resumen(...));
    }

    public function show(Request $request, int $id, EquipajeService $equipajes): JsonResponse
    {
        $reserva = Reserva::query()->find($id);
        if (! $reserva) {
            return response()->json(['message' => __('Reserva no encontrada.')], 404);
        }

        if ((int) $reserva->user_id !== (int) $request->user()->id) {
            return response()->json(['message' => __('No tienes permisos para acceder a esta reserva.')], 403);
        }

        $reserva->load([
            'vueloIda.estado', 'pasajeros', 'pagos',
            'checkinEventos' => fn ($query) => $query->where('tipo', 'checkin_confirmado')->orderBy('id'),
        ]);
        $eventos = $reserva->checkinEventos->keyBy('reserva_pasajero_id');
        $equipaje = $equipajes->resumenReserva($reserva);
        $extras = $reserva->pagos->where('concepto', Pago::EXTRAS_CHECKIN)->where('estado', 'completado')->sum('cantidad');

        return response()->json(['data' => [
            ...$this->resumen($reserva),
            'precio_total' => $reserva->precio_total === null ? null : round((float) $reserva->precio_total + $extras, 2),
            'moneda' => 'EUR',
            'equipaje' => $this->piezas($equipaje),
            'equipaje_sin_asignar' => $this->piezas($equipaje['sin_asignar']),
            'pasajeros' => $reserva->pasajeros->map(function (ReservaPasajero $pasajero) use ($eventos, $equipaje): array {
                $meta = $eventos->get($pasajero->id)?->meta ?? [];
                $codigo = $pasajero->asiento_codigo;

                return [
                    'id' => $pasajero->id,
                    'nombre' => $pasajero->nombre,
                    'apellidos' => $pasajero->apellidos,
                    'equipaje' => $this->piezas($equipaje['pasajeros'][$pasajero->id]),
                    'asiento' => $codigo ? [
                        'codigo' => $codigo,
                        'tipo' => $meta['tipo_asiento'] ?? Cabina::tipoAsiento((int) $codigo),
                        'asignacion' => $meta['asiento_origen'] ?? null,
                        'coste_adicional' => $meta['importe_asiento'] ?? null,
                    ] : null,
                ];
            }),
        ]]);
    }

    private function piezas(array $resumen): array
    {
        $datos = ['total_piezas' => $resumen['total_piezas']];
        foreach (['cabina', 'incluido', 'compra', 'checkin'] as $grupo) {
            $datos[$grupo] = (object) $resumen[$grupo];
        }

        return $datos;
    }

    private function resumen(Reserva $reserva): array
    {
        return [
            'id' => $reserva->id,
            'localizador' => $reserva->localizador,
            'origen' => $reserva->origen,
            'destino' => $reserva->destino,
            'salida_prevista' => $reserva->salidaPrevista()?->toIso8601String(),
            'llegada_prevista' => $reserva->llegadaPrevista()?->toIso8601String(),
            'fecha_salida' => $reserva->fecha_salida?->toIso8601String(),
            'fecha_llegada' => $reserva->fecha_llegada?->toIso8601String(),
            'duracion_minutos' => $reserva->duracionMinutos(),
            'estado' => $reserva->estado,
            'estado_vuelo' => $reserva->vueloIda ? $this->estados->resolver($reserva->vueloIda) : null,
            'plan_tarifa' => $reserva->plan_tarifa,
            'checkin_estado' => $reserva->checkin_estado,
            'tarjetas_disponibles' => $reserva->puedeDescargarTarjetas(),
            'tarjetas_emitidas' => (bool) $reserva->tarjetas_emitidas,
            'checkin_disponible_ahora' => $reserva->checkinDisponibleAhora(),
        ];
    }
}
