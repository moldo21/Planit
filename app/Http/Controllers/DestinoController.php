<?php

namespace App\Http\Controllers;

use App\Models\Ciudad;
use App\Models\Oferta;
use App\Models\Vuelo;
use App\Services\BusquedaCiudadService;
use App\Services\CalendarioVueloService;
use App\Services\InformacionDestinoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DestinoController extends Controller
{
    public function __construct(
        private BusquedaCiudadService $busqueda,
        private CalendarioVueloService $calendario,
        private InformacionDestinoService $informacion,
    ) {
    }

    public function index(Request $request)
    {
        $plazas = max(1, $request->integer('adultos', 1) + $request->integer('ninos'));
        $ciudades = Ciudad::orderBy('nombre')->get();
        $origenBuscado = trim($request->input('origen_buscar', ''));
        $destinoBuscado = trim($request->input('destino_buscar', ''));
        $destinoSeleccionado = null;
        $destinos = collect();
        $calendarioMesIda = null;
        $calendarioMesesIda = [];
        $preciosPorDiaIda = [];
        $mejorDiaIda = null;
        $mejorPrecioIda = null;
        $mesSeleccionadoIda = null;
        $calendarioMesVuelta = null;
        $calendarioMesesVuelta = [];
        $preciosPorDiaVuelta = [];
        $mejorDiaVuelta = null;
        $mejorPrecioVuelta = null;
        $mesSeleccionadoVuelta = null;
        $ofertasInspirate = collect();
        $mensaje = null;
        $hoy = now()->startOfDay();
        $mesMinimo = $hoy->copy()->startOfMonth();
        $mesMaximo = $mesMinimo->copy()->addMonths(6);

        $origen = $request->filled('origen_id')
            ? $ciudades->firstWhere('id', $request->integer('origen_id'))
            : null;
        $origen ??= $origenBuscado === '' ? $ciudades->first() : $this->busqueda->buscarOrigen($origenBuscado);

        if ($origen) {
            $destinos = $this->busqueda->destinosDesde($origen->id, $destinoBuscado);
            $destinoSeleccionado = $this->busqueda->seleccionarDestino(
                $destinos,
                $request->filled('destino_id') ? $request->integer('destino_id') : null,
                $destinoBuscado,
            );

            if ($destinoSeleccionado) {
                $mesSeleccionadoIda = $this->calendario->mesEnRango($request->input('mes_ida'), $mesMinimo, $mesMaximo);
                $mesSeleccionadoVuelta = max(
                    $mesSeleccionadoIda,
                    $this->calendario->mesEnRango($request->input('mes_vuelta'), $mesMinimo, $mesMaximo),
                );

                $calendarioMesesIda = $this->calendario->construirCalendarioRuta(
                    $origen->id, $destinoSeleccionado->id, $hoy, $mesMinimo, $mesMaximo, $plazas,
                );
                $calendarioMesesVuelta = $this->calendario->construirCalendarioRuta(
                    $destinoSeleccionado->id, $origen->id, $hoy, $mesMinimo, $mesMaximo, $plazas,
                );

                $ida = $calendarioMesesIda[$mesSeleccionadoIda];
                $calendarioMesIda = $ida['mes'];
                $preciosPorDiaIda = $ida['precios'];
                $mejorPrecioIda = $ida['min'];
                $mejorDiaIda = $ida['mejor_dia'];

                $vuelta = $calendarioMesesVuelta[$mesSeleccionadoVuelta];
                $calendarioMesVuelta = $vuelta['mes'];
                $preciosPorDiaVuelta = $vuelta['precios'];
                $mejorPrecioVuelta = $vuelta['min'];
                $mejorDiaVuelta = $vuelta['mejor_dia'];
            }

            if ($destinos->isEmpty()) {
                $mensaje = __('No hay destinos disponibles desde esta ciudad.');
            }
        } else {
            $mensaje = __('Selecciona un origen válido para consultar destinos y ofertas.');
        }

        // Mostrar todas las ciudades en el selector, tengan o no ofertas activas.
        $origenesOfertas = $ciudades->sortBy(fn (Ciudad $ciudad) => \App\Support\CityName::label($ciudad->nombre));

        $origenOfertaSeleccionado = $request->input('origen_oferta_id');
        if (!$origenOfertaSeleccionado && $origen && $origenesOfertas->contains('id', $origen->id)) {
            $origenOfertaSeleccionado = $origen->id;
        }
        if (!$origenOfertaSeleccionado && $origenesOfertas->isNotEmpty()) {
            $origenOfertaSeleccionado = $origenesOfertas->first()->id;
        }

        $origenInspirate = $ciudades->firstWhere('id', (int) $origenOfertaSeleccionado);
        if ($origenInspirate) {
            $ofertasInspirate = $this->calendario->ofertasInspirate(
                $origenInspirate,
                $ciudades,
                $hoy,
                $this->calendario->mesEnRango($request->input('mes_ida'), $mesMinimo, $mesMaximo),
                $plazas,
            );
        }

        $rol = null;
        if (Auth::check()) {
            $rol = strtolower(Auth::user()->rol->nombre);
        }
        $esAdmin = in_array($rol, ['admin', 'superadmin']);
        $esSuperAdmin = $rol === 'superadmin';

        return view('destinos.index', compact(
            'ciudades',
            'origen',
            'destinoSeleccionado',
            'destinos',
            'calendarioMesIda',
            'calendarioMesesIda',
            'preciosPorDiaIda',
            'mejorDiaIda',
            'mejorPrecioIda',
            'mesSeleccionadoIda',
            'calendarioMesVuelta',
            'calendarioMesesVuelta',
            'preciosPorDiaVuelta',
            'mejorDiaVuelta',
            'mejorPrecioVuelta',
            'mesSeleccionadoVuelta',
            'origenOfertaSeleccionado',
            'origenesOfertas',
            'ofertasInspirate',
            'origenBuscado',
            'destinoBuscado',
            'mensaje',
            'mesMinimo',
            'mesMaximo',
            'esAdmin',
            'esSuperAdmin'
        ));
    }

    public function show(Ciudad $destino, Request $request)
    {
        $plazas = max(1, $request->integer('adultos', 1) + $request->integer('ninos'));
        $ciudades = Ciudad::orderBy('nombre')->get();
        $origen = Ciudad::find($request->input('origen_id'));
        if (!$origen) {
            $origen = $ciudades->first();
        }

        if (!$origen) {
            return redirect()->route('destinos.index')
                ->with('error', __('No hay una ciudad de origen disponible.'));
        }

        $vuelos = Vuelo::with('ofertas')
            ->where('origen_ciudad_id', $origen->id)
            ->where('destino_ciudad_id', $destino->id)
            ->enVenta()
            ->conPlazas($plazas)
            ->orderByRaw(Vuelo::SALIDA_PREVISTA_SQL)
            ->get();

        $ofertas = Oferta::where('activo', true)
            ->whereDate('fecha_inicio', '<=', today())
            ->whereDate('fecha_fin', '>=', today())
            ->where('cupo', '>', 0)
            ->whereHas('vuelo', function ($query) use ($origen, $destino, $plazas) {
                $query->where('origen_ciudad_id', $origen->id)
                    ->where('destino_ciudad_id', $destino->id)
                    ->enVenta()
                    ->conPlazas($plazas);
            })
            ->with('vuelo')
            ->get();

        $rol = null;
        if (Auth::check()) {
            $rol = strtolower(Auth::user()->rol->nombre);
        }
        $esAdmin = in_array($rol, ['admin', 'superadmin']);
        $esSuperAdmin = $rol === 'superadmin';
        $infoAeropuerto = $this->informacion->construirInfoAeropuerto($destino);
        $infoTuristica = $this->informacion->construirInfoTuristica($destino);

        return view('destinos.show', compact(
            'ciudades',
            'origen',
            'destino',
            'vuelos',
            'ofertas',
            'esAdmin',
            'esSuperAdmin',
            'infoAeropuerto',
            'infoTuristica'
        ));
    }

    public function buscarCiudadesOrigen(Request $request): JsonResponse
    {
        return response()->json([
            'ciudades' => $this->busqueda->sugerencias((string) $request->input('q', '')),
        ]);
    }

    public function buscarCiudadesDestino(Request $request): JsonResponse
    {
        $origen = Ciudad::find($request->integer('origen_id'));
        if (! $origen) {
            return response()->json(['ciudades' => [], 'error' => __('Origen no válido')], 400);
        }

        return response()->json([
            'ciudades' => $this->busqueda->sugerencias((string) $request->input('q', ''), $origen->id),
        ]);
    }
}
