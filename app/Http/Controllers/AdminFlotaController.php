<?php

namespace App\Http\Controllers;

use App\Models\Avion;
use App\Models\Vuelo;
use App\Services\AsignacionAvionService;
use App\Services\RutaVueloService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminFlotaController extends Controller
{
    private const ESTADOS = ['activo' => 'Activo', 'mantenimiento' => 'En mantenimiento', 'fuera_de_servicio' => 'Fuera de servicio'];

    public function index(Request $request): View
    {
        $buscar = $request->string('buscar')->trim()->toString();
        $estado = $request->string('estado')->toString();
        $aviones = Avion::with('tipoAvion')
            ->when($buscar !== '', fn ($query) => $query->where(fn ($filtro) => $filtro
                ->where('matricula', 'like', "%{$buscar}%")
                ->orWhereHas('tipoAvion', fn ($tipo) => $tipo->where('modelo', 'like', "%{$buscar}%"))))
            ->when(isset(self::ESTADOS[$estado]), fn ($query) => $query->where('estado', $estado))
            ->orderBy('matricula')->paginate(15)->withQueryString();

        return view('admin.flota.index', [
            'aviones' => $aviones, 'estados' => self::ESTADOS,
            'totales' => Avion::selectRaw('estado, COUNT(*) AS total')->groupBy('estado')->pluck('total', 'estado'),
        ]);
    }

    public function show(Avion $avion): View
    {
        $avion->load('tipoAvion');
        $vuelos = $avion->vuelos()->with('estado')->whereNull('motivo_cancelacion')
            ->whereDoesntHave('estado', fn ($query) => $query->where('codigo', 'cancelado'));
        $ultimo = (clone $vuelos)->whereNotNull('hora_salida_real')->latest('hora_salida_real')->first();

        return view('admin.flota.show', [
            'avion' => $avion, 'estados' => self::ESTADOS, 'ultimo' => $ultimo,
            'proximos' => (clone $vuelos)->whereNull('hora_salida_real')->orderByRaw(Vuelo::SALIDA_PREVISTA_SQL)
                ->paginate(8, ['*'], 'proximos')->withQueryString(),
            'historial' => (clone $vuelos)->whereNotNull('hora_llegada_real')->latest('hora_llegada_real')
                ->paginate(8, ['*'], 'historial')->withQueryString(),
        ]);
    }

    public function estado(Request $request, Avion $avion, AsignacionAvionService $asignacion): RedirectResponse
    {
        $estado = $request->validate(['estado' => ['required', Rule::in(array_keys(self::ESTADOS))]])['estado'];
        $pendientes = DB::transaction(function () use ($avion, $estado, $asignacion): int {
            DB::table('aerolineas')->where('id', $avion->aerolinea_id)->lockForUpdate()->first();
            $actual = Avion::lockForUpdate()->findOrFail($avion->id);
            if ($estado !== 'activo' && $actual->vuelos()->whereNotNull('hora_salida_real')->whereNull('hora_llegada_real')->lockForUpdate()->first()) {
                throw ValidationException::withMessages(['estado' => __('Espera al aterrizaje antes de retirar este avión.')]);
            }
            $actual->update(['estado' => $estado]);

            return $actual->aerolinea_id ? $asignacion->reorganizar($actual->aerolinea_id) : 0;
        }, 3);

        return back()->with('exito', __('Estado del avión actualizado.'))->with('pendientes', $pendientes);
    }

    public function disponibles(Request $request, AsignacionAvionService $asignacion, RutaVueloService $rutas): JsonResponse
    {
        $datos = $request->validate([
            'vuelo_id' => 'nullable|integer|exists:vuelos,id',
            'origen_ciudad_id' => 'required|integer|exists:ciudades,id',
            'destino_ciudad_id' => 'required|integer|different:origen_ciudad_id|exists:ciudades,id',
            'fecha_salida' => 'required|date', 'fecha_llegada' => 'nullable|date|after:fecha_salida',
        ]);
        $vuelo = isset($datos['vuelo_id']) ? Vuelo::findOrFail($datos['vuelo_id']) : new Vuelo();
        $vuelo->aerolinea_id ??= DB::table('aerolineas')->where('codigo_iata', 'PT')->value('id');
        $vuelo->fill(collect($datos)->except(['vuelo_id', 'fecha_llegada'])->all());
        $rutas->vincular($vuelo);
        if (! $vuelo->exists || $vuelo->isDirty(['origen_ciudad_id', 'destino_ciudad_id', 'fecha_salida']) || ! $vuelo->ruta?->duracion_estimada) {
            $rutas->programar($vuelo, $datos['fecha_llegada'] ?? null);
        }

        return response()->json($asignacion->compatibles($vuelo)->map(fn ($avion) => [
            'id' => $avion->id, 'nombre' => $avion->matricula.' · '.$avion->tipoAvion->modelo,
        ])->values());
    }
}
