<?php

namespace App\Services;

use App\Models\Equipaje;
use App\Models\Pago;
use App\Models\Pasajero;
use App\Models\Reserva;
use App\Models\ReservaPasajero;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CompraService
{
    public const TARIFAS_EQUIPAJE = [20 => 120, 25 => 130, 30 => 140];

    public function __construct(private EquipajeService $equipajes, private PrecioVueloService $precios) {}

    public function cotizarCompra(array $reserva, bool $bloquear = false): array
    {
        $personas = $this->precios->pasajerosFacturables($reserva['pasajeros']);
        $cotizacion = $this->precios->cotizar($reserva['seleccion'], $reserva['tipo_viaje'], $personas, $bloquear);
        $vuelos = $cotizacion['vuelos'];
        foreach ($vuelos as $vuelo) {
            if (! $vuelo->activo || ! $vuelo->admiteOperacionesPrevias(now())) {
                throw new \DomainException(__('Este vuelo ya no está a la venta. Busca otro vuelo.'));
            }
        }
        if (isset($vuelos['vuelta']) && ! $vuelos['ida']->admiteVuelta($vuelos['vuelta'])) {
            throw new \DomainException(__('La vuelta debe salir después de la llegada del vuelo de ida.'));
        }

        $cotizacion['equipajes'] = [];
        $cotizacion['totales'] = [];
        foreach ($cotizacion['vuelos'] as $tramo => $vuelo) {
            $precio = $cotizacion['seleccion']["precio_{$tramo}"];
            $total = $this->precios->totalTramo($precio, $personas);
            $cotizacion['equipajes'][$tramo] = [];
            foreach ($reserva['equipajes'] as $clave => $equipajes) {
                foreach (array_keys((array) ($equipajes[$tramo] ?? [])) as $peso) {
                    if (isset(self::TARIFAS_EQUIPAJE[$peso])) {
                        $cotizacion['equipajes'][$tramo][] = [$clave, $peso];
                        $total += self::TARIFAS_EQUIPAJE[$peso];
                    }
                }
            }
            $cotizacion['totales'][$tramo] = round($total, 2);
        }
        $cotizacion['totalCentimos'] = (int) round(array_sum($cotizacion['totales']) * 100);

        return $cotizacion;
    }

    public function confirmar(array $reserva, ?int $usuarioId): array
    {
        return DB::transaction(function () use ($reserva, $usuarioId): array {
            $trayectos = $reserva['tipo_viaje'] === 'ida_vuelta' ? ['ida', 'vuelta'] : ['ida'];
            $plazas = $this->precios->pasajerosFacturables($reserva['pasajeros']);
            $ids = array_map(fn (string $tramo) => $reserva['seleccion']["vuelo_{$tramo}_id"], $trayectos);
            sort($ids, SORT_NUMERIC);
            foreach ($ids as $id) {
                PlazasService::reservar((int) $id, $plazas);
            }

            $cotizacion = $this->cotizarCompra($reserva, bloquear: true);
            if ($cotizacion['totalCentimos'] !== $reserva['resumen']['centimos']) {
                throw new PrecioModificado($cotizacion['totalCentimos']);
            }

            $localizadores = [];
            foreach ($trayectos as $trayecto) {
                $localizadores[$trayecto] = $this->guardarTrayecto($reserva, $cotizacion, $trayecto, $usuarioId);
            }

            return $localizadores;
        });
    }

    private function guardarTrayecto(array $datos, array $cotizacion, string $trayecto, ?int $usuarioId): string
    {
        $vuelo = $cotizacion['vuelos'][$trayecto];
        $plan = $cotizacion['seleccion']["plan_{$trayecto}"];
        $comfort = $plan === 'PLANIT COMFORT';
        $grupos = $datos['pasajeros'];
        $personas = $this->precios->pasajerosFacturables($grupos);
        $total = $cotizacion['totales'][$trayecto];
        $maletas = $cotizacion['equipajes'][$trayecto];

        $climas = ['Soleado', 'Parcialmente nublado', 'Despejado', 'Lluvia ligera', 'Nublado', 'Viento y fresco'];
        $reserva = Reserva::create([
            'user_id' => $usuarioId,
            'enlazada_en' => $usuarioId === null ? null : now(),
            'localizador' => strtoupper(Str::random(8)),
            'vuelo_id' => $vuelo->id,
            'plazas_reservadas' => $personas,
            'vuelo_vuelta_id' => null,
            'plan_tarifa' => $comfort ? 'planit_comfort' : 'planit_easy',
            'precio_total' => $total,
            'estado' => 'confirmada',
            'email_contacto' => $datos['correo_contacto'] ?? '',
            'origen' => $vuelo->origen ?: ($vuelo->ciudadOrigen?->nombre ?? ''),
            'destino' => $vuelo->destino ?: ($vuelo->ciudadDestino?->nombre ?? ''),
            'fecha_salida' => $vuelo->salidaPrevista(),
            'fecha_llegada' => $vuelo->llegadaPrevista(),
            'asientos_resumen' => 'Se asignan tras el check-in online',
            'meteorologia_resumen' => $climas[array_rand($climas)],
        ]);

        $pasajeros = $this->guardarPasajeros($reserva, $grupos);
        foreach ($maletas as [$clave, $peso]) {
            Equipaje::create([
                'pasajero_id' => $pasajeros[$clave]->id,
                'vuelo_id' => $vuelo->id,
                'tipo' => 'facturado',
                'peso' => (string) $peso,
                'cantidad' => 1,
                'precio' => self::TARIFAS_EQUIPAJE[$peso],
            ]);
        }

        $reserva->equipaje_resumen = $this->equipajes->resumenParaGuardar($reserva);
        $reserva->save();

        Pago::create([
            'reserva_id' => $reserva->id,
            'concepto' => Pago::COMPRA_INICIAL,
            'metodo' => 'tarjeta',
            'cantidad' => $total,
            'estado' => 'completado',
            'fecha_pago' => now(),
        ]);

        BuzonDemo::notificarReserva($reserva);

        return $reserva->localizador;
    }

    private function guardarPasajeros(Reserva $reserva, array $grupos): array
    {
        $mapa = [];
        $tipos = ['adultos' => ['adulto', 'adulto'], 'menores' => ['menor', 'nino'], 'infantes' => ['infante', 'bebe']];

        foreach ($tipos as $grupo => [$clave, $tipo]) {
            foreach ($grupos[$grupo] as $indice => $persona) {
                $datos = [
                    'reserva_id' => $reserva->id,
                    'nombre' => $persona['nombre'],
                    'apellidos' => $persona['apellidos'],
                    'fecha_nacimiento' => $persona['fecha_nacimiento'] ?? null,
                ];
                $mapa["{$clave}_{$indice}"] = Pasajero::create($datos + [
                    'tipo' => $tipo,
                    'documento_identidad' => $persona['documento_identidad'] ?? null,
                    'nacionalidad' => $persona['nacionalidad'] ?? null,
                ]);
                ReservaPasajero::create($datos + [
                    'pasajero_id' => $mapa["{$clave}_{$indice}"]->id,
                ]);
            }
        }

        return $mapa;
    }
}
