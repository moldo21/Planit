{{--
    Tarjeta de un vuelo con su selector de planes.

    Variables recibidas:
      $vuelo → objeto Vuelo
      $tramo → tramo: 'ida' o 'vuelta'
--}}
@inject('precios', 'App\Services\PrecioVueloService')
@php
    $precioTarjeta = $precios->precioVuelo($vuelo);
    if (!empty($vuelo->origen)) {
        $origenTexto = $vuelo->origen;
    } elseif (!empty(optional($vuelo->ciudadOrigen)->nombre)) {
        $origenTexto = optional($vuelo->ciudadOrigen)->nombre;
    } else {
        $origenTexto = '—';
    }

    if (!empty($vuelo->destino)) {
        $destinoTexto = $vuelo->destino;
    } elseif (!empty(optional($vuelo->ciudadDestino)->nombre)) {
        $destinoTexto = optional($vuelo->ciudadDestino)->nombre;
    } else {
        $destinoTexto = '—';
    }

    if (!empty($vuelo->codigo)) {
        $codigoVuelo = $vuelo->codigo;
    } else {
        $codigoVuelo = $vuelo->numero_vuelo;
    }
    $fechaLlegada = $vuelo->llegadaPrevista();
    $fechaSalida = $vuelo->salidaPrevista();
@endphp
<article class="result-card" data-salida="{{ $fechaSalida->timestamp }}" data-llegada="{{ $fechaLlegada?->timestamp }}">

    {{-- Código y precio base --}}
    <div class="d-flex justify-content-between align-items-center mb-2">
        <div class="d-flex align-items-center flex-wrap gap-2">
            <span class="route-pill">{{ $codigoVuelo }}</span>
            <x-estado-vuelo :vuelo="$vuelo" />
        </div>
        <strong class="text-primary">{{ \App\Support\Formato::euros($precioTarjeta) }}</strong>
    </div>

    {{-- Ruta y horario --}}
    <div class="fw-bold">
        {{ \App\Support\CityName::label($origenTexto) }} <i class="bi bi-arrow-right"></i> {{ \App\Support\CityName::label($destinoTexto) }}
    </div>
    <small class="text-muted d-block mb-2">
        {{ __('Salida:') }} <x-hora-vuelo :vuelo="$vuelo" tramo="salida" />
        @if($fechaLlegada)
            | {{ __('Llegada:') }} <x-hora-vuelo :vuelo="$vuelo" tramo="llegada" />
        @endif
    </small>

    {{-- Tipo de ruta (Schengen o internacional) --}}
    <span class="badge @if($vuelo->es_schengen) text-bg-success @else text-bg-warning @endif">
        @if($vuelo->es_schengen) {{ __('Doméstico / Schengen') }} @else {{ __('Internacional fuera Schengen') }} @endif
    </span>

    {{-- Botón para expandir planes --}}
    <div class="mt-3">
        <button class="btn btn-sm btn-outline-primary" type="button"
            data-bs-toggle="collapse"
            data-bs-target="#planes-{{ $tramo }}-{{ $vuelo->id }}">
            {{ __('Seleccionar vuelo y ver planes') }}
        </button>
    </div>

    {{-- Planes: EASY y COMFORT --}}
    <div class="collapse" id="planes-{{ $tramo }}-{{ $vuelo->id }}">
        <div class="plan-picker">
            <div class="row g-3">
                <div class="col-md-6">
                    @include('partials.plan', [
                        'tramo'      => $tramo,
                        'vuelo'      => $vuelo,
                        'nombrePlan' => 'PLANIT EASY',
                        'precio'     => $precioTarjeta,
                    ])
                </div>
                <div class="col-md-6">
                    @include('partials.plan', [
                        'tramo'      => $tramo,
                        'vuelo'      => $vuelo,
                        'nombrePlan' => 'PLANIT COMFORT',
                        'precio'     => $precios->precioVuelo($vuelo, 'PLANIT COMFORT'),
                    ])
                </div>
            </div>
        </div>
    </div>

</article>
