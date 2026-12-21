@extends('cabecera')

@push('styles')
    <link href="{{ asset('css/checkout.css') }}" rel="stylesheet">
    <link href="{{ asset('css/resumen.css') }}" rel="stylesheet">
@endpush

@section('contenido')

    @include('partials.indicador-pasos', ['pasoActual' => 4])

    <section class="summary-header mb-4">
        <h2 class="h4 mb-1">{{ __('Resumen de tu reserva') }}</h2>
        <p class="text-muted mb-0">{{ __('Revisa tu selección antes del pago. Puedes volver a pasos anteriores para modificar.') }}</p>
    </section>

    @if ($precioAnterior !== null)
        <div class="alert alert-warning" role="alert">
            <strong>{{ __('El precio de tu reserva ha cambiado.') }}</strong>
            <div>{{ __('Precio anterior:') }} {{ \App\Support\Formato::euros($precioAnterior) }}</div>
            <div>{{ __('Nuevo precio:') }} {{ \App\Support\Formato::euros($totalFinal) }}</div>
            <div>{{ __('Revisa el resumen actualizado antes de confirmar el pago.') }}</div>
        </div>
    @elseif (session('error'))
        <div class="alert alert-warning" role="alert">{{ session('error') }}</div>
    @endif

    @php
        if (isset($detalleVuelosSeleccionados)) {
            $detalleVuelosSeleccionadosParam = $detalleVuelosSeleccionados;
        } else {
            $detalleVuelosSeleccionadosParam = [];
        }
    @endphp
    @include('partials.detalle-vuelo-seleccionado', ['detalleVuelosSeleccionados' => $detalleVuelosSeleccionadosParam])

    <section class="summary-card">
        <h5 class="mb-2">{{ __('Vuelos y tarifa') }}</h5>
        <span class="chip">{{ __('Tipo:') }} @if($tipoViaje === 'ida_vuelta') {{ __('Ida y vuelta') }} @else {{ __('Solo ida') }} @endif</span>
        <span class="chip">{{ __('Plan ida:') }} {{ \App\Support\Formato::plan($seleccion['plan_ida']) }}</span>
        <span class="chip">{{ __('Precio ida:') }} {{ \App\Support\Formato::euros($seleccion['precio_ida']) }}</span>
        @if ($tipoViaje === 'ida_vuelta')
            <span class="chip">{{ __('Plan vuelta:') }} {{ \App\Support\Formato::plan($seleccion['plan_vuelta']) }}</span>
            <span class="chip">{{ __('Precio vuelta:') }} {{ \App\Support\Formato::euros($seleccion['precio_vuelta']) }}</span>
        @endif
    </section>

    <section class="summary-card">
        <h5 class="mb-2">{{ __('Pasajeros') }}</h5>
        <div class="summary-line"><span>{{ __('Adultos') }}</span><strong>{{ $numAdultos }}</strong></div>
        <div class="summary-line"><span>{{ __('Niños') }}</span><strong>{{ $numMenores }}</strong></div>
        <div class="summary-line mb-0"><span>{{ __('Bebés') }}</span><strong>{{ $numInfantes }}</strong></div>
        <hr>
        <div><strong>{{ __('Contacto:') }}</strong> {{ $correoContacto }}</div>
    </section>

    <section class="summary-card">
        <h5 class="mb-2">{{ __('Equipaje extra facturado') }}</h5>
        <p class="text-muted small mb-2">{{ __('Maletas adicionales a las ya incluidas en tu plan. Consulta el equipaje incluido en los detalles de cada vuelo.') }}</p>
        @if (count($resumenEquipajes) === 0)
            <div class="text-muted">{{ __('No has añadido equipaje facturado extra.') }}</div>
        @else
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>{{ __('Pasajero') }}</th>
                            <th>{{ __('Tramo') }}</th>
                            <th>{{ __('Peso') }}</th>
                            <th class="text-end">{{ __('Precio') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($resumenEquipajes as $bag)
                            <tr>
                                <td>{{ $bag['pasajero'] }}</td>
                                <td>{{ __(ucfirst($bag['tramo'])) }}</td>
                                <td>{{ $bag['peso'] }} kg</td>
                                <td class="text-end">{{ \App\Support\Formato::euros($bag['precio']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="summary-card">
        <h5 class="mb-3">Total</h5>
        <div class="summary-line">
            <span>{{ __('Tarifa base vuelos') }}</span>
            <strong>{{ \App\Support\Formato::euros($precioBase) }}</strong>
        </div>
        <div class="summary-line">
            <span>{{ __('Equipajes') }}</span>
            <strong>{{ \App\Support\Formato::euros($precioEquipajes) }}</strong>
        </div>
        <hr>
        <div class="summary-line summary-total mb-0">
            <span>{{ __('Total reserva') }}</span>
            <strong>{{ \App\Support\Formato::euros($totalFinal) }}</strong>
        </div>
    </section>

    <form id="payment-form" method="POST" action="{{ route('flight.pay') }}">
        @csrf
        <input type="hidden" name="resumen_id" value="{{ $resumenId }}">
        <div id="payment-status" role="alert" style="display:none;" class="mb-3"></div>
        <div class="d-flex flex-wrap gap-2 mb-5">
            <a href="{{ route('principal') }}" class="btn btn-outline-primary">{{ __('Modificar búsqueda') }}</a>
            <a href="{{ route('flight.passengers') }}" class="btn btn-outline-primary">{{ __('Modificar pasajeros') }}</a>
            <a href="{{ route('flight.baggage') }}" class="btn btn-outline-primary">{{ __('Modificar equipajes') }}</a>
            <button id="pay-btn" type="submit" class="btn btn-planit">{{ $precioAnterior !== null ? __('Confirmar y pagar :total', ['total' => \App\Support\Formato::euros($totalFinal)]) : __('Ir al pago') }}</button>
        </div>
    </form>

@endsection

@push('scripts')
<script src="{{ asset('js/pago.js') }}" defer></script>
@endpush
