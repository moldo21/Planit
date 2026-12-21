@extends('cabecera')
@section('contenido')
<div class="mx-auto col-12 col-xl-11">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <h2 class="fw-bold mb-0">{{ __('Rutas') }} <span class="fs-5 text-muted">({{ $rutas->total() }})</span></h2>
        <a class="btn btn-outline-primary" href="{{ route('admin.vuelos.index') }}">{{ __('Gestión de vuelos') }}</a>
    </div>
    @if(session('success'))
        <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif
    @if($puedeGestionar)
        <details class="card shadow-sm border-0 p-3 mb-3" @if($errors->any()) open @endif>
            <summary class="fw-semibold text-primary">{{ __('Nueva ruta directa') }}</summary>
            <p class="form-text mt-2 mb-0">{{ __('Se crea un solo sentido. La distancia y la duración se calculan automáticamente.') }}</p>
            <form method="POST" action="{{ route('admin.rutas.store') }}" class="row g-3 align-items-end mt-0">
                @csrf
                @foreach(['aeropuerto_origen_id' => __('Origen'), 'aeropuerto_destino_id' => __('Destino')] as $campo => $titulo)
                    <div class="col-12 col-md-6 col-lg-5">
                        <label class="form-label" for="{{ $campo }}">{{ $titulo }}</label>
                        <select class="form-select" id="{{ $campo }}" name="{{ $campo }}" required>
                            <option value="">{{ __('Selecciona un aeropuerto') }}</option>
                            @foreach($aeropuertos as $aeropuerto)
                                <option value="{{ $aeropuerto->id }}" @selected(old($campo) == $aeropuerto->id)>
                                    {{ \App\Support\CityName::label($aeropuerto->ciudad) }} ({{ $aeropuerto->codigo_iata }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <div class="col-12 col-lg-2"><button class="btn btn-primary w-100">{{ __('Crear ruta') }}</button></div>
            </form>
        </details>
        <p class="small text-muted">{{ __('Desactivar una ruta impide programar nuevos vuelos. Los vuelos y reservas existentes se conservan.') }}</p>
    @endif
    @if(request()->integer('ruta_id') > 0)
        <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
            <strong>{{ __('Ruta #:id', ['id' => request()->integer('ruta_id')]) }}</strong>
            <a href="{{ route('admin.rutas.index') }}">{{ __('Ver todas las rutas') }}</a>
        </div>
    @endif
    <form method="GET" action="{{ route('admin.rutas.index') }}" class="row g-3 align-items-end mx-0 mb-4">
        @foreach(['origen' => __('Origen'), 'destino' => __('Destino')] as $campo => $titulo)
            <div class="col-12 col-sm-6 col-lg-3">
                <label class="form-label" for="{{ $campo }}">{{ $titulo }}</label>
                <input class="form-control" type="search" id="{{ $campo }}" name="{{ $campo }}" value="{{ request()->string($campo) }}" placeholder="{{ __('Ciudad o código IATA') }}">
            </div>
        @endforeach
        <div class="col-12 col-sm-6 col-lg-3">
            <label for="estado" class="form-label">{{ __('Estado') }}</label>
            <select class="form-select" id="estado" name="estado">
                <option value="">{{ __('Todos') }}</option>
                <option value="1" @selected(request('estado') === '1')>{{ __('Activa') }}</option>
                <option value="0" @selected(request('estado') === '0')>{{ __('Inactiva') }}</option>
            </select>
        </div>
        <div class="col-12 col-sm-6 col-lg-3 d-flex flex-wrap gap-2">
            <button class="btn btn-primary">{{ __('Filtrar') }}</button>
            <a class="btn btn-outline-secondary" href="{{ route('admin.rutas.index') }}">{{ __('Limpiar') }}</a>
        </div>
    </form>
    <div class="card shadow-sm border-0 mb-3">
        @forelse($rutas as $ruta)
            <article class="row mx-0 g-2 align-items-center p-3 {{ $loop->last ? '' : 'border-bottom' }}">
                <div class="col-12 col-lg-4">
                    <h3 class="fs-6 fw-bold mb-1">{{ $ruta->aeropuertoOrigen->codigo_iata }} → {{ $ruta->aeropuertoDestino->codigo_iata }}</h3>
                    {{ \App\Support\CityName::label($ruta->aeropuertoOrigen->ciudad) }} → {{ \App\Support\CityName::label($ruta->aeropuertoDestino->ciudad) }}
                </div>
                <div class="col-6 col-lg-2"><small class="d-block text-muted">{{ __('Distancia') }}</small>{{ $ruta->distancia_km !== null ? round($ruta->distancia_km).' km' : '—' }}</div>
                <div class="col-6 col-lg-2"><small class="d-block text-muted">{{ __('Duración estimada') }}</small>{{ $ruta->duracion_estimada ? intdiv($ruta->duracion_estimada, 60).' h '.($ruta->duracion_estimada % 60).' min' : '—' }}</div>
                <div class="col-6 col-lg-2"><small class="d-block text-muted">{{ __('Vuelos asociados') }}</small>{{ $ruta->vuelos_count }}</div>
                <div class="col-6 col-lg-2 text-end">
                    <span class="badge {{ $ruta->estado ? 'bg-success' : 'bg-secondary' }}">{{ $ruta->estado ? __('Activa') : __('Inactiva') }}</span>
                    @if($puedeGestionar)
                        <form method="POST" action="{{ route('admin.rutas.estado', $ruta) }}" class="mt-2">
                            @csrf
                            @method('PATCH')
                            <button name="estado" value="{{ $ruta->estado ? 0 : 1 }}" class="btn btn-sm btn-outline-primary">
                                {{ $ruta->estado ? __('Desactivar') : __('Activar') }}
                                <span class="visually-hidden">{{ $ruta->aeropuertoOrigen->codigo_iata }} → {{ $ruta->aeropuertoDestino->codigo_iata }}</span>
                            </button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <p class="p-4 mb-0">{{ __('No hay rutas que coincidan con los filtros.') }}</p>
        @endforelse
    </div>
    {{ $rutas->onEachSide(1)->links('pagination::bootstrap-5') }}
</div>
@endsection
