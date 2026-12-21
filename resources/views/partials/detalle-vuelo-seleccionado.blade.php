@php
    $detalleFiltrado = [];
    if (!empty($detalleVuelosSeleccionados['ida'])) {
        $detalleFiltrado['ida'] = $detalleVuelosSeleccionados['ida'];
    }
    if (!empty($detalleVuelosSeleccionados['vuelta'])) {
        $detalleFiltrado['vuelta'] = $detalleVuelosSeleccionados['vuelta'];
    }
@endphp

@if (!empty($detalleFiltrado))
    <section class="checkout-flight-card">
        <h5><i class="bi bi-airplane me-2"></i>{{ __('Detalles del vuelo seleccionado') }}</h5>
        <div class="row g-3">
            @foreach ($detalleFiltrado as $trayecto => $detalleVuelo)
                <div class="col-lg-6">
                    <div class="checkout-flight-leg">
                        <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap mb-2">
                            <span class="leg-badge">{{ __(ucfirst($trayecto)) }}</span>
                            <span class="leg-zone">{{ $detalleVuelo['zona'] }}</span>
                        </div>
                        <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                            <div class="leg-route">{{ $detalleVuelo['ruta'] }}</div>
                            <x-estado-vuelo :vuelo="$detalleVuelo['vuelo']" />
                        </div>
                        <div class="leg-detail"><i class="bi bi-box-arrow-up-right"></i>{{ __('Salida:') }} <x-hora-vuelo :vuelo="$detalleVuelo['vuelo']" tramo="salida" /></div>
                        <div class="leg-detail"><i class="bi bi-box-arrow-in-down-left"></i>{{ __('Llegada:') }} <x-hora-vuelo :vuelo="$detalleVuelo['vuelo']" tramo="llegada" /></div>
                        <div class="leg-detail"><i class="bi bi-tag"></i>Plan: {{ \App\Support\Formato::plan($detalleVuelo['plan']) }}</div>
                        <div class="leg-detail"><i class="bi bi-currency-euro"></i>{{ __('Precio base:') }} {{ $detalleVuelo['precio'] }}</div>

                        @php
                            if (isset($detalleVuelo['plan'])) {
                                $planNorm = strtoupper(trim($detalleVuelo['plan']));
                            } else {
                                $planNorm = '';
                            }
                        @endphp
                        <hr class="my-2">
                        <div class="leg-baggage-title"><i class="bi bi-luggage me-1"></i>{{ __('Equipaje incluido en') }} {{ \App\Support\Formato::plan($detalleVuelo['plan']) }}:</div>
                        <ul class="leg-baggage-list">
                            <li>{{ __('Accesorio personal: 1 pieza (40x30x15 cm)') }}</li>
                            <li>{{ __('Equipaje de mano: 1 pieza hasta 10 kg (56x40x25 cm)') }}</li>
                            @if (str_contains($planNorm, 'COMFORT'))
                                <li>{{ __('Equipaje facturado: 1 pieza hasta 23 kg incluida') }}</li>
                            @endif
                        </ul>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@endif
