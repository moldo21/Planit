<?php

namespace App\Http\Controllers;

use App\Models\Vuelo;
use App\Services\CompraService;
use App\Services\PrecioModificado;
use App\Support\Formato;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CompraController extends Controller
{
    public function __construct(private CompraService $compras) {}

    public function resumen()
    {
        $reserva = session('reserva');

        if (!$reserva) {
            return redirect()->route('principal')
                ->with('error', __('Sesión expirada. Inicia la búsqueda de nuevo.'));
        }

        $adultos   = $reserva['pasajeros']['adultos'];
        $menores   = $reserva['pasajeros']['menores'];
        $infantes  = $reserva['pasajeros']['infantes'];
        $tipoViaje = $reserva['tipo_viaje'];
        try {
            $cotizacion = $this->compras->cotizarCompra($reserva);
        } catch (\DomainException $e) {
            return redirect()->route('destinos.index')->withErrors(['plazas' => $e->getMessage()]);
        }
        $seleccion = $cotizacion['seleccion'];
        $precioBase = $cotizacion['total'];
        $totalFinal = $cotizacion['totalCentimos'] / 100;
        $precioEquipajes = round($totalFinal - $precioBase, 2);
        $anterior = $reserva['resumen']['centimos'] ?? null;
        $resumenId = Str::random(32);
        session()->put('reserva.resumen', ['id' => $resumenId, 'centimos' => $cotizacion['totalCentimos']]);

        $resumenEquipajes = [];
        $nombresPasajeros = [];

        foreach (['adulto' => $adultos, 'menor' => $menores, 'infante' => $infantes] as $tipo => $grupo) {
            foreach ($grupo as $indice => $persona) {
                $nombresPasajeros["{$tipo}_{$indice}"] = trim(($persona['nombre'] ?? '') . ' ' . ($persona['apellidos'] ?? ''));
            }
        }

        foreach ($cotizacion['equipajes'] as $trayecto => $maletas) {
            foreach ($maletas as [$clave, $peso]) {
                $resumenEquipajes[] = [
                    'pasajero' => $nombresPasajeros[$clave] ?? __('Pasajero'),
                    'tramo' => $trayecto,
                    'peso' => (int) $peso,
                    'precio' => CompraService::TARIFAS_EQUIPAJE[$peso],
                ];
            }
        }

        return view('resumen', [
            'resumenId' => $resumenId,
            'precioAnterior' => $anterior !== null && $anterior !== $cotizacion['totalCentimos'] ? $anterior / 100 : null,
            'tipoViaje'       => $tipoViaje,
            'seleccion'       => $seleccion,
            'correoContacto'  => $reserva['correo_contacto'],
            'detalleVuelosSeleccionados' => $this->obtenerDetalleVuelosSeleccionados($cotizacion),
            'numAdultos'      => count($adultos),
            'numMenores'      => count($menores),
            'numInfantes'     => count($infantes),
            'resumenEquipajes' => $resumenEquipajes,
            'precioBase'      => $precioBase,
            'precioEquipajes' => $precioEquipajes,
            'totalFinal'      => $totalFinal,
        ]);
    }

    public function pagar(Request $request)
    {
        $isJson = $request->wantsJson();

        $reserva = session('reserva');

        if (!$reserva) {
            if ($isJson) {
                return response()->json(['success' => false, 'message' => __('Sesión expirada. Inicia la búsqueda de nuevo.')], 422);
            }
            return redirect()->route('principal')
                ->with('error', __('Sesión expirada. Inicia la búsqueda de nuevo.'));
        }
        if (empty($reserva['resumen']['id']) || $request->input('resumen_id') !== $reserva['resumen']['id']) {
            $mensaje = __('Revisa el resumen actualizado antes de confirmar el pago.');

            return $isJson
                ? response()->json(['success' => false, 'message' => $mensaje, 'redirect' => route('flight.summary')], 409)
                : redirect()->route('flight.summary')->with('error', $mensaje);
        }

        $emailContacto = (string) ($reserva['correo_contacto'] ?? '');
        $usuarioAutenticado = Auth::check();

        try {
            $localizadoresGenerados = $this->compras->confirmar($reserva, Auth::id());

            $localizadorPrincipal = '';
            if (isset($localizadoresGenerados['ida'])) {
                $localizadorPrincipal = $localizadoresGenerados['ida'];
            }
            if ($usuarioAutenticado) {
                $gestionUrl = route('mis-reservas.index');
            } else {
                $gestionUrl = route('mis-viajes.index', [
                    'localizador'    => $localizadorPrincipal,
                    'email_contacto' => $emailContacto,
                ]);
            }

            session()->forget('reserva');
            session()->put('compra_completada', [
                'localizadores'     => $localizadoresGenerados,
                'gestion_url'       => $gestionUrl,
                'enlazada_a_cuenta' => $usuarioAutenticado,
                'correo_contacto'   => $emailContacto,
            ]);

            if ($isJson) {
                return response()->json([
                    'success'           => true,
                    'redirect'          => route('flight.completed'),
                    'localizador'       => $localizadorPrincipal,
                    'gestion_url'       => $gestionUrl,
                    'gestion_label'     => __('Ir a Mis viajes'),
                    'enlazada_a_cuenta' => $usuarioAutenticado,
                ]);
            }

            $mensajeExito = __('Reserva completada.');
            if ($localizadorPrincipal) {
                $mensajeExito .= ' ' . __('Localizador de ida: :code', ['code' => $localizadorPrincipal]);
            }
            if ($usuarioAutenticado) {
                $mensajeExito .= ' ' . __('Las reservas han quedado enlazadas a tu cuenta.');
            }

            return redirect()->route('flight.completed')->with('success', $mensajeExito);

        } catch (PrecioModificado $e) {
            session()->forget('reserva.resumen.id');
            if ($isJson) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'anterior' => Formato::euros($reserva['resumen']['centimos'] / 100),
                    'nuevo' => Formato::euros($e->nuevoTotalCentimos / 100),
                    'redirect' => route('flight.summary'),
                ], 409);
            }

            return redirect()->route('flight.summary');
        } catch (\DomainException $e) {
            if ($isJson) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
            }

            return redirect()->route('destinos.index')->withErrors(['plazas' => $e->getMessage()]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Error en pago: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            if ($isJson) {
                return response()->json([
                    'success' => false,
                    'message' => __('Ha ocurrido un error al procesar el pago. Inténtalo de nuevo.'),
                ], 500);
            }

            return redirect()->route('flight.summary')
                ->with('error', __('Ha ocurrido un error al procesar el pago.'));
        }
    }

    public function completada()
    {
        $compraCompletada = session('compra_completada');

        if (!$compraCompletada) {
            return redirect()->route('principal');
        }

        return view('compra-completada', [
            'compraCompletada' => $compraCompletada,
        ]);
    }

    private function obtenerDetalleVuelosSeleccionados(array $cotizacion): array
    {
        $detalle = [];
        foreach ($cotizacion['vuelos'] as $tramo => $vuelo) {
            $detalle[$tramo] = $this->mapearDetalleVuelo(
                $vuelo,
                $cotizacion['seleccion']["plan_{$tramo}"],
                $cotizacion['seleccion']["precio_{$tramo}"],
            );
        }

        return $detalle;
    }

    private function mapearDetalleVuelo(Vuelo $vuelo, ?string $plan, $precio): array
    {
        $origen = $vuelo->origen;
        if (!$origen) {
            $ciudadOrigen = $vuelo->ciudadOrigen;
            $origen = __('Origen');
            if ($ciudadOrigen) {
                $origen = $ciudadOrigen->nombre;
            }
        }

        $destino = $vuelo->destino;
        if (!$destino) {
            $ciudadDestino = $vuelo->ciudadDestino;
            $destino = __('Destino');
            if ($ciudadDestino) {
                $destino = $ciudadDestino->nombre;
            }
        }

        $planTexto = $plan;
        if (!$planTexto) {
            $planTexto = __('Plan no definido');
        }

        $precioTexto = '--';
        if (is_numeric($precio)) {
            $precioTexto = \App\Support\Formato::euros((float) $precio);
        }

        $zona = __('Fuera Schengen');
        if ($vuelo->es_schengen) {
            $zona = 'Schengen';
        }

        return [
            'ruta' => \App\Support\CityName::label($origen).' -> '.\App\Support\CityName::label($destino),
            'vuelo' => $vuelo,
            'plan' => $planTexto,
            'precio' => $precioTexto,
            'zona' => $zona,
        ];
    }
}
