@extends('cabecera')

@section('contenido')
@php
    $minFechaHora = now()->format('Y-m-d\\TH:i');
@endphp
<div class="row justify-content-center">
    <div class="col-12 col-xl-11">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <h2 class="fw-bold mb-1">{{ __('Gestión de vuelos') }}</h2>
                <p class="text-muted mb-0">{{ __('Consulta los horarios y gestiona el estado de cada vuelo.') }}</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-primary" href="{{ route('admin.rutas.index') }}">
                    <i class="bi bi-signpost-split me-1" aria-hidden="true"></i>{{ __('Rutas') }}
                </a>
                <a class="btn btn-outline-primary" href="{{ route('admin.flota.index') }}">{{ __('Flota') }}</a>
                <a href="{{ route('admin.vuelos.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg me-1"></i>{{ __('Crear vuelo') }}
                </a>
            </div>
        </div>

        <div class="card mb-4 shadow-sm border-0">
            <div class="card-body">
                <form method="GET" action="{{ route('admin.vuelos.index') }}" class="row g-3 align-items-end">
                    <div class="col-12 col-md-3">
                        <label for="origen" class="form-label">{{ __('Buscar por origen') }}</label>
                        <input type="search" id="origen" name="origen" class="form-control"
                            value="@if(isset($filtroOrigen)){{ $filtroOrigen }}@endif" placeholder="{{ __('Ej: Barcelona') }}">
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="destino" class="form-label">{{ __('Buscar por destino') }}</label>
                        <input type="search" id="destino" name="destino" class="form-control"
                            value="@if(isset($filtroDestino)){{ $filtroDestino }}@endif" placeholder="{{ __('Ej: Madrid') }}">
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="estado" class="form-label">{{ __('Estado') }}</label>
                        <select id="estado" name="estado" class="form-select">
                            <option value="">{{ __('Todos') }}</option>
                            @foreach ($codigos as $codigo)
                                <option value="{{ $codigo }}" @selected($codigo === $filtroEstado)>{{ \App\Support\Formato::estado($codigo) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-3 d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary">{{ __('Filtrar') }}</button>
                        <a href="{{ route('admin.vuelos.index') }}" class="btn btn-outline-secondary">{{ __('Limpiar') }}</a>
                    </div>
                    <div class="col-12">
                        <input class="form-check-input" type="checkbox" name="sin_avion" value="1" id="sin_avion" @checked(request()->boolean('sin_avion'))>
                        <label class="form-check-label ms-1" for="sin_avion">{{ __('Solo vuelos pendientes de avión') }}</label>
                    </div>
                </form>
            </div>
        </div>

        @if (session('exito'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('exito') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if (session('vuelo_pendiente'))
            <div class="alert alert-warning" role="alert">
                {{ __('El vuelo se ha guardado sin avión asignado.') }}
                <a class="alert-link" href="{{ route('admin.vuelos.edit', session('vuelo_pendiente')) }}">{{ __('Revisar vuelo') }}</a>
            </div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($vuelos->isEmpty())
            <div class="alert alert-info">{{ __('No hay vuelos registrados.') }}</div>
        @else
            <div class="d-grid gap-3">
                @foreach($vuelos as $vuelo)
                    @include('admin.vuelos.ficha')
                @endforeach
            </div>

            @foreach ($vuelos as $vuelo)
                @continue(in_array($vuelo->estado_visible, ['en_vuelo', 'aterrizado', 'cancelado'], true))
                <div class="modal fade" id="horariosModal{{ $vuelo->id }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">{{ __('Definir horarios - Vuelo #') }}{{ $vuelo->id }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <form method="POST" action="{{ route('admin.vuelos.horarios', $vuelo) }}">
                                @csrf
                                @method('PATCH')
                                <div class="modal-body">
                                    @php
                                        if ($vuelo->hora_salida_programada) {
                                            $valSalida = optional($vuelo->hora_salida_programada)->format('Y-m-d\TH:i');
                                        } else {
                                            $valSalida = optional($vuelo->fecha_salida)->format('Y-m-d\TH:i');
                                        }
                                        if ($vuelo->hora_llegada_programada) {
                                            $valLlegada = optional($vuelo->hora_llegada_programada)->format('Y-m-d\TH:i');
                                        } else {
                                            $valLlegada = optional($vuelo->fecha_llegada)->format('Y-m-d\TH:i');
                                        }
                                    @endphp
                                    <div class="mb-3">
                                        <label class="form-label">{{ __('Salida programada') }}</label>
                                        <input type="datetime-local" name="hora_salida_programada" class="form-control"
                                            value="{{ $valSalida }}" min="{{ $minFechaHora }}" required>
                                    </div>
                                    <div>
                                        <label class="form-label">{{ __('Llegada programada') }}</label>
                                        <input type="datetime-local" name="hora_llegada_programada" class="form-control"
                                            data-minutos="{{ $vuelo->ruta?->duracion_estimada }}" @readonly($vuelo->ruta?->duracion_estimada)
                                            value="{{ $valLlegada }}" min="{{ $minFechaHora }}" required>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancelar') }}</button>
                                    <button type="submit" class="btn btn-primary">{{ __('Guardar horarios') }}</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            @endforeach

            <div class="d-flex justify-content-center mt-3">
                {{ $vuelos->onEachSide(1)->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('js/admin-trayecto.js') }}" defer></script>
@endpush
