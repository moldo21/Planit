@extends('cabecera')
@section('contenido')
<div class="mx-auto col-12 col-xl-11">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <h2 class="fw-bold mb-0">{{ __('Flota') }}</h2>
        <a class="btn btn-outline-primary" href="{{ route('admin.vuelos.index') }}">{{ __('Gestión de vuelos') }}</a>
    </div>
    <div class="row gx-0 gy-3 mb-4">
        @foreach ($estados as $clave => $nombre)
            <div class="col-12 col-sm-4 px-sm-1">
                <a @if(request('estado') === $clave) aria-current="true" @endif class="card border-0 shadow-sm text-decoration-none" href="{{ route('admin.flota.index', ['estado' => $clave]) }}">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <span>{{ __($nombre) }}</span><strong class="fs-4">{{ $totales[$clave] ?? 0 }}</strong>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
    <form method="GET" class="row g-3 mx-0 align-items-end mb-4">
        <div class="col-12 col-md-5">
            <label class="form-label" for="buscar">{{ __('Matrícula o modelo') }}</label>
            <input class="form-control" id="buscar" type="search" name="buscar" value="{{ request()->string('buscar') }}" placeholder="EC-AAA · Airbus A320">
        </div>
        <div class="col-12 col-md-4">
            <label for="estado" class="form-label">{{ __('Estado') }}</label>
            <select class="form-select" name="estado" id="estado">
                <option value="">{{ __('Todos') }}</option>
                @foreach ($estados as $clave => $nombre)
                    <option value="{{ $clave }}" @selected(request('estado') === $clave)>{{ __($nombre) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-3 d-flex gap-2"><button class="btn btn-primary">{{ __('Filtrar') }}</button><a class="btn btn-outline-secondary" href="{{ route('admin.flota.index') }}">{{ __('Limpiar') }}</a></div>
    </form>
    <div class="card shadow-sm border-0 mb-3">
        @forelse ($aviones as $avion)
            <div class="row mx-0 g-2 align-items-center p-3 {{ $loop->last ? '' : 'border-bottom' }}">
                <div class="col-6 col-lg-3"><a class="fw-semibold" href="{{ route('admin.flota.show', $avion) }}">{{ $avion->matricula }}</a><div class="text-muted small">{{ $avion->tipoAvion?->modelo ?? '—' }}</div></div>
                <div class="col-6 col-lg-3 text-end text-lg-start">@include('admin.flota.estado')</div>
                <div class="col-6 col-lg-2"><small class="text-muted d-block">{{ __('Capacidad') }}</small>{{ $avion->tipoAvion?->capacidad_pasajeros ?? '—' }}</div>
                <div class="col-6 col-lg-2 text-end text-lg-start"><small class="text-muted d-block">{{ __('Horas de vuelo') }}</small>{{ $avion->horas_vuelo }}</div>
                <div class="col-12 col-lg-2 text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.flota.show', $avion) }}">{{ __('Ver detalles') }} <i class="bi bi-arrow-right"></i></a></div>
            </div>
        @empty
            <p class="p-4 mb-0">{{ __('No hay aviones que coincidan con los filtros.') }}</p>
        @endforelse
    </div>
    {{ $aviones->onEachSide(1)->links('pagination::bootstrap-5') }}
</div>
@endsection
