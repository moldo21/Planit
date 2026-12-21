<?php

namespace App\Services;

use App\Models\EstadoVuelo;
use App\Models\Vuelo;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class EstadoVueloService
{
    public const MINUTOS_EMBARQUE = 45;
    private const MINUTOS_TOLERANCIA = 15;

    public function resolver(Vuelo|stdClass $vuelo, ?CarbonInterface $ahora = null): string
    {
        $ahora ??= now();
        $estado = $vuelo instanceof Vuelo
            ? $vuelo->estado?->codigo
            : ($vuelo->estado_codigo ?? null);

        if ($estado === 'cancelado') {
            return 'cancelado';
        }

        $salidaReal = $this->fecha($vuelo->hora_salida_real ?? null);
        if ($salidaReal && $salidaReal->lte($ahora)) {
            $llegadaReal = $this->fecha($vuelo->hora_llegada_real ?? null);
            if ($llegadaReal && $llegadaReal->gt($salidaReal) && $llegadaReal->lte($ahora)) {
                return 'aterrizado';
            }

            return 'en_vuelo';
        }

        $programada = $this->fecha($vuelo->hora_salida_programada ?? $vuelo->fecha_salida ?? null);
        $estimada = $this->fecha($vuelo->hora_salida_estimada ?? null);
        $prevista = $estimada ?? $programada;

        // Una demora comunicada se mantiene hasta que se confirme el embarque o la salida.
        if ($estado === 'retrasado') {
            return 'retrasado';
        }

        if ($estado === 'embarcando') {
            return 'embarcando';
        }

        if ($prevista && $ahora->gte($prevista->addMinutes(self::MINUTOS_TOLERANCIA))) {
            return 'retrasado';
        }

        if ($estimada && $programada && $estimada->gt($programada)) {
            return 'retrasado';
        }

        if ($prevista && $ahora->gte($prevista->subMinutes(self::MINUTOS_EMBARQUE))) {
            return 'embarcando';
        }

        return 'programado';
    }

    public function transiciones(string $estado): array
    {
        return match ($estado) {
            'programado', 'retrasado' => ['embarcando', 'retrasado', 'cancelado'],
            'embarcando' => ['en_vuelo', 'retrasado', 'cancelado'],
            'en_vuelo' => ['aterrizado'],
            default => [],
        };
    }

    public function cambiar(Vuelo $vuelo, array $datos): void
    {
        DB::transaction(function () use ($vuelo, $datos) {
            $actual = Vuelo::query()->lockForUpdate()->findOrFail($vuelo->id);
            $ahora = now()->startOfSecond();
            $destino = $datos['estado'];
            $origen = $this->resolver($actual, $ahora);
            if (! in_array($destino, $this->transiciones($origen), true)
                || in_array($actual->estado?->codigo, ['cancelado', 'aterrizado'], true)
                || $actual->hora_llegada_real || $actual->motivo_cancelacion
                || ($actual->hora_salida_real && $destino !== 'aterrizado')) {
                throw ValidationException::withMessages(['estado' => __('El estado actual del vuelo no permite esta operación.')]);
            }

            switch ($destino) {
                case 'retrasado':
                    $salida = CarbonImmutable::parse($datos['hora_salida_estimada']);
                    if ($salida->lte($actual->hora_salida_programada ?? $actual->fecha_salida) || $salida->lte($ahora)) {
                        throw ValidationException::withMessages([
                            'hora_salida_estimada' => __('La nueva salida debe ser futura y posterior a la programada.'),
                        ]);
                    }
                    $actual->hora_salida_estimada = $salida;
                    $actual->hora_llegada_estimada = $datos['hora_llegada_estimada'];
                    break;
                case 'cancelado':
                    $actual->motivo_cancelacion = $datos['motivo_cancelacion'];
                    $actual->activo = false;
                    break;
                case 'en_vuelo':
                    $actual->hora_salida_real = $ahora;
                    break;
                case 'aterrizado':
                    if (! $actual->hora_salida_real || $actual->hora_salida_real->gte($ahora)) {
                        throw ValidationException::withMessages(['estado' => __('El aterrizaje debe ser posterior al despegue.')]);
                    }
                    $actual->hora_llegada_real = $ahora;
                    break;
            }

            $actual->estado()->associate(EstadoVuelo::where('codigo', $destino)->firstOrFail());
            $actual->save();
            if ($actual->aerolinea_id && $destino !== 'embarcando') {
                $despegue = $destino === 'en_vuelo' ? $actual->id : null;
                app(AsignacionAvionService::class)->reorganizar($actual->aerolinea_id, despegue: $despegue);
                if ($despegue && ! $actual->refresh()->avion_id) {
                    throw ValidationException::withMessages(['estado' => __('No hay un avión disponible para este despegue.')]);
                }
            }
        });
    }

    private function fecha(string|CarbonInterface|null $valor): ?CarbonImmutable
    {
        return $valor ? CarbonImmutable::parse($valor) : null;
    }
}
