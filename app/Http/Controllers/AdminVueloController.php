<?php

namespace App\Http\Controllers;

use App\Models\EstadoVuelo;
use App\Models\Reserva;
use App\Models\Vuelo;
use App\Services\AsignacionAvionService;
use App\Services\RutaVueloService;
use App\Services\EstadoVueloService;
use App\Support\Cabina;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminVueloController extends Controller
{
    public function index(Request $request, EstadoVueloService $estados): View
    {
        $origen = trim((string) $request->query('origen', ''));
        $destino = trim((string) $request->query('destino', ''));

        $ahora = now();
        $filtroEstado = $request->string('estado')->toString();
        $codigos = EstadoVuelo::query()->orderBy('id')->pluck('codigo');
        $query = Vuelo::query()
            ->with(['ciudadOrigen', 'ciudadDestino', 'estado', 'avion.tipoAvion', 'ruta.aeropuertoOrigen', 'ruta.aeropuertoDestino'])
            ->orderByDesc('fecha_salida')
            ->orderByDesc('id');

        if ($request->boolean('sin_avion')) {
            $query->whereNull('avion_id')->whereNull('hora_salida_real')->whereNull('motivo_cancelacion')
                ->whereDoesntHave('estado', fn ($q) => $q->where('codigo', 'cancelado'));
        }

        $query->filtrarRuta($origen, $destino);

        if ($codigos->containsStrict($filtroEstado)) {
            // Filtrar antes de paginar con el mismo reloj y las mismas reglas que la web pública.
            $ids = $query->clone()
                ->reorder()
                ->leftJoin('estados_vuelo as ev', 'ev.id', '=', 'vuelos.estado_id')
                ->select('vuelos.id', 'ev.codigo as estado_codigo', 'fecha_salida', 'hora_salida_programada',
                    'hora_salida_estimada', 'hora_salida_real', 'hora_llegada_real')
                ->toBase()
                ->cursor()
                ->filter(fn ($fila) => $estados->resolver($fila, $ahora) === $filtroEstado)
                ->pluck('id')
                ->all();
            $query->whereIntegerInRaw('vuelos.id', $ids);
        }

        $vuelos = $query
            ->paginate(12)
            ->withQueryString();

        $vuelos->getCollection()->loadSum(['reservasIda as vendidas' => fn ($q) => $q
            ->whereNotIn('estado', ['cancelada_usuario', 'cancelada_aerolinea'])], 'plazas_reservadas');
        foreach ($vuelos as $vuelo) {
            $vuelo->estado_visible = $estados->resolver($vuelo, $ahora);
        }

        return view('admin.vuelos.index', [
            'codigos' => $codigos,
            'filtroEstado' => $filtroEstado,
            'vuelos' => $vuelos,
            'filtroOrigen' => $origen,
            'filtroDestino' => $destino,
        ]);
    }

    public function operaciones(Vuelo $vuelo, EstadoVueloService $estados): View
    {
        $estado = $estados->resolver($vuelo);

        return view('admin.vuelos.operaciones', [
            'vuelo' => $vuelo,
            'estado' => $estado,
            'acciones' => $estados->transiciones($estado),
        ]);
    }

    public function cambiarEstado(Request $request, Vuelo $vuelo, EstadoVueloService $estados): RedirectResponse
    {
        $datos = $request->validate([
            'estado' => ['required', 'string', 'in:embarcando,retrasado,en_vuelo,aterrizado,cancelado'],
            'hora_salida_estimada' => ['exclude_unless:estado,retrasado', 'required', 'date_format:Y-m-d\TH:i'],
            'hora_llegada_estimada' => ['exclude_unless:estado,retrasado', 'required', 'date_format:Y-m-d\TH:i', 'after:hora_salida_estimada'],
            'motivo_cancelacion' => ['exclude_unless:estado,cancelado', 'required', 'string', 'max:255'],
        ], [
            'hora_llegada_estimada.after' => __('La llegada estimada debe ser posterior a la salida estimada.'),
            'motivo_cancelacion.required' => __('Indica el motivo de cancelación.'),
        ], [
            'hora_salida_estimada' => __('Salida estimada'),
            'hora_llegada_estimada' => __('Llegada estimada'),
            'motivo_cancelacion' => __('Motivo de cancelación'),
        ]);
        $estados->cambiar($vuelo, $datos);

        return back()->with('exito', __('Estado del vuelo actualizado.'));
    }

    public function create(RutaVueloService $rutas): View
    {
        return view('admin.vuelos.create', [
            'opciones' => $rutas->opciones(),
        ]);
    }

    public function store(Request $request, RutaVueloService $rutas): RedirectResponse
    {
        $datos = $request->validate([
            'origen_ciudad_id' => 'required|integer|exists:ciudades,id',
            'destino_ciudad_id' => 'required|integer|different:origen_ciudad_id|exists:ciudades,id',
            'fecha_salida' => 'required|date|after_or_equal:now',
            'fecha_llegada' => 'nullable|date|after:fecha_salida',
            'avion_id' => 'nullable|integer|min:1',
            'precio' => 'required|numeric|min:0',
            'asientos_disponibles' => 'required|integer|min:0|max:'.Cabina::capacidad(),
            'terminal' => 'nullable|string|max:20',
            'tipo_tarifa' => 'nullable|string|max:50',
            'es_schengen' => 'nullable|boolean',
            'activo' => 'nullable|boolean',
        ]);

        $vuelo = new Vuelo();
        $vuelo->origen_ciudad_id = (int) $datos['origen_ciudad_id'];
        $vuelo->destino_ciudad_id = (int) $datos['destino_ciudad_id'];
        $vuelo->fecha_salida = $datos['fecha_salida'];
        $vuelo->precio = $datos['precio'];
        $vuelo->precio_base = $datos['precio'];
        $vuelo->asientos_disponibles = Cabina::capacidad();
        if (isset($datos['terminal'])) {
            $vuelo->terminal = $datos['terminal'];
        } else {
            $vuelo->terminal = null;
        }

        if (isset($datos['tipo_tarifa'])) {
            $vuelo->tipo_tarifa = $datos['tipo_tarifa'];
        } else {
            $vuelo->tipo_tarifa = null;
        }

        if (array_key_exists('es_schengen', $datos)) {
            $vuelo->es_schengen = (bool) $datos['es_schengen'];
        } else {
            $vuelo->es_schengen = false;
        }

        if (array_key_exists('activo', $datos)) {
            $vuelo->activo = (bool) $datos['activo'];
        } else {
            $vuelo->activo = true;
        }

        $vuelo->estado_id = EstadoVuelo::where('codigo', 'programado')->value('id');
        DB::transaction(function () use ($vuelo, $request, $rutas, $datos): void {
            $vuelo->aerolinea_id = DB::table('aerolineas')->where('codigo_iata', 'PT')->value('id');
            $rutas->vincular($vuelo);
            $rutas->programar($vuelo, $datos['fecha_llegada'] ?? null);
            $vuelo->save();
            app(AsignacionAvionService::class)->asignar($vuelo, $request->integer('avion_id') ?: null);
        });

        return $this->resultadoGuardado($vuelo, __('Vuelo creado correctamente.'));
    }

    private function resultadoGuardado(Vuelo $vuelo, string $mensaje): RedirectResponse
    {
        $respuesta = redirect()->route('admin.vuelos.index')->with('exito', $mensaje);
        $vuelo->refresh();
        if (! $vuelo->avion_id && ! $vuelo->hora_salida_real && ! $vuelo->cancelado()) {
            $respuesta->with('vuelo_pendiente', $vuelo->id);
        }

        return $respuesta;
    }

    public function edit(Vuelo $vuelo, RutaVueloService $rutas): View
    {
        return view('admin.vuelos.edit', [
            'vuelo' => $vuelo,
            'opciones' => $rutas->opciones($vuelo),
            'bloquearRuta' => $this->vueloTieneReservasConfirmadas($vuelo),
        ]);
    }

    public function update(Request $request, Vuelo $vuelo, RutaVueloService $rutas): RedirectResponse
    {
        $datos = $request->validate([
            'origen_ciudad_id' => 'required|integer|exists:ciudades,id',
            'destino_ciudad_id' => 'required|integer|different:origen_ciudad_id|exists:ciudades,id',
            'fecha_salida' => 'required|date|after_or_equal:now',
            'fecha_llegada' => 'nullable|date|after:fecha_salida',
            'avion_id' => 'nullable|integer|min:1',
            'precio' => 'required|numeric|min:0',
            'asientos_disponibles' => 'required|integer|min:0|max:'.Cabina::capacidad(),
            'terminal' => 'nullable|string|max:20',
            'tipo_tarifa' => 'nullable|string|max:50',
            'es_schengen' => 'nullable|boolean',
            'activo' => 'nullable|boolean',
        ]);

        $vuelo->origen_ciudad_id = (int) $datos['origen_ciudad_id'];
        $vuelo->destino_ciudad_id = (int) $datos['destino_ciudad_id'];
        $vuelo->fecha_salida = $datos['fecha_salida'];
        $vuelo->precio = $datos['precio'];
        $vuelo->precio_base = $datos['precio'];
        $vuelo->asientos_disponibles = (int) $datos['asientos_disponibles'];
        if (isset($datos['terminal'])) {
            $vuelo->terminal = $datos['terminal'];
        } else {
            $vuelo->terminal = null;
        }

        if (isset($datos['tipo_tarifa'])) {
            $vuelo->tipo_tarifa = $datos['tipo_tarifa'];
        } else {
            $vuelo->tipo_tarifa = null;
        }

        if (array_key_exists('es_schengen', $datos)) {
            $vuelo->es_schengen = (bool) $datos['es_schengen'];
        } else {
            $vuelo->es_schengen = false;
        }

        if (array_key_exists('activo', $datos)) {
            $vuelo->activo = (bool) $datos['activo'];
        } else {
            $vuelo->activo = false;
        }

        DB::transaction(function () use ($vuelo, $request, $rutas, $datos) {
            $actual = Vuelo::query()->lockForUpdate()->findOrFail($vuelo->id);
            $this->comprobarEditable($actual, $vuelo->fecha_salida->toDateTimeString());
            $vendidas = $actual->reservasIda()
                ->whereNotIn('estado', ['cancelada_usuario', 'cancelada_aerolinea'])
                ->sum('plazas_reservadas');
            if ($vuelo->asientos_disponibles + $vendidas > Cabina::capacidad()
                || $actual->asientos_disponibles !== $request->integer('plazas_originales', $vuelo->getOriginal('asientos_disponibles'))) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'asientos_disponibles' => __('Revisa las plazas disponibles y las reservas actuales del vuelo.'),
                ]);
            }
            $cambiaRuta = $vuelo->isDirty(['origen_ciudad_id', 'destino_ciudad_id']);
            if ($actual->ruta_id !== $vuelo->getOriginal('ruta_id')) {
                throw ValidationException::withMessages(['origen_ciudad_id' => __('La ruta ha cambiado. Recarga el vuelo antes de editarlo.')]);
            }
            if ($cambiaRuta && $this->vueloTieneReservasConfirmadas($actual)) {
                throw ValidationException::withMessages([
                    'origen_ciudad_id' => __('No se puede modificar origen o destino porque el vuelo tiene reservas confirmadas.'),
                ]);
            }
            $vuelo->aerolinea_id = $actual->aerolinea_id ?? DB::table('aerolineas')->where('codigo_iata', 'PT')->value('id');
            $rutas->vincular($vuelo);
            if ($cambiaRuta || $vuelo->isDirty('fecha_salida') || ! $vuelo->ruta?->duracion_estimada) {
                $rutas->programar($vuelo, $datos['fecha_llegada'] ?? null);
            }
            $reorganizar = $request->has('avion_id') || $cambiaRuta || $vuelo->isDirty(['fecha_salida', 'fecha_llegada']);
            $vuelo->save();
            if ($reorganizar) {
                app(AsignacionAvionService::class)->asignar($vuelo, $request->integer('avion_id') ?: null);
            }
        });

        return $this->resultadoGuardado($vuelo, __('Vuelo actualizado correctamente.'));
    }

    public function definirHorarios(Request $request, Vuelo $vuelo, RutaVueloService $rutas): RedirectResponse
    {
        $datos = $request->validate([
            'hora_salida_programada' => 'required|date|after_or_equal:now',
            'hora_llegada_programada' => 'nullable|date|after:hora_salida_programada',
        ]);

        DB::transaction(function () use ($vuelo, $datos, $rutas) {
            $actual = Vuelo::query()->lockForUpdate()->findOrFail($vuelo->id);
            $this->comprobarEditable($actual, $datos['hora_salida_programada']);
            $actual->fecha_salida = $datos['hora_salida_programada'];
            $rutas->programar($actual, $datos['hora_llegada_programada'] ?? null);
            $actual->save();
            if ($actual->aerolinea_id) {
                app(AsignacionAvionService::class)->reorganizar($actual->aerolinea_id);
            }
        });

        return redirect()
            ->route('admin.vuelos.index')
            ->with('exito', __('Horarios actualizados correctamente.'));
    }

    public function destroy(Vuelo $vuelo): RedirectResponse
    {
        DB::transaction(function () use ($vuelo) {
            $actual = Vuelo::query()->lockForUpdate()->findOrFail($vuelo->id);
            $this->comprobarEditable($actual);
            if ($this->vueloTieneReservasConfirmadas($actual)) {
                throw ValidationException::withMessages(['vuelo' => __('No se puede eliminar el vuelo porque tiene reservas confirmadas.')]);
            }
            $actual->delete();
            if ($actual->aerolinea_id) {
                app(AsignacionAvionService::class)->reorganizar($actual->aerolinea_id);
            }
        });

        return redirect()
            ->route('admin.vuelos.index')
            ->with('exito', __('Vuelo eliminado correctamente.'));
    }

    private function comprobarEditable(Vuelo $vuelo, ?string $salida = null): void
    {
        if ($salida && $vuelo->hora_salida_estimada?->lte($salida)) {
            throw ValidationException::withMessages([
                'fecha_salida' => __('La salida programada debe ser anterior a la estimada.'),
            ]);
        }

        if ($vuelo->hora_salida_real || $vuelo->motivo_cancelacion
            || in_array($vuelo->estado?->codigo, ['cancelado', 'aterrizado', 'en_vuelo'], true)) {
            throw ValidationException::withMessages(['vuelo' => __('El estado actual del vuelo no permite esta operación.')]);
        }
    }

    private function vueloTieneReservasConfirmadas(Vuelo $vuelo): bool
    {
        return Reserva::query()
            ->where('estado', 'confirmada')
            ->where(function ($query) use ($vuelo) {
                $query->where('vuelo_id', $vuelo->id)
                    ->orWhere('vuelo_vuelta_id', $vuelo->id);
            })
            ->exists();
    }
}
