<?php

namespace App\Services;

use App\Models\Pago;
use App\Models\Reserva;
use App\Models\ReservaPasajero;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProcesarCheckinService
{
    public function __construct(
        private AsientosService $asientos,
        private CheckinEventoService $eventos,
        private EquipajeService $equipajes,
        private ValidacionCheckinService $validacion,
    ) {}

    public function procesar(Reserva $reserva, Collection $pasajeros, array $datos): bool
    {
        return DB::transaction(function () use ($reserva, $pasajeros, $datos): bool {
            // Serializar confirmaciones y volver a comprobar el vuelo antes de cobrar extras.
            $reserva = Reserva::query()->lockForUpdate()->findOrFail($reserva->id);
            if ($reserva->checkinRealizado()) {
                return false;
            }

            if ($reserva->vuelo_id) {
                $vuelo = $reserva->vueloIda()->lockForUpdate()->with('estado')->first();
                $reserva->setRelation('vueloIda', $vuelo);
            }
            if (! $reserva->checkinDisponibleAhora()) {
                throw ValidationException::withMessages([
                    'checkin' => __('No es posible realizar el check-in en esta reserva.'),
                ]);
            }

            $ahora = now();
            $reserva->checkin_realizado_en = $ahora;
            $actuales = $reserva->pasajeros()->orderBy('id')->get();
            if ($actuales->pluck('id')->sort()->values()->all() !== $pasajeros->pluck('id')->sort()->values()->all()) {
                throw ValidationException::withMessages(['checkin' => __('Se detectaron pasajeros que no pertenecen a la reserva.')]);
            }
            $pasajeros = $actuales;
            $seleccion = $this->asientosSeleccionados($reserva, $pasajeros, $datos);
            $anteriores = $pasajeros->pluck('asiento_codigo')->filter()->all();
            $manuales = array_filter($seleccion, fn ($codigo) => $codigo !== null && $codigo !== '');
            $mapa = $this->asientos->validarAsignacion($reserva, $manuales, $anteriores);
            $ocupados = array_keys(array_filter($mapa, fn ($info) => $info['estado'] === 'ocupado'));
            $asientosUsados = array_merge($ocupados, $manuales);
            if (count($ocupados) + count(array_filter($seleccion, fn ($codigo) => $codigo !== null)) > count($mapa)) {
                throw ValidationException::withMessages(['checkin' => __('No quedan asientos disponibles para asignación automática.')]);
            }
            if ($anteriores) {
                $reserva->pasajeros()->update(['asiento_codigo' => null]);
                $pasajeros = $reserva->pasajeros()->orderBy('id')->get();
            }
            $lineasAsientos = [];
            $incluidos = $reserva->asientosIncluidosEnPlan();
            $importeAsientos = 0;
            $asientosPagados = 0;
            $maletasExtra = 0;
            $asientosConfirmados = [];

            foreach ($pasajeros as $pasajero) {
                $campos = $datos["pasajero_{$pasajero->id}"];
                $elegido = $seleccion[$pasajero->id];
                $asiento = $elegido;
                if ($elegido === '') {
                    $asiento = $this->asientos->asignarAsientoAutomatico($asientosUsados);
                    $asientosUsados[] = $asiento;
                }

                if ($asiento !== null) {
                    $asientosConfirmados[] = $asiento;
                }

                $manual = $elegido !== null && $elegido !== '';
                $esDePago = $manual && ! $incluidos;
                $precioAsiento = 0;
                if ($esDePago) {
                    $precioAsiento = AsientosService::PRECIOS[$mapa[$elegido]['tipo']];
                    $importeAsientos += $precioAsiento;
                    $asientosPagados++;
                }

                $maletasPasajero = (int) $campos['equipaje_extra'];
                $maletasExtra += $maletasPasajero;
                $this->confirmarPasajero($pasajero, $campos, $asiento, $ahora);

                $this->equipajes->guardarExtraCheckin($reserva, $pasajero, $maletasPasajero);

                $nombre = trim("{$pasajero->nombre} {$pasajero->apellidos}");
                if ($asiento === null) {
                    $lineasAsientos[] = "{$nombre}: regazo de uno de sus padres";
                    $origenAsiento = 'sin_asiento_bebe';
                } elseif ($manual) {
                    $lineasAsientos[] = "{$nombre}: {$asiento} (seleccionado)";
                    $origenAsiento = 'seleccionado';
                } else {
                    $lineasAsientos[] = "{$nombre}: {$asiento} (auto)";
                    $origenAsiento = 'asignacion_automatica';
                }

                $this->eventos->registrar($reserva->id, $pasajero->id, 'checkin_confirmado', [
                    'asiento' => $asiento,
                    'asiento_origen' => $origenAsiento,
                    'seleccion_incluida_en_plan' => $incluidos,
                    'importe_asiento' => $precioAsiento,
                    'tipo_asiento' => $esDePago ? $mapa[$elegido]['tipo'] : null,
                    'importe_equipaje' => $maletasPasajero * EquipajeService::PRECIO_CHECKIN,
                    'peso_equipaje' => EquipajeService::PESO_CHECKIN,
                    'maletas_extra' => $maletasPasajero,
                    'documento_norm' => $pasajero->numero_documento_norm,
                ]);
            }

            if ($reserva->vuelo_id !== null) {
                $this->asientos->sincronizarOcupacion($reserva->vuelo_id, $anteriores);
            }

            $importeMaletas = $maletasExtra * EquipajeService::PRECIO_CHECKIN;

            if ($incluidos) {
                $resumenAsientos = 'Asientos incluidos en tu plan: ' . count($asientosConfirmados) . ' asignado(s), sin coste adicional';
            } else {
                $resumenAsientos = 'Asientos pago: ' . $asientosPagados . ' = ' . number_format($importeAsientos, 2) . ' EUR';
            }
            if (! empty($lineasAsientos)) {
                $resumenAsientos .= ' | ' . implode(' | ', $lineasAsientos);
            }

            $reserva->checkin_estado = 'confirmada';
            $reserva->tarjetas_emitidas = true;
            $reserva->asientos_resumen = substr($resumenAsientos, 0, 255);
            $reserva->equipaje_resumen = $this->equipajes->resumenParaGuardar($reserva);
            $reserva->save();

            $totalExtras = round($importeAsientos + $importeMaletas, 2);
            if ($totalExtras > 0) {
                $reserva->pagos()->create([
                    'concepto' => Pago::EXTRAS_CHECKIN,
                    'metodo' => 'tarjeta',
                    'cantidad' => $totalExtras,
                    'estado' => 'completado',
                    'fecha_pago' => $ahora,
                ]);
            }

            $this->eventos->registrar($reserva->id, null, 'tarjetas_emitidas', [
                'pasajeros' => $pasajeros->count(),
                'asientos_pago' => $asientosPagados,
                'maletas_extra' => $maletasExtra,
                'importe_total_extras' => $totalExtras,
            ]);

            return true;
        });
    }

    /** @return array<int, string|null> null para bebés, cadena vacía para asignación automática. */
    private function asientosSeleccionados(Reserva $reserva, Collection $pasajeros, array $datos): array
    {
        $seleccion = [];
        foreach ($pasajeros as $pasajero) {
            $codigo = $datos["pasajero_{$pasajero->id}"]['asiento_codigo'] ?? '';
            $bebe = $this->validacion->esBebeEnReserva($pasajero, $reserva);
            $editado = clone $pasajero;
            $editado->fecha_nacimiento = $datos["pasajero_{$pasajero->id}"]['fecha_nacimiento'];
            if ($bebe !== $this->validacion->esBebeEnReserva($editado, $reserva)) {
                throw ValidationException::withMessages([
                    'checkin' => __('La fecha de nacimiento no coincide con la categoría de pasajero reservada.'),
                ]);
            }
            $seleccion[$pasajero->id] = $bebe ? null : strtoupper(trim($codigo));
        }

        return $seleccion;
    }

    private function confirmarPasajero(ReservaPasajero $pasajero, array $campos, ?string $asiento, CarbonInterface $ahora): void
    {
        $pasajero->nombre = trim($campos['nombre']);
        $pasajero->apellidos = trim($campos['apellidos']);
        $pasajero->fecha_nacimiento = $campos['fecha_nacimiento'];
        $pasajero->tipo_documento = $campos['tipo_documento'];
        $pasajero->numero_documento = strtoupper($campos['numero_documento']);
        $pasajero->numero_documento_norm = str_replace(' ', '', $pasajero->numero_documento);
        $pasajero->asiento_codigo = $asiento;
        $pasajero->asiento_asignado_en = $asiento === null ? null : $ahora;
        $pasajero->checkin_confirmado_en = $ahora;
        $pasajero->save();
    }
}
