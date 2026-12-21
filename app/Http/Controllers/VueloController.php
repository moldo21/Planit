<?php

namespace App\Http\Controllers;

use App\Models\Vuelo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class VueloController extends Controller
{
    public function index(Request $request)
    {
        return redirect()->route('destinos.index');
    }

    public function resultados(Request $request)
    {
        $busqueda = $this->construirBusqueda($request);

        $validator = Validator::make($busqueda, [
            'tipo_viaje'   => 'required|in:solo_ida,ida_vuelta',
            'origen'       => 'nullable|string|max:100',
            'destino'      => 'nullable|string|max:100|different:origen',
            'fecha_ida'    => 'nullable|date|after_or_equal:today',
            'fecha_vuelta' => 'nullable|date|after_or_equal:today|after_or_equal:fecha_ida',
            'adultos'      => 'required|integer|min:0|max:9',
            'menores'      => 'required|integer|min:0|max:8',
            'infantes'     => 'required|integer|min:0|max:8',
            'zona'         => 'required|in:all,schengen,international',
        ], [
            'fecha_ida.after_or_equal' => __('La fecha de ida no puede ser anterior a hoy.'),
        ]);

        $validator->after(function ($validator) use ($busqueda) {
            $adultos  = (int) $busqueda['adultos'];
            $menores  = (int) $busqueda['menores'];
            $infantes = (int) $busqueda['infantes'];

            if (($adultos + $menores + $infantes) < 1) {
                $validator->errors()->add('adultos', __('Debes seleccionar al menos un pasajero.'));
            }

            if ($infantes > $adultos) {
                $validator->errors()->add('infantes', __('Cada bebé debe viajar con un adulto.'));
            }

            if ($busqueda['tipo_viaje'] === 'ida_vuelta' && empty($busqueda['fecha_vuelta'])) {
                $validator->errors()->add('fecha_vuelta', __('La fecha de vuelta es obligatoria para ida y vuelta.'));
            }
        });

        if ($validator->fails()) {
            return redirect()->route('destinos.index')
                ->withErrors($validator)
                ->withInput();
        }

        $plazas = (int) $busqueda['adultos'] + (int) $busqueda['menores'];
        $idaVuelta = $busqueda['tipo_viaje'] === 'ida_vuelta';
        $ida = $this->consultarVuelos($busqueda['origen'], $busqueda['destino'], $busqueda['zona'], $plazas);
        if ($idaVuelta) {
            $ida->whereRaw('COALESCE(hora_llegada_estimada, hora_llegada_programada, fecha_llegada) IS NOT NULL');
        }
        [$vuelosIda, $avisoIda] = $this->buscarVuelosConFallback($ida, $busqueda['fecha_ida'], 'ida');

        $vuelosVuelta = collect();
        $avisoVuelta  = null;

        if ($idaVuelta && $vuelosIda->isNotEmpty()) {
            $primeraLlegada = $vuelosIda->min(fn (Vuelo $vuelo) => $vuelo->llegadaPrevista());
            $vuelta = $this->consultarVuelos($busqueda['destino'], $busqueda['origen'], $busqueda['zona'], $plazas)
                ->whereRaw(Vuelo::SALIDA_PREVISTA_SQL . ' > ?', [$primeraLlegada]);
            [$vuelosVuelta, $avisoVuelta] = $this->buscarVuelosConFallback($vuelta, $busqueda['fecha_vuelta'], 'vuelta');
        }

        return view('resultados', [
            'busqueda'       => $busqueda,
            'vuelosIda'      => $vuelosIda,
            'vuelosVuelta'   => $vuelosVuelta,
            'avisoIda'       => $avisoIda,
            'avisoVuelta'    => $avisoVuelta,
            'totalPasajeros' => (int) $busqueda['adultos'] + (int) $busqueda['menores'] + (int) $busqueda['infantes'],
        ]);
    }

    private function buscarVuelosConFallback(Builder $consulta, ?string $fecha, string $direccion): array
    {
        if (! $fecha) {
            return [$consulta->get(), null];
        }

        // Conservar los filtros de horario también al buscar el siguiente día disponible.
        $primero = (clone $consulta)->whereRaw(Vuelo::SALIDA_PREVISTA_SQL . ' >= ?', [$fecha])->first();
        if (! $primero) {
            return [collect(), null];
        }

        $salida = $primero->salidaPrevista();
        $vuelos = $consulta->whereRaw('DATE(' . Vuelo::SALIDA_PREVISTA_SQL . ') = ?', [$salida->toDateString()])->get();
        if ($salida->isSameDay($fecha)) {
            return [$vuelos, null];
        }

        $fechas = ['requested' => \Carbon\Carbon::parse($fecha)->format('d/m/Y'), 'available' => $salida->format('d/m/Y')];
        $aviso = $direccion === 'ida'
            ? __('No hay vuelos de ida el :requested. Se muestran los más cercanos del :available.', $fechas)
            : __('No hay vuelos de vuelta compatibles el :requested. Se muestran los más cercanos del :available.', $fechas);

        return [$vuelos, $aviso];
    }

    private function construirBusqueda(Request $request): array
    {
        return [
            'tipo_viaje'   => $request->input('tipo_viaje', 'ida_vuelta'),
            'origen'       => $request->input('origen'),
            'destino'      => $request->input('destino'),
            'fecha_ida'    => $request->input('fecha_ida'),
            'fecha_vuelta' => $request->input('fecha_vuelta'),
            'adultos'      => $request->input('adultos', 1),
            'menores'      => $request->input('menores', 0),
            'infantes'     => $request->input('infantes', 0),
            'zona'         => $request->input('zona', 'all'),
        ];
    }

    private function consultarVuelos(?string $origen, ?string $destino, string $zona, int $plazas): Builder
    {
        $query = Vuelo::query()
            ->enVenta()
            ->conPlazas($plazas)
            ->with(['ciudadOrigen', 'ciudadDestino', 'ofertas', 'estado'])
            ->orderByRaw(Vuelo::SALIDA_PREVISTA_SQL);

        $query->filtrarRuta($origen, $destino);

        if ($zona === 'schengen') {
            $query->where('es_schengen', true);
        }

        if ($zona === 'international') {
            $query->where('es_schengen', false);
        }

        return $query;
    }
}
