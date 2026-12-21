@extends('cabecera')

@push('styles')
    <link href="{{ asset('css/destinos.css') }}" rel="stylesheet">
@endpush

@section('contenido')
    @foreach (['plazas', 'fecha_ida', 'fecha_vuelta'] as $campo)
        @error($campo)
            <div class="alert alert-warning" role="alert">{{ $message }}</div>
        @enderror
    @endforeach

    <div id="notificaciones-destinos" class="notificaciones-destinos" aria-live="polite" aria-atomic="true"></div>

    <!-- Buscador de vuelos -->
    <div class="busqueda-vuelos">
        <h1>{{ __('Planea tu vuelo') }}</h1>
        <form id="destinos-form" method="GET" action="{{ route('destinos.index') }}" class="campos-busqueda">
            <!-- Campo Origen -->
            <div class="campo-busqueda">
                <label for="btn-origen">{{ __('De') }}</label>
                <button type="button" class="btn-campo" id="btn-origen" data-toggle="modal" data-target="#modal-origen">
                    <span id="origen-texto">{{ __('Selecciona ciudad') }}</span>
                </button>
                <input type="hidden" id="origen-id" name="origen_id" value="@if(isset(optional($origen)->id)){{ optional($origen)->id }}@endif">
                <input type="hidden" id="origen-buscar" name="origen_buscar" value="{{ $origenBuscado }}">
            </div>

            <!-- Campo Destino -->
            <div class="campo-busqueda">
                <label for="btn-destino">{{ __('A') }}</label>
                <button type="button" class="btn-campo" id="btn-destino" data-toggle="modal" data-target="#modal-destino">
                    <span id="destino-texto">@if($destinoSeleccionado){{ \App\Support\CityName::label($destinoSeleccionado->nombre) }}@else {{ __('Selecciona ciudad') }} @endif</span>
                </button>
                <input type="hidden" id="destino-id" name="destino_id" value="@if(isset(optional($destinoSeleccionado)->id)){{ optional($destinoSeleccionado)->id }}@endif">
                <input type="hidden" id="destino-buscar" name="destino_buscar" value="{{ $destinoBuscado }}">
            </div>

            <!-- Campo Ida -->
            <div class="campo-busqueda">
                <label for="input-mes-ida">{{ __('Ida') }}</label>
                <x-selector-mes id="input-mes-ida" name="mes_ida" class="form-control form-select"
                    :value="$mesSeleccionadoIda" :min="$mesMinimo->format('Y-m')" :max="$mesMaximo->format('Y-m')" />
            </div>

            <!-- Campo Vuelta -->
            <div class="campo-busqueda">
                <label for="input-mes-vuelta">{{ __('Vuelta') }}</label>
                <x-selector-mes id="input-mes-vuelta" name="mes_vuelta" class="form-control form-select"
                    :value="$mesSeleccionadoVuelta" :min="$mesMinimo->format('Y-m')" :max="$mesMaximo->format('Y-m')" />
            </div>

            <input type="hidden" id="input-fecha-ida" name="fecha_ida" value="{{ request('fecha_ida', '') }}">
            <input type="hidden" id="input-fecha-vuelta" name="fecha_vuelta" value="{{ request('fecha_vuelta', '') }}">

            <!-- Campo Pasajeros -->
            <div class="campo-busqueda pasajeros-wrapper">
                <label for="btn-pasajeros">{{ __('Pasajeros') }}</label>
                <button type="button" id="btn-pasajeros" aria-expanded="false" aria-controls="panel-pasajeros" class="btn-pasajeros">
                    <small id="pasajeros-resumen">{{ __('1 Adulto, 0 Niños, 0 Bebés') }}</small>
                    <span id="pasajeros-total">{{ __('1 pasajero') }}</span>
                </button>

                <div id="panel-pasajeros" class="panel-pasajeros">
                    <div class="panel-pasajeros-header">{{ __('Pasajeros') }}</div>

                    <div class="pasajero-row">
                        <div class="pasajero-info">
                            <strong>{{ __('Adultos') }}</strong>
                            <div class="edad">{{ __('16 años o más al volar') }}</div>
                        </div>
                        <div class="contador">
                            <button type="button" class="btn-cantidad" data-tipo="adultos" data-op="restar" aria-label="{{ __('Disminuir') }}: {{ __('Adultos') }}">-</button>
                            <span class="cantidad-valor" id="valor-adultos">1</span>
                            <button type="button" class="btn-cantidad" data-tipo="adultos" data-op="sumar" aria-label="{{ __('Aumentar') }}: {{ __('Adultos') }}">+</button>
                        </div>
                    </div>

                    <div class="pasajero-row">
                        <div class="pasajero-info">
                            <strong>{{ __('Niños') }}</strong>
                            <div class="edad">{{ __('2 - 15 años al volar') }}</div>
                            <button type="button" class="ayuda" data-modal="modal-menores">{{ __('Menores no acompañados ⓘ') }}</button>
                        </div>
                        <div class="contador">
                            <button type="button" class="btn-cantidad" data-tipo="ninos" data-op="restar" aria-label="{{ __('Disminuir') }}: {{ __('Niños') }}">-</button>
                            <span class="cantidad-valor" id="valor-ninos">0</span>
                            <button type="button" class="btn-cantidad" data-tipo="ninos" data-op="sumar" aria-label="{{ __('Aumentar') }}: {{ __('Niños') }}">+</button>
                        </div>
                    </div>

                    <div class="pasajero-row">
                        <div class="pasajero-info">
                            <strong>{{ __('Bebés') }}</strong>
                            <div class="edad">{{ __('Hasta 2 años al volar') }}</div>
                            <button type="button" class="ayuda" data-modal="modal-bebes">{{ __('Más info ⓘ') }}</button>
                        </div>
                        <div class="contador">
                            <button type="button" class="btn-cantidad" data-tipo="bebes" data-op="restar" aria-label="{{ __('Disminuir') }}: {{ __('Bebés') }}">-</button>
                            <span class="cantidad-valor" id="valor-bebes">0</span>
                            <button type="button" class="btn-cantidad" data-tipo="bebes" data-op="sumar" aria-label="{{ __('Aumentar') }}: {{ __('Bebés') }}">+</button>
                        </div>
                    </div>
                </div>

                <input type="hidden" name="adultos" id="input-adultos" value="{{ max(0, (int) request('adultos', 1)) }}">
                <input type="hidden" name="ninos" id="input-ninos" value="{{ max(0, (int) request('ninos', 0)) }}">
                <input type="hidden" name="bebes" id="input-bebes" value="{{ max(0, (int) request('bebes', 0)) }}">
            </div>

            <!-- Botón Buscar -->
            <div class="campo-busqueda">
                <button type="submit" class="btn btn-buscar">{{ __('Buscar') }}</button>
            </div>
        </form>
    </div>

    <!-- Modal Origen -->
    <div id="modal-origen" class="modal-ciudades">
        <div class="modal-ciudades-contenido">
            <div class="modal-ciudades-header">
                <h3>{{ __('Selecciona ciudad de origen') }}</h3>
                <button class="modal-ciudades-close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-ciudades-busqueda">
                <input type="text" id="input-buscar-origen" placeholder="{{ __('Busca ciudad o código IATA...') }}">
            </div>
            <div class="modal-ciudades-lista" id="lista-origen">
                <!-- Cargado por JavaScript -->
            </div>
        </div>
    </div>

    <!-- Modal Destino -->
    <div id="modal-destino" class="modal-ciudades">
        <div class="modal-ciudades-contenido">
            <div class="modal-ciudades-header">
                <h3>{{ __('Selecciona ciudad de destino') }}</h3>
                <button class="modal-ciudades-close" data-dismiss="modal">&times;</button>
            </div>
            <div class="modal-ciudades-busqueda">
                <input type="text" id="input-buscar-destino" placeholder="{{ __('Busca ciudad o código IATA...') }}">
            </div>
            <div class="modal-ciudades-lista" id="lista-destino">
                <!-- Cargado por JavaScript -->
            </div>
        </div>
    </div>

    @if (!$origen)
        <div class="alert alert-info">{{ __('Selecciona una ciudad de origen para consultar vuelos y calendario.') }}</div>
    @endif

    @if ($origen && $destinoSeleccionado)
        @php
            $hoyCalendario = now()->startOfDay();
            $hayCalendarioIda = $calendarioMesIda && !empty($calendarioMesesIda);
            $hayCalendarioVuelta = $calendarioMesVuelta && !empty($calendarioMesesVuelta);
        @endphp
        @if ($hayCalendarioIda || $hayCalendarioVuelta)
            <div class="calendario-ofertas">
                <div class="calendario-doble-grid">
                    @if ($hayCalendarioIda)
                        @php
                            $inicioMesIda = $calendarioMesIda->copy()->startOfMonth();
                            $diasMesIda = (int) $calendarioMesIda->copy()->endOfMonth()->format('j');
                            $primerDiaSemanaIda = (int) $inicioMesIda->isoWeekday();
                        @endphp
                        <section class="calendario-panel">
                            <div class="calendario-header">
                                <div>
                                    <h3 class="calendario-ruta">
                                        {{ \App\Support\CityName::label($origen->nombre) }}
                                        ({{ $origen->codigo_iata }}) -
                                        {{ \App\Support\CityName::label($destinoSeleccionado->nombre) }}
                                        ({{ $destinoSeleccionado->codigo_iata }})
                                    </h3>
                                    <p class="calendario-mes">{{ __('Ida') }}</p>
                                </div>
                            </div>

                            <div class="cal-meses" data-trayecto="ida">
                                @foreach ($calendarioMesesIda as $claveMes => $mesData)
                                    @php
                                        $paramsMes = [
                                            'origen_id' => optional($origen)->id,
                                            'origen_buscar' => $origenBuscado,
                                            'destino_id' => optional($destinoSeleccionado)->id,
                                            'destino_buscar' => $destinoBuscado,
                                            'adultos' => request('adultos', 1),
                                            'ninos' => request('ninos', 0),
                                            'bebes' => request('bebes', 0),
                                            'mes_ida' => $claveMes,
                                            'mes_vuelta' => $mesSeleccionadoVuelta,
                                        ];
                                    @endphp
                                    <a href="{{ route('destinos.index', $paramsMes) }}" class="cal-mes-tab @if($mesSeleccionadoIda === $claveMes) activo @endif">
                                        <div class="cal-mes-precio" data-trayecto="ida" @if($mesData['min'] !== null) data-precio-base="{{ number_format($mesData['min'], 2, '.', '') }}" @endif>
                                            @if($mesData['min'] !== null) {{ \App\Support\Formato::euros($mesData['min']) }} @else -- @endif
                                        </div>
                                        <div class="cal-mes-info">
                                            {{ $mesData['mes']->copy()->locale(app()->getLocale())->translatedFormat('M') }}<br>{{ $mesData['mes']->translatedFormat('Y') }}
                                        </div>
                                    </a>
                                @endforeach
                            </div>

                            <div class="cal-semana">
                                <span>{{ __('Lun') }}</span><span>{{ __('Mar') }}</span><span>{{ __('Mié') }}</span><span>{{ __('Jue') }}</span><span>{{ __('Vie') }}</span><span>{{ __('Sáb') }}</span><span>{{ __('Dom') }}</span>
                            </div>

                            <div class="cal-grid" data-trayecto="ida">
                                @for ($i = 1; $i < $primerDiaSemanaIda; $i++)
                                    <div class="cal-celda vacia"></div>
                                @endfor

                                @for ($dia = 1; $dia <= $diasMesIda; $dia++)
                                    @php
                                        $fechaCelda = $calendarioMesIda->copy()->day($dia)->startOfDay();
                                        $esPasado = $fechaCelda->lt($hoyCalendario);
                                        if (isset($preciosPorDiaIda[$dia])) {
                                            $precioDia = $preciosPorDiaIda[$dia];
                                        } else {
                                            $precioDia = null;
                                        }
                                        $esMejorDia = !$esPasado && $precioDia !== null && $mejorDiaIda === $dia;
                                        $sinVuelo = !$esPasado && $precioDia === null;
                                        $esSeleccionable = !$esPasado && $precioDia !== null;
                                    @endphp
                                    <div
                                        class="cal-celda @if($esPasado) pasado @endif @if($esMejorDia) mejor @endif @if($sinVuelo) sin-vuelo @endif @if($esSeleccionable) seleccionable @endif"
                                        @if ($esSeleccionable)
                                            data-seleccionable="1"
                                            data-trayecto="ida"
                                            data-dia="{{ $dia }}"
                                            data-precio="{{ number_format($precioDia, 2, '.', '') }}"
                                            data-fecha="{{ $fechaCelda->format('d/m/Y') }}"
                                            data-fecha-iso="{{ $fechaCelda->format('Y-m-d') }}"
                                        @endif
                                    >
                                        <span class="cal-dia">{{ $dia }}</span>
                                        @if ($esPasado)
                                            <span class="cal-sin">&nbsp;</span>
                                        @elseif ($precioDia !== null)
                                            <span class="cal-precio">{{ \App\Support\Formato::euros($precioDia) }}</span>
                                        @else
                                            <span class="cal-sin">{{ __('No hay vuelos disponibles') }}</span>
                                        @endif
                                    </div>
                                @endfor
                            </div>
                        </section>
                    @endif

                    @if ($hayCalendarioVuelta)
                        @php
                            $inicioMesVuelta = $calendarioMesVuelta->copy()->startOfMonth();
                            $diasMesVuelta = (int) $calendarioMesVuelta->copy()->endOfMonth()->format('j');
                            $primerDiaSemanaVuelta = (int) $inicioMesVuelta->isoWeekday();
                        @endphp
                        <section class="calendario-panel">
                            <div class="calendario-header">
                                <div>
                                    <h3 class="calendario-ruta">
                                        {{ \App\Support\CityName::label($destinoSeleccionado->nombre) }}
                                        ({{ $destinoSeleccionado->codigo_iata }}) -
                                        {{ \App\Support\CityName::label($origen->nombre) }}
                                        ({{ $origen->codigo_iata }})
                                    </h3>
                                    <p class="calendario-mes">{{ __('Vuelta') }}</p>
                                </div>
                            </div>

                            <div class="cal-meses" data-trayecto="vuelta">
                                @foreach ($calendarioMesesVuelta as $claveMes => $mesData)
                                    @php
                                        $paramsMes = [
                                            'origen_id' => optional($origen)->id,
                                            'origen_buscar' => $origenBuscado,
                                            'destino_id' => optional($destinoSeleccionado)->id,
                                            'destino_buscar' => $destinoBuscado,
                                            'adultos' => request('adultos', 1),
                                            'ninos' => request('ninos', 0),
                                            'bebes' => request('bebes', 0),
                                            'mes_ida' => $mesSeleccionadoIda,
                                            'mes_vuelta' => $claveMes,
                                        ];
                                    @endphp
                                    <a href="{{ route('destinos.index', $paramsMes) }}" class="cal-mes-tab @if($mesSeleccionadoVuelta === $claveMes) activo @endif">
                                        <div class="cal-mes-precio" data-trayecto="vuelta" @if($mesData['min'] !== null) data-precio-base="{{ number_format($mesData['min'], 2, '.', '') }}" @endif>
                                            @if($mesData['min'] !== null) {{ \App\Support\Formato::euros($mesData['min']) }} @else -- @endif
                                        </div>
                                        <div class="cal-mes-info">
                                            {{ $mesData['mes']->copy()->locale(app()->getLocale())->translatedFormat('M') }}<br>{{ $mesData['mes']->translatedFormat('Y') }}
                                        </div>
                                    </a>
                                @endforeach
                            </div>

                            <div class="cal-semana">
                                <span>{{ __('Lun') }}</span><span>{{ __('Mar') }}</span><span>{{ __('Mié') }}</span><span>{{ __('Jue') }}</span><span>{{ __('Vie') }}</span><span>{{ __('Sáb') }}</span><span>{{ __('Dom') }}</span>
                            </div>

                            <div class="cal-grid" data-trayecto="vuelta">
                                @for ($i = 1; $i < $primerDiaSemanaVuelta; $i++)
                                    <div class="cal-celda vacia"></div>
                                @endfor

                                @for ($dia = 1; $dia <= $diasMesVuelta; $dia++)
                                    @php
                                        $fechaCelda = $calendarioMesVuelta->copy()->day($dia)->startOfDay();
                                        $esPasado = $fechaCelda->lt($hoyCalendario);
                                        if (isset($preciosPorDiaVuelta[$dia])) {
                                            $precioDia = $preciosPorDiaVuelta[$dia];
                                        } else {
                                            $precioDia = null;
                                        }
                                        $esMejorDia = !$esPasado && $precioDia !== null && $mejorDiaVuelta === $dia;
                                        $sinVuelo = !$esPasado && $precioDia === null;
                                        $esSeleccionable = !$esPasado && $precioDia !== null;
                                    @endphp
                                    <div
                                        class="cal-celda @if($esPasado) pasado @endif @if($esMejorDia) mejor @endif @if($sinVuelo) sin-vuelo @endif @if($esSeleccionable) seleccionable @endif"
                                        @if ($esSeleccionable)
                                            data-seleccionable="1"
                                            data-trayecto="vuelta"
                                            data-dia="{{ $dia }}"
                                            data-precio="{{ number_format($precioDia, 2, '.', '') }}"
                                            data-fecha="{{ $fechaCelda->format('d/m/Y') }}"
                                            data-fecha-iso="{{ $fechaCelda->format('Y-m-d') }}"
                                        @endif
                                    >
                                        <span class="cal-dia">{{ $dia }}</span>
                                        @if ($esPasado)
                                            <span class="cal-sin">&nbsp;</span>
                                        @elseif ($precioDia !== null)
                                            <span class="cal-precio">{{ \App\Support\Formato::euros($precioDia) }}</span>
                                        @else
                                            <span class="cal-sin">{{ __('No hay vuelos disponibles') }}</span>
                                        @endif
                                    </div>
                                @endfor
                            </div>
                        </section>
                    @endif
                </div>

                <div class="resumen-oferta-seleccionada" id="resumen-oferta-seleccionada">
                    <div class="resumen-ruta">
                        <h4>{{ \App\Support\CityName::label($origen->nombre) }} - {{ \App\Support\CityName::label($destinoSeleccionado->nombre) }}</h4>
                        <div id="resumen-pasajeros-texto"></div>
                    </div>
                    <div class="resumen-col">
                        <small>{{ __('Ida:') }}</small>
                        <div id="resumen-fecha-ida">@if($hayCalendarioIda && $mejorDiaIda){{ $calendarioMesIda->copy()->day($mejorDiaIda)->format('d/m/Y') }}@else -- @endif</div>
                    </div>
                    <div class="resumen-col">
                        <small>{{ __('Vuelta:') }}</small>
                        <div id="resumen-fecha-vuelta">@if($hayCalendarioVuelta && $mejorDiaVuelta){{ $calendarioMesVuelta->copy()->day($mejorDiaVuelta)->format('d/m/Y') }}@else -- @endif</div>
                        @if ($hayCalendarioVuelta)
                            <button type="button" id="btn-quitar-vuelta" class="btn-quitar-vuelta">{{ __('Quitar vuelta') }}</button>
                        @endif
                    </div>
                    <div class="resumen-col resumen-total">
                        <small>Total:</small>
                        <strong id="resumen-precio">—</strong>
                    </div>
                    <button type="button" class="btn-continuar-oferta">{{ __('CONTINUAR') }}</button>
                </div>
            </div>
        @else
            <div class="alert alert-secondary">{{ __('No hay vuelos disponibles desde hoy para esta ruta.') }}</div>
        @endif
    @endif

    <section class="tips-vuelos">
        <h3>{{ __('Consejos para conseguir los mejores precios en tus vuelos') }}</h3>
        <p class="tips-subtitulo">
            {{ __('En Planit te damos algunas recomendaciones para que puedas volar gastando lo menos posible. Pequeños cambios en tu forma de buscar pueden marcar la diferencia.') }}
        </p>

        <div class="tips-grid">
            <article class="tip-item">
                <h4><span class="tip-icono"><i class="bi bi-check-lg"></i></span> {{ __('Juega con las fechas') }}</h4>
                <p>{{ __('Si tu viaje no depende de días concretos, prueba a mover las fechas unos días antes o después. A veces un solo día de diferencia cambia bastante el precio.') }}</p>
            </article>

            <article class="tip-item">
                <h4><span class="tip-icono"><i class="bi bi-check-lg"></i></span> {{ __('Estate atento a las promos') }}</h4>
                <p>{{ __('De vez en cuando publicamos descuentos y promociones especiales. Revisa la sección de ofertas con frecuencia porque suelen tener plazas limitadas.') }}</p>
            </article>

            <article class="tip-item">
                <h4><span class="tip-icono"><i class="bi bi-check-lg"></i></span> {{ __('Reserva con tiempo') }}</h4>
                <p>{{ __('Cuanto antes compres el billete, más probable es que encuentres un buen precio. A medida que se acerca la fecha del vuelo, las tarifas tienden a subir.') }}</p>
            </article>

            <article class="tip-item">
                <h4><span class="tip-icono"><i class="bi bi-check-lg"></i></span> {{ __('Evita las fechas punta') }}</h4>
                <p>{{ __('Fuera de puentes, festivos y vacaciones escolares los precios bajan considerablemente. Si puedes viajar en temporada baja, tu bolsillo lo notará.') }}</p>
            </article>

            <article class="tip-item">
                <h4><span class="tip-icono"><i class="bi bi-check-lg"></i></span> {{ __('Horarios y días con menos demanda') }}</h4>
                <p>{{ __('Los vuelos entre semana y en horarios intermedios suelen tener menos pasajeros y, por tanto, precios más ajustados que los de fin de semana o primera hora.') }}</p>
            </article>

            <article class="tip-item">
                <h4><span class="tip-icono"><i class="bi bi-check-lg"></i></span> {{ __('Añade tu equipaje durante el check-in') }}</h4>
                <p>{{ __('Si sabes que vas a necesitar maleta extra, contrátala online antes del vuelo. Hacerlo en el aeropuerto el mismo día suele salir bastante más caro.') }}</p>
            </article>
        </div>
    </section>

    <section class="inspirate-ofertas" id="inspirate-ofertas">
        <form method="GET" action="{{ route('destinos.index') }}" id="form-inspirate">
            <input type="hidden" name="origen_id" value="{{ request('origen_id') }}">
            <input type="hidden" name="origen_buscar" value="{{ $origenBuscado }}">
            <input type="hidden" name="destino_id" value="{{ request('destino_id') }}">
            <input type="hidden" name="destino_buscar" value="{{ $destinoBuscado }}">
            <input type="hidden" name="adultos" value="{{ request('adultos', 1) }}">
            <input type="hidden" name="ninos" value="{{ request('ninos', 0) }}">
            <input type="hidden" name="bebes" value="{{ request('bebes', 0) }}">
            <input type="hidden" name="mes_ida" value="{{ $mesSeleccionadoIda }}">
            <input type="hidden" name="mes_vuelta" value="{{ $mesSeleccionadoVuelta }}">
            <input type="hidden" name="origen_oferta_id" id="input-origen-oferta-id" value="{{ $origenOfertaSeleccionado }}">

            <div class="inspirate-cabecera">
                <h3>{{ __('Ofertas desde') }}</h3>
                @php
                    $ciudadSeleccionadaOferta = $origenesOfertas->firstWhere('id', (int) $origenOfertaSeleccionado);
                @endphp
                <div class="selector-origen-oferta" id="selector-origen-oferta">
                    <button type="button" class="btn-selector-origen" id="btn-selector-origen">
                        <span id="texto-selector-origen">@if($ciudadSeleccionadaOferta) {{ \App\Support\CityName::label($ciudadSeleccionadaOferta->nombre) }} @else {{ __('Selecciona ciudad') }} @endif</span>
                        <span>&#9662;</span>
                    </button>
                    <div class="lista-origen-oferta" id="lista-origen-oferta">
                        @foreach ($origenesOfertas as $ciudadOrigenOferta)
                            <button
                                type="button"
                                class="opcion-origen-oferta"
                                data-id="{{ $ciudadOrigenOferta->id }}"
                                data-nombre="{{ \App\Support\CityName::label($ciudadOrigenOferta->nombre) }}"
                            >
                                {{ \App\Support\CityName::label($ciudadOrigenOferta->nombre) }}
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>
        </form>

        @if ($ofertasInspirate->isNotEmpty())
            <div class="inspirate-grid">
                @foreach ($ofertasInspirate as $ofertaInspirate)
                    @php
                        $destinoOferta = $ofertaInspirate['destino'];
                        $nombreDestino = strtoupper(\App\Support\CityName::label($destinoOferta->nombre));
                        $hue = abs(crc32($destinoOferta->codigo_iata)) % 360;
                        $fondo = "linear-gradient(135deg, hsl({$hue}, 72%, 56%), hsl(" . (($hue + 36) % 360) . ", 72%, 64%))";
                        $urlAplicarOferta = route('destinos.index', [
                            'origen_id' => $ofertaInspirate['origen_id'],
                            'destino_id' => $destinoOferta->id,
                            'adultos' => request('adultos', 1),
                            'ninos' => request('ninos', 0),
                            'bebes' => request('bebes', 0),
                            'mes_ida' => $mesSeleccionadoIda,
                            'mes_vuelta' => $mesSeleccionadoVuelta,
                            'origen_oferta_id' => $origenOfertaSeleccionado,
                        ]);
                    @endphp
                    <article class="inspirate-card">
                        <div class="inspirate-imagen"
                             @if($destinoOferta->imagen)
                             style="background-image: url('{{ $destinoOferta->imagen }}'); background-size: cover; background-position: center;"
                             @else
                             style="background: {{ $fondo }};"
                             @endif
                             aria-label="{{ $nombreDestino }}"></div>
                        <div class="inspirate-contenido">
                            <h4 class="inspirate-destino">{{ $nombreDestino }}</h4>
                            <div class="inspirate-bottom">
                                <div>
                                    <div class="inspirate-precio">{{ \App\Support\Formato::euros($ofertaInspirate['precio']) }}</div>
                                </div>
                                <div class="inspirate-acciones">
                                    <a class="inspirate-detalle" href="{{ route('destinos.show', $destinoOferta->id) }}?origen_id={{ $ofertaInspirate['origen_id'] }}">{{ __('Detalles del destino') }}</a>
                                    <a class="inspirate-link" href="{{ $urlAplicarOferta }}" aria-label="{{ __('Aplicar oferta al buscador') }}: {{ $nombreDestino }}">&rsaquo;</a>
                                </div>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @else
            <div class="alert alert-secondary">{{ __('No hay ofertas activas para la ciudad de origen seleccionada.') }}</div>
        @endif
    </section>



    <div id="modal-menores" class="modal-info">
        <div class="modal-info-box">
            <div class="modal-info-titulo">{{ __('Menores no acompañados') }}</div>
            <div class="modal-info-contenido">
                <p>
                    {{ __('Los menores que en el momento del vuelo tengan') }} <strong>{{ __('menos de 12 años deben viajar siempre acompañados por un adulto') }}</strong>.
                </p>
                <p>
                    {{ __('Si en el momento del vuelo el menor no cumple los requisitos indicados no podrá embarcar en el vuelo.') }}
                </p>
            </div>
            <div class="modal-info-acciones">
                <button type="button" class="btn-aceptar-info" data-cerrar-modal="modal-menores">{{ __('ENTENDIDO') }}</button>
            </div>
        </div>
    </div>

    <div id="modal-bebes" class="modal-info">
        <div class="modal-info-box">
            <div class="modal-info-titulo">{{ __('Volar con bebés') }}</div>
            <div class="modal-info-contenido">
                <p>
                    <strong>{{ __('Los menores de 2 años deben viajar siempre acompañados por un adulto') }}</strong> {{ __('y vuelan sobre su regazo. El día del vuelo nuestro personal te entregará un cinturón especial para el pequeño.') }}
                </p>
            </div>
            <div class="modal-info-acciones">
                <button type="button" class="btn-aceptar-info" data-cerrar-modal="modal-bebes">{{ __('ACEPTAR') }}</button>
            </div>
        </div>
    </div>

    <script>
        const apiOrigen = "{{ route('api.ciudades-origen') }}";
        const apiDestino = "{{ route('api.ciudades-destino') }}";
        const urlResultados = "{{ route('flight.results') }}";
        const origenInicial = @if($origen) {
            id: {{ $origen->id }},
            nombre: @js(\App\Support\CityName::label($origen->nombre)),
            pais: @js(\App\Support\CountryName::label($origen->pais)),
            codigo_iata: "{{ $origen->codigo_iata }}"
        } @else null @endif;
        const destinoInicial = @if($destinoSeleccionado) {
            id: {{ $destinoSeleccionado->id }},
            nombre: @js(\App\Support\CityName::label($destinoSeleccionado->nombre))
        } @else null @endif;
    </script>

@push('scripts')
    <script src="{{ asset('js/destinos.js') }}?v={{ filemtime(public_path('js/destinos.js')) }}"></script>
@endpush

@endsection
