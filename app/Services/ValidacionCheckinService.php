<?php

namespace App\Services;

use App\Models\Reserva;
use App\Models\ReservaPasajero;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

class ValidacionCheckinService
{
    public function __construct(
        private DocumentacionService $documentacion,
        private AsientosService $asientos,
    ) {}

    /** @return array{errores: array, paso?: int}|null */
    public function validar(Reserva $reserva, Collection $pasajeros, array $datos): ?array
    {
        $errores = $this->validarCampos($reserva, $pasajeros, $datos);
        if ($errores) {
            return ['errores' => $errores];
        }

        $documentos = [];
        $seleccion = [];
        foreach ($pasajeros as $pasajero) {
            $campos = $datos["pasajero_{$pasajero->id}"];
            $documento = strtoupper(str_replace(' ', '', $campos['numero_documento']));
            if (isset($documentos[$documento])) {
                return ['errores' => ['checkin' => __('El documento :document está duplicado en esta reserva.', ['document' => $documento])]];
            }

            $documentos[$documento] = true;
            $seleccion[] = [
                'pasajero' => $pasajero,
                'tipo' => $campos['tipo_documento'],
                'numero' => $documento,
                'asiento' => strtoupper(trim($campos['asiento_codigo'] ?? '')),
            ];
        }

        $error = $this->validarSeleccion($reserva, $seleccion);
        if ($error) {
            return ['errores' => ['checkin' => $error], 'paso' => 2];
        }

        foreach ($seleccion as $datosPasajero) {
            $error = $this->documentacion->validarFormatoDocumento($datosPasajero['tipo'], $datosPasajero['numero']);
            if ($error) {
                $pasajero = $datosPasajero['pasajero'];

                return ['errores' => ['checkin' => "{$pasajero->nombre} {$pasajero->apellidos}: {$error}"]];
            }
        }

        $error = $this->validarDisponibilidad($reserva, $seleccion);

        return $error ? ['errores' => ['checkin' => $error], 'paso' => 2] : null;
    }

    public function esBebeEnReserva(ReservaPasajero $pasajero, Reserva $reserva): bool
    {
        if (is_null($pasajero->fecha_nacimiento) || is_null($reserva->fecha_salida)) {
            return false;
        }

        $fechaNacimiento = Carbon::parse($pasajero->fecha_nacimiento);
        $fechaSalida = Carbon::parse($reserva->fecha_salida);

        return $fechaNacimiento->diffInYears($fechaSalida) < 2;
    }

    private function validarCampos(Reserva $reserva, Collection $pasajeros, array $datos): array
    {
        $tiposDocumentoPermitidos = $this->documentacion->tiposDocumentoPermitidosPorRuta($reserva);
        $reglas = [];
        $mensajes = [];

        foreach ($pasajeros as $pasajero) {
            $clave = "pasajero_{$pasajero->id}";
            $reglas["{$clave}.nombre"] = 'required|string|max:100';
            $reglas["{$clave}.apellidos"] = 'required|string|max:150';
            $reglas["{$clave}.fecha_nacimiento"] = 'required|date|before:today';
            $reglas["{$clave}.tipo_documento"] = 'required|in:' . implode(',', $tiposDocumentoPermitidos);
            $reglas["{$clave}.numero_documento"] = ['required', 'string', 'max:20'];
            $reglas["{$clave}.asiento_codigo"] = 'nullable|string|max:10';
            $reglas["{$clave}.equipaje_extra"] = 'required|integer|min:0|max:3';

            $nombre = ['name' => "{$pasajero->nombre} {$pasajero->apellidos}"];
            $mensajes["{$clave}.nombre.required"] = __('Nombre requerido para pasajero :name.', $nombre);
            $mensajes["{$clave}.tipo_documento.required"] = __('Tipo de documento requerido para :name.', $nombre);
            $mensajes["{$clave}.numero_documento.required"] = __('Número de documento requerido para :name.', $nombre);
            $mensajes["{$clave}.tipo_documento.in"] = __('El documento elegido para :name no es válido para este destino.', $nombre);
        }

        return Validator::make($datos, $reglas, $mensajes)->errors()->toArray();
    }

    private function validarSeleccion(Reserva $reserva, array $seleccion): ?string
    {
        $asientosVistos = [];
        foreach ($seleccion as ['pasajero' => $pasajero, 'asiento' => $asiento]) {
            if ($asiento === '') {
                continue;
            }

            $nombre = trim("{$pasajero->nombre} {$pasajero->apellidos}");
            if ($this->esBebeEnReserva($pasajero, $reserva)) {
                return __(':name: los bebés no pueden seleccionar asiento. Viajan en el regazo de uno de sus padres.', ['name' => $nombre]);
            }

            if (isset($asientosVistos[$asiento])) {
                return __('Conflicto de asientos: :first y :second tienen el mismo asiento :seat. Selecciona uno nuevo para uno de ellos.', [
                    'first' => $nombre,
                    'second' => $asientosVistos[$asiento],
                    'seat' => $asiento,
                ]);
            }

            $asientosVistos[$asiento] = $nombre;
        }

        return null;
    }

    private function validarDisponibilidad(Reserva $reserva, array $seleccion): ?string
    {
        $codigos = array_filter(array_column($seleccion, 'asiento'), fn (string $codigo) => $codigo !== '');
        if (! $codigos) {
            return null;
        }

        $ocupados = ReservaPasajero::query()
            ->whereIn('reserva_id', $this->asientos->reservaIdsMismoVuelo($reserva))
            ->where('reserva_id', '!=', $reserva->id)
            ->whereIn('asiento_codigo', $codigos)
            ->pluck('asiento_codigo')
            ->map(fn (string $codigo) => strtoupper($codigo));

        foreach ($seleccion as ['pasajero' => $pasajero, 'asiento' => $asiento]) {
            if ($ocupados->containsStrict($asiento)) {
                return __(':name: el asiento :seat ya ha sido escogido por otro pasajero en este vuelo. Selecciona otro asiento.', [
                    'name' => trim("{$pasajero->nombre} {$pasajero->apellidos}"),
                    'seat' => $asiento,
                ]);
            }
        }

        return null;
    }
}
