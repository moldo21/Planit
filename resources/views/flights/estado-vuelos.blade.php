@extends('cabecera')

@push('styles')
    <link href="{{ asset('css/estado-vuelos.css') }}" rel="stylesheet">
@endpush

@section('contenido')
    <div class="flights-shell">

    <div class="page-title">{{ __('Estado de vuelos') }}</div>

    <div class="hero-banner">
        <div class="hero-title">{{ __('¿Qué vuelo quieres consultar?') }}</div>

        <div class="search-container">
            <div class="search-section">
                <h3>{{ __('Buscar por origen, destino y fecha') }}</h3>
                <form action="{{ route('flights.index') }}" method="GET" class="search-form" id="formRuta">
                    <div class="input-group">
                        <label>{{ __('Origen') }}</label>
                        <button type="button" class="btn-campo-vuelo" id="btn-origen-vuelo">
                            <span id="origen-texto-vuelo">
                                @if($origen && $ciudadOrigen)
                                    {{ \App\Support\CityName::label($ciudadOrigen->nombre) }} ({{ $ciudadOrigen->codigo_iata }})
                                @else
                                    {{ __('Selecciona origen') }}
                                @endif
                            </span>
                        </button>
                        <input type="hidden" name="origen" id="origen-valor" value="{{ $origen }}">
                    </div>
                    <div class="input-group">
                        <label>{{ __('Destino') }}</label>
                        <button type="button" class="btn-campo-vuelo" id="btn-destino-vuelo">
                            <span id="destino-texto-vuelo">
                                @if($destino && $ciudadDestino)
                                    {{ \App\Support\CityName::label($ciudadDestino->nombre) }} ({{ $ciudadDestino->codigo_iata }})
                                @else
                                    {{ __('Selecciona destino') }}
                                @endif
                            </span>
                        </button>
                        <input type="hidden" name="destino" id="destino-valor" value="{{ $destino }}">
                    </div>
                    <div class="input-group">
                        <label for="input-mes-vuelo">{{ __('Mes del vuelo') }}</label>
                        <x-selector-mes name="mes" id="input-mes-vuelo" :value="$mes" :min="$mesMinimo" :max="$mesMaximo" required />
                    </div>
                    <button type="submit" class="btn-search">{{ __('Buscar Vuelos') }}</button>
                </form>
            </div>

            <!-- Modal Origen Ciudad -->
            <div id="modal-origen" class="modal-ciudades">
                <div class="modal-ciudades-contenido">
                    <div class="modal-ciudades-header">
                        <h3>{{ __('Selecciona ciudad de origen') }}</h3>
                        <button class="modal-ciudades-close" data-modal="modal-origen">&times;</button>
                    </div>
                    <div class="modal-ciudades-busqueda">
                        <input type="text" id="input-buscar-origen" placeholder="{{ __('Busca ciudad o código IATA...') }}">
                    </div>
                    <div class="modal-ciudades-lista" id="lista-origen">
                    </div>
                </div>
            </div>

            <!-- Modal Destino Ciudad -->
            <div id="modal-destino" class="modal-ciudades">
                <div class="modal-ciudades-contenido">
                    <div class="modal-ciudades-header">
                        <h3>{{ __('Selecciona ciudad de destino') }}</h3>
                        <button class="modal-ciudades-close" data-modal="modal-destino">&times;</button>
                    </div>
                    <div class="modal-ciudades-busqueda">
                        <input type="text" id="input-buscar-destino" placeholder="{{ __('Busca ciudad o código IATA...') }}">
                    </div>
                    <div class="modal-ciudades-lista" id="lista-destino">
                    </div>
                </div>
            </div>

            <div class="search-section">
                <h3>{{ __('Buscar por número de vuelo') }}</h3>
                <form action="{{ route('flights.index') }}" method="GET" class="search-form">
                    <div class="input-group">
                        <label>{{ __('Número de vuelo') }}</label>
                        <input type="text" name="numeroVuelo" placeholder="{{ __('Ej. VY3004') }}" value="{{ $numeroVuelo }}" style="text-transform: uppercase;" required>
                    </div>
                    <div class="input-group">
                        <label>{{ __('Fecha del vuelo') }}</label>
                        <input type="date" name="fecha" value="{{ $fecha }}" required>
                    </div>
                    <button type="submit" class="btn-search">{{ __('Buscar Vuelo') }}</button>
                </form>
            </div>
        </div>
    </div>

    @if ($hayCalendario)
    <div class="calendario-vuelos">
        <div class="calendario-header">
            <h2>{{ \App\Support\CityName::label($ciudadOrigen->nombre) }} ({{ $origen }}) - {{ \App\Support\CityName::label($ciudadDestino->nombre) }} ({{ $destino }})</h2>
            <h3 class="cal-mes-nombre">{{ ucfirst(\Carbon\Carbon::createFromFormat('!Y-m', $mes)->locale(app()->getLocale())->translatedFormat('F Y')) }}</h3>
            <p>{{ __('Selecciona un día para ver los vuelos disponibles') }}</p>
        </div>

        <div class="cal-semana">
            <div>{{ __('Lun') }}</div><div>{{ __('Mar') }}</div><div>{{ __('Mié') }}</div><div>{{ __('Jue') }}</div><div>{{ __('Vie') }}</div><div>{{ __('Sáb') }}</div><div>{{ __('Dom') }}</div>
        </div>
        <div class="cal-grid">
            @foreach ($calendarioDias as $dia)
                @if ($dia['vacio'])
                    <div class="cal-celda vacia"></div>
                @elseif ($dia['pasado'])
                    <div class="cal-celda pasado">
                        <span class="cal-dia">{{ $dia['dia'] }}</span>
                        <span class="cal-sin">{{ __('Pasado') }}</span>
                    </div>
                @elseif ($dia['tiene_vuelos'])
                    @php
                        if ($fecha === $dia['fecha']) {
                            $claseSeleccionDia = 'seleccionado';
                        } else {
                            $claseSeleccionDia = '';
                        }

                        if ($dia['total_vuelos'] > 1) {
                            $sufijoPlural = 's';
                        } else {
                            $sufijoPlural = '';
                        }
                    @endphp
                    <div class="cal-celda seleccionable {{ $claseSeleccionDia }}"
                         data-fecha="{{ $dia['fecha'] }}"
                         data-origen="{{ $origen }}"
                         data-destino="{{ $destino }}">
                        <span class="cal-dia">{{ $dia['dia'] }}</span>
                        <span class="cal-vuelos">{{ $dia['total_vuelos'] }} {{ __('vuelo') }}{{ $sufijoPlural }}</span>
                    </div>
                @else
                    <div class="cal-celda sin-vuelo">
                        <span class="cal-dia">{{ $dia['dia'] }}</span>
                        <span class="cal-sin">{{ __('Sin vuelos') }}</span>
                    </div>
                @endif
            @endforeach
        </div>
    </div>
    @endif

    <div class="results-section">
        <div class="results-header">
            <h2>{{ __('Estado de vuelos') }}</h2>
            @if ($numeroVuelo && $vuelos->count() > 0)
                <p>{{ __('VUELO') }} {{ $numeroVuelo }} - {{ \Carbon\Carbon::parse($fecha)->format('d/m/Y') }}</p>
            @elseif ($ciudadOrigen && $ciudadDestino && $fecha)
                <p>{{ __('VUELOS') }} {{ strtoupper($origen) }} ({{ \App\Support\CityName::label($ciudadOrigen->nombre) }}) - {{ strtoupper($destino) }} ({{ \App\Support\CityName::label($ciudadDestino->nombre) }}) {{ __('PARA EL DÍA') }} {{ \Carbon\Carbon::parse($fecha)->format('d/m/Y') }}</p>
            @elseif ($hayCalendario)
                <p>{{ __('Haz clic en un día del calendario para ver los vuelos.') }}</p>
            @else
                <p>{{ __('Selecciona los filtros para consultar vuelos.') }}</p>
            @endif
        </div>

        @if ($vuelos->count() > 0)
            <div class="list-headers">
                <div>{{ __('Nº de vuelo') }}</div>
                <div>{{ __('Origen / Destino') }}</div>
                <div>{{ __('Salida') }}</div>
                <div>{{ __('Llegada') }}</div>
                <div>{{ __('Estado') }}</div>
            </div>

            @foreach ($vuelos as $vuelo)
                @php
                    if (!empty($vuelo->numero_vuelo)) {
                        $codigoVueloVisual = $vuelo->numero_vuelo;
                    } elseif (!empty($vuelo->codigo)) {
                        $codigoVueloVisual = $vuelo->codigo;
                    } else {
                        $codigoVueloVisual = '—';
                    }

                @endphp
                <div class="flight-card" onclick="window.location.href='{{ route('flights.detail', $vuelo->id) }}'">
                    <div class="col-flight-num">
                        {{ $codigoVueloVisual }}
                        <span>{{ $vuelo->aerolinea->nombre }}</span>
                    </div>
                    <div class="col-route">
                        <div class="route-point">
                            <strong>{{ $vuelo->ruta->aeropuertoOrigen->codigo_iata }}</strong>
                            <span>{{ \App\Support\CityName::label($vuelo->ruta->aeropuertoOrigen->ciudad) }}</span>
                        </div>
                        <div class="route-line">
                            <hr><hr>
                        </div>
                        <div class="route-point">
                            <strong>{{ $vuelo->ruta->aeropuertoDestino->codigo_iata }}</strong>
                            <span>{{ \App\Support\CityName::label($vuelo->ruta->aeropuertoDestino->ciudad) }}</span>
                        </div>
                    </div>
                    <div class="col-time"><x-hora-vuelo :vuelo="$vuelo" tramo="salida" :compacta="true" /></div>
                    <div class="col-time"><x-hora-vuelo :vuelo="$vuelo" tramo="llegada" :compacta="true" /></div>
                    <div>
                        <x-estado-vuelo :codigo="$vuelo->estado_visible" />
                    </div>
                </div>
            @endforeach
        @elseif ($numeroVuelo || ($origen && $destino && $fecha))
            <div class="sin-vuelos">
                <p style="font-size: 1.2rem; font-weight: 700;">{{ __('No hay vuelos disponibles para esta búsqueda') }}</p>
                <p>{{ __('Prueba otra combinación de origen, destino o fecha.') }}</p>
            </div>
        @else
            <div class="sin-vuelos">
                <p style="font-size: 1.2rem; font-weight: 700;">{{ __('Introduce los datos de búsqueda') }}</p>
                <p>{{ __('Busca por número de vuelo o selecciona origen, destino y fecha.') }}</p>
            </div>
        @endif
    </div>
    </div>

    <script>
        const apiCiudades = "{{ route('api.ciudades-origen') }}";
    </script>
    <script src="{{ asset('js/estado-vuelos.js') }}"></script>

    <div style="padding-bottom: 4rem;"></div>
@endsection
