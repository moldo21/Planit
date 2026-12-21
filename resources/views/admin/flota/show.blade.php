@extends('cabecera')
@section('contenido')
<div class="mx-auto col-12 col-xl-10">
    <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
        <h2 class="fw-bold mb-0">{{ $avion->matricula }}</h2>
        @include('admin.flota.estado')
        <a class="btn btn-outline-secondary ms-auto" href="{{ route('admin.flota.index') }}">{{ __('Volver a la flota') }}</a>
    </div>
    @if (session('exito'))
        <div class="alert alert-success" role="status">{{ session('exito') }}</div>
    @endif
    @if (session('pendientes'))
        <div class="alert alert-warning" role="alert">{{ __('Vuelos pendientes de avión: :total', ['total' => session('pendientes')]) }} <a href="{{ route('admin.vuelos.index', ['sin_avion' => 1]) }}">{{ __('Revisar vuelos') }}</a></div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif
    <section class="card shadow-sm border-0 p-4 mb-4">
        <h4>{{ $avion->tipoAvion?->modelo ?? '—' }}</h4>
        <dl class="row g-3 mb-0">
            @foreach (['Año de fabricación' => $avion->año_fabricacion, 'Horas de vuelo' => $avion->horas_vuelo, 'Capacidad' => $avion->tipoAvion?->capacidad_pasajeros] as $etiqueta => $valor)
                <div class="col-6 col-md-3"><dt class="text-muted small">{{ __($etiqueta) }}</dt><dd>{{ $valor ?? '—' }}</dd></div>
            @endforeach
            <div class="col-6 col-md-3"><dt class="text-muted small">{{ __('Última ubicación') }}</dt><dd>
                @if (! $ultimo) {{ __('Sin registros') }}
                @elseif ($ultimo->hora_llegada_real) {{ \App\Support\CityName::label($ultimo->destino) }}
                @else <a href="{{ route('admin.vuelos.operaciones', $ultimo) }}">{{ __('En vuelo hacia :destino', ['destino' => \App\Support\CityName::label($ultimo->destino)]) }}</a>
                @endif
            </dd></div>
        </dl>
        @if (strtolower(trim(auth()->user()->rol?->nombre ?? '')) === 'superadmin')
            <form method="POST" action="{{ route('admin.flota.estado', $avion) }}" class="border-top pt-3 mt-2">
                @csrf
                @method('PATCH')
                @if ($ultimo && ! $ultimo->hora_llegada_real)
                    <p class="form-text mb-0">{{ __('Espera al aterrizaje antes de retirar este avión.') }}</p>
                @else
                <label class="form-label" for="estado">{{ __('Estado del avión') }}</label>
                <div class="d-flex flex-wrap gap-2">
                    <select id="estado" name="estado" class="form-select w-auto">
                        @foreach ($estados as $clave => $nombre)
                            <option value="{{ $clave }}" @selected($avion->estado === $clave)>{{ __($nombre) }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-primary">{{ __('Actualizar estado') }}</button>
                </div>
                <div class="form-text">{{ __('Al retirar el avión, se buscará un sustituto para cada vuelo pendiente.') }}</div>
                @endif
            </form>
        @endif
    </section>
    @foreach (['Próximos vuelos' => $proximos, 'Historial de vuelos' => $historial] as $titulo => $lista)
        <section class="card shadow-sm border-0 p-3 p-md-4 mb-4">
            <h5 class="fw-semibold mb-3">{{ __($titulo) }} · {{ $lista->total() }}</h5>
            @forelse ($lista as $vuelo)
                <div class="row g-2 py-3 border-top align-items-center">
                    <div class="col-12 col-md-5"><a class="fw-semibold" href="{{ route('admin.vuelos.operaciones', $vuelo) }}">{{ $vuelo->numero_vuelo ?? $vuelo->codigo ?? '#'.$vuelo->id }}</a> · {{ \App\Support\CityName::label($vuelo->origen) }} → {{ \App\Support\CityName::label($vuelo->destino) }}</div>
                    <div class="col-6 col-md-3"><small class="d-block text-muted">{{ __('Salida') }}</small>{{ ($vuelo->hora_salida_real ?? $vuelo->salidaPrevista())?->format('d/m/Y H:i') }}</div>
                    <div class="col-6 col-md-4"><small class="d-block text-muted">{{ __('Llegada') }}</small>{{ ($vuelo->hora_llegada_real ?? $vuelo->llegadaPrevista())?->format('d/m/Y H:i') ?? '—' }}</div>
                </div>
            @empty
                <p class="text-muted mb-0">{{ __('Sin registros') }}</p>
            @endforelse
            {{ $lista->onEachSide(1)->links('pagination::bootstrap-5') }}
        </section>
    @endforeach
</div>
@endsection
