<?php

namespace App\Http\Controllers;

use App\Models\Vuelo;
use App\Services\CompraService;
use App\Services\PasajeroFrecuenteService;
use App\Services\PrecioVueloService;
use App\Support\TipoPasajero;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PasajeroController extends Controller
{
    public function __construct(private PrecioVueloService $precios) {}

    public function pasajeros(Request $request, PasajeroFrecuenteService $frecuentes)
    {
        $reserva = session('reserva');
        if ($reserva && !$request->hasAny(['vuelo_ida_id', 'adultos'])) {
            $seleccionParam = [];
            if (isset($reserva['seleccion'])) {
                $seleccionParam = $reserva['seleccion'];
            }
            $tipoViajeParam = 'solo_ida';
            if (isset($reserva['tipo_viaje'])) {
                $tipoViajeParam = $reserva['tipo_viaje'];
            }

            if ($error = $this->errorDisponibilidad($seleccionParam, $tipoViajeParam, $reserva['cantidades'])) {
                return redirect()->route('destinos.index')->withErrors(['plazas' => $error]);
            }

            $cotizacion = $this->precios->cotizar(
                $seleccionParam,
                $tipoViajeParam,
                $reserva['cantidades']['adultos'] + $reserva['cantidades']['menores'],
            );

            return view('pasajeros', [
                'tipoViaje'      => $reserva['tipo_viaje'],
                'adultos'        => $reserva['cantidades']['adultos'],
                'menores'        => $reserva['cantidades']['menores'],
                'infantes'       => $reserva['cantidades']['infantes'],
                'totalPasajeros' => array_sum($reserva['cantidades']),
                'esSchengen'     => $reserva['es_schengen'],
                'pasajerosFrecuentesPorTipo' => $frecuentes->paraCompra($request->user(), $cotizacion['vuelos']),
                'detalleVuelosSeleccionados' => $this->obtenerDetalleVuelosSeleccionados($cotizacion),
            ]);
        }

        $validator = Validator::make($request->all(), $this->reglaSeleccion());
        $this->verificarSeleccion($validator, $request);

        if ($validator->fails()) {
            return redirect()->route('principal')
                ->withErrors($validator)
                ->withInput();
        }

        $cantidades = $this->obtenerCantidades($request);
        $seleccion = $this->datosSeleccion($request);
        if ($error = $this->errorDisponibilidad($seleccion, $request->input('tipo_viaje', 'ida_vuelta'), $cantidades)) {
            return redirect()->route('destinos.index')->withErrors(['plazas' => $error]);
        }

        $cotizacion = $this->precios->cotizar(
            $seleccion,
            $request->input('tipo_viaje', 'ida_vuelta'),
            $cantidades['adultos'] + $cantidades['menores'],
        );
        $seleccion = $cotizacion['seleccion'];
        $esSchengen = $cotizacion['vuelos']['ida']->es_schengen
            && ($cotizacion['vuelos']['vuelta']->es_schengen ?? true);

        session()->put('reserva', [
            'tipo_viaje'      => $request->input('tipo_viaje', 'ida_vuelta'),
            'es_schengen'     => $esSchengen,
            'busqueda'        => [
                'tipo_viaje'   => $request->input('tipo_viaje', 'ida_vuelta'),
                'origen'       => $request->input('origen'),
                'destino'      => $request->input('destino'),
                'fecha_ida'    => $request->input('fecha_ida'),
                'fecha_vuelta' => $request->input('fecha_vuelta'),
                'adultos'      => $cantidades['adultos'],
                'menores'      => $cantidades['menores'],
                'infantes'     => $cantidades['infantes'],
                'zona'         => $request->input('zona', 'all'),
            ],
            'seleccion'       => $seleccion,
            'cantidades'      => $cantidades,
            'correo_contacto' => '',
            'pasajeros'       => ['adultos' => [], 'menores' => [], 'infantes' => []],
            'equipajes'       => [],
        ]);

        return view('pasajeros', [
            'tipoViaje'      => $request->input('tipo_viaje', 'ida_vuelta'),
            'adultos'        => $cantidades['adultos'],
            'menores'        => $cantidades['menores'],
            'infantes'       => $cantidades['infantes'],
            'totalPasajeros' => array_sum($cantidades),
            'esSchengen'     => $esSchengen,
            'pasajerosFrecuentesPorTipo' => $frecuentes->paraCompra($request->user(), $cotizacion['vuelos']),
            'detalleVuelosSeleccionados' => $this->obtenerDetalleVuelosSeleccionados($cotizacion),
        ]);
    }

    public function guardarPasajeros(Request $request)
    {
        $reserva = session('reserva');
        if (!$reserva) {
            return redirect()->route('principal')
                ->with('error', __('Sesión expirada. Inicia la búsqueda de nuevo.'));
        }

        $validator = Validator::make(
            $request->all(),
            $this->reglasPasajeros()
        );
        $this->verificarPasajeros($validator, $request, $reserva['cantidades']);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        session()->forget('reserva.resumen');
        session()->put('reserva.correo_contacto', $request->input('correo_contacto'));
        session()->put('reserva.pasajeros', $this->datosPasajeros($request));

        return redirect()->route('flight.baggage');
    }

    public function mostrarEquipajes()
    {
        $reserva = session('reserva');
        if (!$reserva || empty($reserva['pasajeros']['adultos']) && empty($reserva['pasajeros']['menores'])) {
            return redirect()->route('flight.passengers');
        }

        $pasajeros = $reserva['pasajeros'];
        $seleccion = $reserva['seleccion'];
        $tipoViaje = $reserva['tipo_viaje'];

        $tarifasEquipaje = CompraService::TARIFAS_EQUIPAJE;

        $listaPasajeros = [];
        foreach ($pasajeros['adultos'] as $i => $p) {
            $nombreAdulto = '';
            if (isset($p['nombre'])) {
                $nombreAdulto = $p['nombre'];
            }
            $apellidosAdulto = '';
            if (isset($p['apellidos'])) {
                $apellidosAdulto = $p['apellidos'];
            }
            $listaPasajeros[] = ['clave' => 'adulto_' . $i, 'tipo' => 'Adulto', 'nombre' => trim($nombreAdulto . ' ' . $apellidosAdulto)];
        }
        foreach ($pasajeros['menores'] as $i => $p) {
            $nombreMenor = '';
            if (isset($p['nombre'])) {
                $nombreMenor = $p['nombre'];
            }
            $apellidosMenor = '';
            if (isset($p['apellidos'])) {
                $apellidosMenor = $p['apellidos'];
            }
            $listaPasajeros[] = ['clave' => 'menor_' . $i, 'tipo' => 'Niño', 'nombre' => trim($nombreMenor . ' ' . $apellidosMenor)];
        }
        foreach ($pasajeros['infantes'] as $i => $p) {
            $nombreInfante = '';
            if (isset($p['nombre'])) {
                $nombreInfante = $p['nombre'];
            }
            $apellidosInfante = '';
            if (isset($p['apellidos'])) {
                $apellidosInfante = $p['apellidos'];
            }
            $listaPasajeros[] = ['clave' => 'infante_' . $i, 'tipo' => 'Bebé', 'nombre' => trim($nombreInfante . ' ' . $apellidosInfante)];
        }

        $cotizacion = $this->precios->cotizar($seleccion, $tipoViaje, $this->precios->pasajerosFacturables($pasajeros));

        return view('equipajes', [
            'tipoViaje'       => $tipoViaje,
            'esSchengen'      => $reserva['es_schengen'],
            'correoContacto'  => $reserva['correo_contacto'],
            'detalleVuelosSeleccionados' => $this->obtenerDetalleVuelosSeleccionados($cotizacion),
            'tarifasEquipaje' => $tarifasEquipaje,
            'listaPasajeros'  => $listaPasajeros,
            'precioBaseTotal' => $cotizacion['total'],
        ]);
    }

    public function guardarEquipajes(Request $request)
    {
        if (!session('reserva')) {
            return redirect()->route('principal');
        }

        session()->forget('reserva.resumen');
        session()->put('reserva.equipajes', (array) $request->input('equipajes', []));

        return redirect()->route('flight.summary');
    }

    private function errorDisponibilidad(array $seleccion, string $tipo, array $cantidades): ?string
    {
        $ids = [$seleccion['vuelo_ida_id']];
        if ($tipo === 'ida_vuelta') {
            $ids[] = $seleccion['vuelo_vuelta_id'];
        }

        $vuelos = Vuelo::query()->enVenta()->whereKey($ids)->get()->keyBy('id');
        if ($vuelos->count() !== count($ids)) {
            return __('Este vuelo ya no está a la venta. Busca otro vuelo.');
        }

        if ($tipo === 'ida_vuelta' && ! $vuelos[$ids[0]]->admiteVuelta($vuelos[$ids[1]])) {
            return __('La vuelta debe salir después de la llegada del vuelo de ida.');
        }

        if ($vuelos->max('asientos_disponibles') > \App\Support\Cabina::capacidad() || $vuelos->min('asientos_disponibles') < $cantidades['adultos'] + $cantidades['menores']) {
            return __('No quedan suficientes plazas. Busca otro vuelo.');
        }

        return null;
    }

    private function reglaSeleccion(): array
    {
        return [
            'adultos'         => 'required|integer|min:0|max:9',
            'menores'         => 'required|integer|min:0|max:8',
            'infantes'        => 'required|integer|min:0|max:8',
            'tipo_viaje'      => 'nullable|in:solo_ida,ida_vuelta',
            'vuelo_ida_id'    => 'required|integer|exists:vuelos,id',
            'plan_ida'        => 'required|in:PLANIT EASY,PLANIT COMFORT',
            'vuelo_vuelta_id' => 'nullable|integer|exists:vuelos,id',
            'plan_vuelta'     => 'nullable|in:PLANIT EASY,PLANIT COMFORT',
        ];
    }

    private function reglasPasajeros(): array
    {
        return [
            'correo_contacto' => 'required|email',
            'adultos' => 'nullable|array',
            'adultos.*.nombre' => 'required|string|max:100',
            'adultos.*.apellidos' => 'required|string|max:150',
            'adultos.*.fecha_nacimiento' => 'required|date|before_or_equal:today',
            'menores' => 'nullable|array',
            'menores.*.nombre' => 'required|string|max:100',
            'menores.*.apellidos' => 'required|string|max:150',
            'menores.*.fecha_nacimiento' => 'required|date|before_or_equal:today',
            'infantes' => 'nullable|array',
            'infantes.*.nombre' => 'required|string|max:100',
            'infantes.*.apellidos' => 'required|string|max:150',
            'infantes.*.fecha_nacimiento' => 'required|date|before_or_equal:today',
        ];
    }

    private function verificarSeleccion($validator, Request $request): void
    {
        $validator->after(function ($validator) use ($request) {
            $cantidades = $this->obtenerCantidades($request);
            $this->validarMinimoPasajeros($validator, $cantidades, __('Debes seleccionar al menos un pasajero.'));
            $this->validarInfantesConAdultos($validator, $cantidades);
            $this->validarCamposVueltaVuelta($validator, $request);
        });
    }

    private function verificarPasajeros($validator, Request $request, array $cantidades): void
    {
        $validator->after(function ($validator) use ($request, $cantidades) {
            $this->validarMinimoPasajeros($validator, $cantidades, 'Debes incluir al menos un pasajero.');
            $this->validarInfantesConAdultos($validator, $cantidades);
            $this->validarCoincidenCantidades($validator, $request, $cantidades);
            $ids = session('reserva.seleccion');
            $vuelos = [$ids['vuelo_ida_id']];
            if (session('reserva.tipo_viaje') === 'ida_vuelta') {
                $vuelos[] = $ids['vuelo_vuelta_id'];
            }
            $ultimaSalida = Vuelo::whereKey($vuelos)
                ->get()
                ->max(fn (Vuelo $vuelo) => $vuelo->salidaPrevista());
            $this->validarRangoEdad($validator, $request, 'adultos', __('debe ser mayor de 16 años para ser adulto.'), $ultimaSalida);
            $this->validarRangoEdad($validator, $request, 'menores', __('debe estar entre 2 y 15 años.'), $ultimaSalida);
            $this->validarRangoEdad($validator, $request, 'infantes', __('Si cumple dos años antes o el día del vuelo, selecciona la categoría de niño.'), $ultimaSalida);
        });
    }

    private function validarMinimoPasajeros($validator, array $cantidades, string $mensaje): void
    {
        if (array_sum($cantidades) < 1) {
            $validator->errors()->add('adultos', $mensaje);
        }
    }

    private function validarInfantesConAdultos($validator, array $cantidades): void
    {
        if ($cantidades['infantes'] > $cantidades['adultos']) {
            $validator->errors()->add('infantes', __('Cada bebé debe viajar con un adulto.'));
        }
    }

    private function validarCoincidenCantidades($validator, Request $request, array $cantidades): void
    {
        foreach (['adultos', 'menores', 'infantes'] as $campo) {
            if (count((array) $request->input($campo, [])) !== $cantidades[$campo]) {
                $validator->errors()->add($campo, "El número de {$campo} no coincide con la selección inicial.");
            }
        }
    }

    private function validarCamposVueltaVuelta($validator, Request $request): void
    {
        if ($request->input('tipo_viaje') !== 'ida_vuelta') {
            return;
        }
        foreach (['vuelo_vuelta_id', 'plan_vuelta'] as $campo) {
            if (!$request->filled($campo)) {
                $validator->errors()->add($campo, 'Faltan datos del vuelo de vuelta.');
            }
        }
    }

    private function validarRangoEdad($validator, Request $request, string $campo, string $mensaje, ?Carbon $salida = null): void
    {
        foreach ((array) $request->input($campo, []) as $index => $persona) {
            if (empty($persona['fecha_nacimiento']) || $validator->errors()->has("{$campo}.{$index}.fecha_nacimiento")) {
                continue;
            }
            $nacimiento = Carbon::parse($persona['fecha_nacimiento']);
            $edad = $nacimiento->diff($salida ?? today())->y;
            if ($edad > 150 || TipoPasajero::segunEdad($edad)->grupo() !== $campo) {
                $validator->errors()->add(
                    "{$campo}.{$index}.fecha_nacimiento",
                    __('Edad inválida en posición :index: :message', ['index' => $index + 1, 'message' => $mensaje])
                );
            }
        }
    }

    private function obtenerCantidades(Request $request): array
    {
        return [
            'adultos'  => (int) $request->input('adultos', 0),
            'menores'  => (int) $request->input('menores', 0),
            'infantes' => (int) $request->input('infantes', 0),
        ];
    }

    private function datosSeleccion(Request $request): array
    {
        $vueloVueltaId = null;
        if ($request->filled('vuelo_vuelta_id')) {
            $vueloVueltaId = (int) $request->input('vuelo_vuelta_id');
        }

        return [
            'vuelo_ida_id'    => (int) $request->input('vuelo_ida_id'),
            'plan_ida'        => $request->input('plan_ida'),
            'vuelo_vuelta_id' => $vueloVueltaId,
            'plan_vuelta'     => $request->input('plan_vuelta'),
        ];
    }

    private function datosPasajeros(Request $request): array
    {
        return [
            'adultos'  => (array) $request->input('adultos', []),
            'menores'  => (array) $request->input('menores', []),
            'infantes' => (array) $request->input('infantes', []),
        ];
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
