@extends('cabecera')

@push('styles')
    <link href="{{ asset('css/estado-vuelos.css') }}" rel="stylesheet">
@endpush

@section('contenido')
    @php
        if (!empty($vuelo->numero_vuelo)) {
            $codigoCabecera = $vuelo->numero_vuelo;
        } elseif (!empty($vuelo->codigo)) {
            $codigoCabecera = $vuelo->codigo;
        } else {
            $codigoCabecera = __('Sin código');
        }

        if (!empty($vuelo->avion_matricula)) {
            $matriculaVisual = $vuelo->avion_matricula;
        } else {
            $matriculaVisual = __('No asignada');
        }

        if (isset($vuelo->tripulacion_cantidad)) {
            $tripulacionVisual = $vuelo->tripulacion_cantidad;
        } else {
            $tripulacionVisual = __('Sin datos');
        }

        if (isset($vuelo->pasajeros_confirmados)) {
            $pasajerosConfirmadosVisual = $vuelo->pasajeros_confirmados;
        } else {
            $pasajerosConfirmadosVisual = __('Sin datos');
        }

        if (isset($vuelo->terminal_salida)) {
            $terminalSalidaVisual = $vuelo->terminal_salida;
        } else {
            $terminalSalidaVisual = __('Sin asignar');
        }

        if (isset($vuelo->terminal_llegada)) {
            $terminalLlegadaVisual = $vuelo->terminal_llegada;
        } else {
            $terminalLlegadaVisual = __('Sin asignar');
        }
    @endphp

    <div class="flight-detail-shell">

    <div class="detail-card">
        <div class="detail-header">
            <div>
                <p class="text-uppercase text-muted mb-2">{{ __('Detalle de vuelo') }}</p>
                <h1 class="header-title">{{ $codigoCabecera }}</h1>
                <p class="text-muted">{{ $vuelo->ruta->aeropuertoOrigen->codigo_iata }} - {{ $vuelo->ruta->aeropuertoDestino->codigo_iata }} | {{ \Carbon\Carbon::parse($vuelo->fecha_salida)->format('d/m/Y') }}</p>
            </div>
            <x-estado-vuelo :codigo="$vuelo->estado_visible" />
        </div>

        <x-motivo-vuelo :vuelo="$vuelo" />
        <div class="flight-data">
            <div class="flight-section">
                <h3>{{ __('Aerolínea y avión') }}</h3>
                <p><strong>{{ __('Aerolínea:') }}</strong> {{ $vuelo->aerolinea->nombre }}</p>
                <p><strong>{{ __('Matricula:') }}</strong> {{ $matriculaVisual }}</p>
                <p><strong>{{ __('Tripulación:') }}</strong> {{ $tripulacionVisual }}</p>
            </div>

            <div class="flight-section">
                <h3>{{ __('Información temporal') }}</h3>
                <p><strong>{{ __('Salida:') }}</strong> <x-hora-vuelo :vuelo="$vuelo" tramo="salida" /></p>
                <p><strong>{{ __('Llegada:') }}</strong> <x-hora-vuelo :vuelo="$vuelo" tramo="llegada" /></p>
                @if ($vuelo->estado_visible !== 'cancelado')
                    <p><strong>{{ __('Hora real salida:') }}</strong> {{ $vuelo->hora_salida_real?->format('d/m/Y H:i') ?? __('Pendiente') }}</p>
                    <p><strong>{{ __('Hora real llegada:') }}</strong> {{ $vuelo->hora_llegada_real?->format('d/m/Y H:i') ?? __('Pendiente') }}</p>
                @endif
            </div>

            <div class="flight-section">
                <h3>{{ __('Rutas') }}</h3>
                <p><strong>{{ __('Origen:') }}</strong> {{ \App\Support\CityName::label($vuelo->ruta->aeropuertoOrigen->ciudad) }} ({{ $vuelo->ruta->aeropuertoOrigen->codigo_iata }})</p>
                <p><strong>{{ __('Destino:') }}</strong> {{ \App\Support\CityName::label($vuelo->ruta->aeropuertoDestino->ciudad) }} ({{ $vuelo->ruta->aeropuertoDestino->codigo_iata }})</p>
                <p><strong>{{ __('Pasajeros confirmados:') }}</strong> {{ $pasajerosConfirmadosVisual }}</p>
            </div>

            <div class="flight-section">
                <h3>{{ __('Terminales') }}</h3>
                <p><strong>{{ __('Terminal salida:') }}</strong> {{ $terminalSalidaVisual }}</p>
                <p><strong>{{ __('Terminal llegada:') }}</strong> {{ $terminalLlegadaVisual }}</p>
            </div>
        </div>

        <div class="mt-4">
            <a href="{{ route('flights.index') }}" class="back-link">{{ __('← Volver al estado de vuelos') }}</a>
        </div>
    </div>
    </div>
@endsection
