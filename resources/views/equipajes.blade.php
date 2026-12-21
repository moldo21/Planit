@extends('cabecera')

@push('styles')
    <link href="{{ asset('css/checkout.css') }}" rel="stylesheet">
    <link href="{{ asset('css/equipajes.css') }}" rel="stylesheet">
@endpush

@section('contenido')

    @include('partials.indicador-pasos', ['pasoActual' => 3])

    <section class="bags-header mb-4">
        <h2 class="h4 mb-1">{{ __('Equipajes facturados') }}</h2>
        <p class="text-muted mb-2">{{ __('Añade equipaje en bodega. Máximo 1 unidad por peso y por tramo.') }}</p>
        <span class="bags-pill">@if($tipoViaje === 'ida_vuelta') {{ __('Ida y vuelta') }} @else {{ __('Solo ida') }} @endif</span>
        <span class="bags-pill">@if($esSchengen) {{ __('Ruta Schengen') }} @else {{ __('Ruta no Schengen') }} @endif</span>
        <span class="bags-pill">{{ __('Contacto:') }} {{ $correoContacto }}</span>
        <span class="bags-pill">{{ __('Pasajeros:') }} {{ count($listaPasajeros) }}</span>
    </section>

    @php
        if (isset($detalleVuelosSeleccionados)) {
            $detalleVuelosSeleccionadosParam = $detalleVuelosSeleccionados;
        } else {
            $detalleVuelosSeleccionadosParam = [];
        }
    @endphp
    @include('partials.detalle-vuelo-seleccionado', ['detalleVuelosSeleccionados' => $detalleVuelosSeleccionadosParam])

    <div class="alert alert-info">
        {{ __('Selecciona equipaje por pasajero. Cada maleta añadida se suma al total de esta seccion.') }}
    </div>

    <form method="POST" action="{{ route('flight.baggage.store') }}" id="formularioEquipajes"
        data-total-base="{{ $precioBaseTotal }}">
        @csrf

        <div class="bags-card">
            <h5 class="mb-3">{{ __('Equipaje facturado por pasajero') }}</h5>

            @foreach ($listaPasajeros as $pasajero)
                <div class="passenger-block">
                    <div class="mb-2">
                        @php
                            if (!empty($pasajero['nombre'])) {
                                $nombrePasajero = $pasajero['nombre'];
                            } else {
                                $nombrePasajero = __('Pasajero');
                            }
                        @endphp
                        <div class="passenger-name">{{ $nombrePasajero }}</div>
                        <small class="text-muted">{{ __($pasajero['tipo']) }}</small>
                    </div>

                    <h6 class="mb-2">{{ __('Ida') }}</h6>
                    <div class="row g-2 mb-3">
                        @foreach ($tarifasEquipaje as $kg => $precio)
                            <div class="col-6 col-md-3">
                                <label class="bag-option w-100">
                                    <input type="checkbox"
                                        name="equipajes[{{ $pasajero['clave'] }}][ida][{{ $kg }}]"
                                        value="1"
                                        class="form-check-input me-2 bag-check"
                                        data-precio="{{ $precio }}">
                                    <strong>{{ $kg }} kg</strong>
                                    <div class="price-tag">{{ \App\Support\Formato::euros($precio) }}</div>
                                    <div class="small text-muted">{{ __('Máx. 1 unidad') }}</div>
                                </label>
                            </div>
                        @endforeach
                    </div>

                    @if ($tipoViaje === 'ida_vuelta')
                        <h6 class="mb-2">{{ __('Vuelta') }}</h6>
                        <div class="row g-2">
                            @foreach ($tarifasEquipaje as $kg => $precio)
                                <div class="col-6 col-md-3">
                                    <label class="bag-option w-100">
                                        <input type="checkbox"
                                            name="equipajes[{{ $pasajero['clave'] }}][vuelta][{{ $kg }}]"
                                            value="1"
                                            class="form-check-input me-2 bag-check"
                                            data-precio="{{ $precio }}">
                                        <strong>{{ $kg }} kg</strong>
                                        <div class="price-tag">{{ \App\Support\Formato::euros($precio) }}</div>
                                        <div class="small text-muted">{{ __('Máx. 1 unidad') }}</div>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="bags-card total-box">
            <div class="total-line">
                <span>{{ __('Tarifa base (vuelos)') }}</span>
                <strong id="totalBase">{{ \App\Support\Formato::euros($precioBaseTotal) }}</strong>
            </div>
            <div class="total-line">
                <span>{{ __('Equipajes seleccionados') }}</span>
                <strong id="totalEquipajes">{{ \App\Support\Formato::euros(0) }}</strong>
            </div>
            <hr class="my-2">
            <div class="total-line mb-0">
                <span>{{ __('Total en esta sección') }}</span>
                <strong id="totalSeccion">{{ \App\Support\Formato::euros($precioBaseTotal) }}</strong>
            </div>
        </div>

        <div class="d-flex gap-2 mb-5">
            <a href="{{ route('flight.passengers') }}" class="btn btn-outline-primary">{{ __('Volver a pasajeros') }}</a>
            <button type="submit" class="btn btn-planit">{{ __('Continuar') }}</button>
        </div>
    </form>

    <script src="{{ asset('js/equipajes.js') }}"></script>
@endsection
