@extends('cabecera')

@section('contenido')
@php
    $minFechaHora = now()->format('Y-m-d\\TH:i');
@endphp
<div class="row justify-content-center">
    <div class="col-12 col-lg-9 col-xl-8">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="fw-bold mb-0">{{ __('Editar vuelo #') }}{{ $vuelo->id }}</h2>
            <a href="{{ route('admin.vuelos.index') }}" class="btn btn-outline-secondary">{{ __('Volver') }}</a>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($bloquearRuta)
            <div class="alert alert-warning" role="alert">
                {{ __('Este vuelo tiene reservas confirmadas. No puedes modificar origen ni destino.') }}
            </div>
        @endif

        <div class="card shadow-sm border-0">
            <div class="card-body p-4">
                <form method="POST" action="{{ route('admin.vuelos.update', $vuelo) }}" class="row g-3">
                    @csrf
                    @method('PUT')

                    @include('admin.vuelos.trayecto')
                    @include('admin.vuelos.selector-avion')

                    <div class="col-12 col-md-6">
                        <label class="form-label" for="precio">{{ __('Precio') }}</label>
                        <input type="number" min="0" step="0.01" class="form-control" id="precio" name="precio"
                            value="{{ old('precio', $vuelo->precio) }}" required>
                    </div>

                    <div class="col-12 col-md-6">
                        <input type="hidden" name="plazas_originales" value="{{ $vuelo->asientos_disponibles }}">
                        <label class="form-label" for="asientos_disponibles">{{ __('Asientos disponibles') }}</label>
                        <input type="number" min="0" max="{{ \App\Support\Cabina::capacidad() }}" step="1" class="form-control" id="asientos_disponibles"
                            name="asientos_disponibles" value="{{ old('asientos_disponibles', $vuelo->asientos_disponibles) }}" required>
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label" for="terminal">Terminal</label>
                        <input type="text" class="form-control" id="terminal" name="terminal"
                            value="{{ old('terminal', $vuelo->terminal) }}" maxlength="20">
                    </div>

                    <div class="col-12 col-md-6">
                        <label class="form-label" for="tipo_tarifa">{{ __('Tipo tarifa') }}</label>
                        <input type="text" class="form-control" id="tipo_tarifa" name="tipo_tarifa"
                            value="{{ old('tipo_tarifa', $vuelo->tipo_tarifa) }}" maxlength="50">
                    </div>

                    <div class="col-12 col-md-6">
                        <div class="form-check mt-md-4 pt-md-2">
                            <input class="form-check-input" type="checkbox" id="es_schengen" name="es_schengen" value="1"
                                @checked(old('es_schengen', $vuelo->es_schengen))>
                            <label class="form-check-label" for="es_schengen">{{ __('Vuelo Schengen') }}</label>
                        </div>
                    </div>

                    <div class="col-12 col-md-6">
                        <div class="form-check mt-md-4 pt-md-2">
                            <input type="hidden" name="activo" value="0">
                            <input class="form-check-input" type="checkbox" id="activo" name="activo" value="1"
                                @checked(old('activo', $vuelo->activo))>
                            <label class="form-check-label" for="activo">{{ __('Habilitar venta de billetes') }}</label>
                        </div>
                    </div>

                    <div class="col-12 d-flex justify-content-end gap-2 mt-3">
                        <a href="{{ route('admin.vuelos.index') }}" class="btn btn-light">{{ __('Cancelar') }}</a>
                        <button type="submit" class="btn btn-primary">{{ __('Actualizar vuelo') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
