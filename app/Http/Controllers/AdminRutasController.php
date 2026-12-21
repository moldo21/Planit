<?php

namespace App\Http\Controllers;

use App\Models\Aeropuerto;
use App\Models\Ruta;
use App\Services\CalculoRutaService;
use App\Support\CityName;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class AdminRutasController extends Controller
{
    public function index(Request $request): View
    {
        $puedeGestionar = strtolower(trim($request->user()->rol?->nombre ?? '')) === 'superadmin';
        $aeropuertos = $puedeGestionar
            ? Aeropuerto::query()->whereNotNull('ciudad_id')->orderBy('ciudad')->get()
            : collect();

        $consulta = Ruta::query()
            ->with(['aeropuertoOrigen', 'aeropuertoDestino'])
            ->withCount('vuelos');

        if ($request->integer('ruta_id') > 0) {
            $consulta->whereKey($request->integer('ruta_id'));
        }

        foreach (['origen' => 'aeropuertoOrigen', 'destino' => 'aeropuertoDestino'] as $campo => $relacion) {
            $texto = trim((string) $request->string($campo));
            if ($texto !== '') {
                $consulta->whereHas($relacion, function ($query) use ($texto) {
                    $query->where('ciudad', 'like', "%{$texto}%")
                        ->orWhere('codigo_iata', 'like', "%{$texto}%")
                        ->orWhereIn('ciudad', CityName::matching($texto));
                });
            }
        }

        if (in_array($request->input('estado'), ['0', '1'], true)) {
            $consulta->where('estado', $request->boolean('estado'));
        }

        $rutas = $consulta->orderByDesc('id')->paginate(15)->withQueryString();

        return view('admin.rutas.index', compact('rutas', 'aeropuertos', 'puedeGestionar'));
    }

    public function store(Request $request, CalculoRutaService $calculo): RedirectResponse
    {
        $datos = $request->validate([
            'aeropuerto_origen_id' => ['required', 'integer', 'exists:aeropuertos,id'],
            'aeropuerto_destino_id' => ['required', 'integer', 'exists:aeropuertos,id'],
        ], ['*' => __('Selecciona dos aeropuertos válidos.')]);

        $origen = Aeropuerto::findOrFail($datos['aeropuerto_origen_id']);
        $destino = Aeropuerto::findOrFail($datos['aeropuerto_destino_id']);
        if (! $origen->ciudad_id || ! $destino->ciudad_id || $origen->ciudad_id === $destino->ciudad_id) {
            throw ValidationException::withMessages(['aeropuerto_destino_id' => __('Elige dos ciudades distintas.')]);
        }

        try {
            $medidas = $calculo->calcular((string) $origen->codigo_iata, (string) $destino->codigo_iata);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['aeropuerto_destino_id' => __('Faltan coordenadas para calcular esta ruta.')]);
        }

        $aerolinea = DB::table('aerolineas')->where('codigo_iata', 'PT')->value('id');
        if (! $aerolinea) {
            throw ValidationException::withMessages(['aerolinea' => __('No se encontró la aerolínea Planit.')]);
        }

        $ruta = Ruta::query()->firstOrCreate($datos, [
            ...$medidas,
            'aerolinea_id' => $aerolinea,
            'estado' => true,
        ]);
        if (! $ruta->wasRecentlyCreated) {
            throw ValidationException::withMessages(['aeropuerto_destino_id' => __('Esta ruta ya existe. Revisa su estado en el listado.')]);
        }

        return to_route('admin.rutas.index')->with('success', __('Ruta creada.'));
    }

    public function update(Request $request, Ruta $ruta): RedirectResponse
    {
        $request->validate(['estado' => ['required', 'boolean']], ['*' => __('Estado de ruta no válido.')]);
        $activa = $request->boolean('estado');
        $ruta->update(['estado' => $activa]);

        return back()->with('success', $activa ? __('Ruta activada.') : __('Ruta desactivada.'));
    }
}
