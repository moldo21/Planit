<?php

namespace App\Http\Controllers;

use App\Http\Requests\PasajeroFrecuenteRequest;
use App\Services\PasajeroFrecuenteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PasajerosFrecuentesController extends Controller
{
    public function __construct(private PasajeroFrecuenteService $frecuentes) {}

    public function index(Request $request): View
    {
        $filtro_nombre = (string) $request->string('nombre');
        $filtro_pais = (string) $request->string('pais');
        $filtro_favorito = (string) $request->string('favorito');
        $filtro_tipo = (string) $request->string('tipo_pasajero');
        $orden = (string) $request->string('orden', 'nombre_asc');

        $pasajeros = $request->user()->pasajerosFrecuentes()
            ->filtrar($filtro_nombre, $filtro_pais, $filtro_favorito)
            ->ordenar($orden)->get();
        if ($filtro_tipo !== '') {
            $pasajeros = $pasajeros->where('tipo_pasajero', $filtro_tipo)->values();
        }
        $paises = $this->obtenerPaises();

        return view('pasajeros-frecuentes.index', compact('pasajeros', 'paises', 'filtro_nombre', 'filtro_pais', 'filtro_favorito', 'filtro_tipo', 'orden'));
    }

    public function create(): View
    {
        return view('pasajeros-frecuentes.create', ['paises' => $this->obtenerPaises()]);
    }

    public function store(PasajeroFrecuenteRequest $request): RedirectResponse
    {
        $this->frecuentes->crear($request->user(), $request->validated());

        return to_route('pasajeros-frecuentes.index')->with('exito', __('Pasajero frecuente creado correctamente.'));
    }

    public function show(Request $request, string $id): View
    {
        $pasajero = $request->user()->pasajerosFrecuentes()->findOrFail($id);
        $historial = $pasajero->historial()->where('user_id', $request->user()->id)->with('usuario:id,nombre')->get();

        return view('pasajeros-frecuentes.show', compact('pasajero', 'historial'));
    }

    public function edit(Request $request, string $id): View
    {
        $pasajero = $request->user()->pasajerosFrecuentes()->findOrFail($id);
        $paises = $this->obtenerPaises();

        return view('pasajeros-frecuentes.edit', compact('pasajero', 'paises'));
    }

    public function update(PasajeroFrecuenteRequest $request): RedirectResponse
    {
        $this->frecuentes->actualizar($request->pasajero, $request->validated());

        return to_route('pasajeros-frecuentes.index')->with('exito', __('Pasajero actualizado correctamente.'));
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $this->frecuentes->eliminar($request->user()->pasajerosFrecuentes()->findOrFail($id));

        return to_route('pasajeros-frecuentes.index')->with('exito', __('Pasajero eliminado correctamente.'));
    }

    public function toggleFavorito(Request $request, string $id): RedirectResponse
    {
        $favorito = $this->frecuentes->alternarFavorito($request->user(), $id);

        return back()->with('exito', $favorito ? __('Pasajero marcado como favorito.') : __('Pasajero desmarcado como favorito.'));
    }

    private function obtenerPaises(): array
    {
        $paises = [
            'España', 'Italia', 'Francia', 'Alemania', 'Portugal', 'Bélgica',
            'Países Bajos', 'Suiza', 'Austria', 'Suecia', 'Noruega', 'Dinamarca',
            'Finlandia', 'Polonia', 'República Checa', 'Eslovaquia', 'Hungría',
            'Rumania', 'Bulgaria', 'Grecia', 'Reino Unido', 'Irlanda', 'Canadá',
            'Estados Unidos', 'México', 'Brasil', 'Argentina', 'Chile', 'Colombia',
            'Perú', 'Japón', 'China', 'India', 'Tailandia',
        ];

        if (app()->isLocale('en')) {
            usort($paises, fn (string $a, string $b) => strcasecmp(\App\Support\CountryName::label($a), \App\Support\CountryName::label($b)));
        }

        return $paises;
    }
}
