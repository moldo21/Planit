@props(['detalle', 'resumenAnterior' => null])

@php
    $columnas = [
        'cabina' => __('Equipaje de mano'),
        'incluido' => __('Facturado incluido'),
        'compra' => __('En la compra'),
        'checkin' => 'Check-in',
    ];
@endphp

<section class="servicio-reserva small" aria-label="{{ __('Equipaje de la reserva') }}">
    <div class="servicio-cabecera">
        <strong><i class="bi bi-suitcase2 text-primary me-2" aria-hidden="true"></i> {{ __('Equipaje de la reserva') }}</strong>
        @if ($detalle['total_piezas'])
            <span class="servicio-total">{{ __('Total de piezas') }}: <strong>{{ $detalle['total_piezas'] }}</strong></span>
        @endif
    </div>
    @if ($detalle['pasajeros'])
        <table class="servicio-desglose" aria-label="{{ __('Equipaje por pasajero') }}">
            <thead>
                <tr>
                    <th scope="col">{{ __('Pasajero') }}</th>
                    @foreach ($columnas as $titulo)
                        <th scope="col">{{ $titulo }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($detalle['pasajeros'] as $pasajero)
                    <tr>
                        <th scope="row">{{ $pasajero['nombre'] }}</th>
                        @foreach ($columnas as $grupo => $titulo)
                            <td>
                                <span class="servicio-etiqueta" aria-hidden="true" hidden>{{ $titulo }}</span>
                                <span class="equipaje-piezas">
                                    @forelse ($pasajero[$grupo] as $peso => $cantidad)
                                        <span class="d-block text-nowrap">{{ $cantidad }} × {{ $peso }} kg</span>
                                    @empty
                                        <span class="text-muted" role="img" aria-label="{{ __('Sin piezas') }}">—</span>
                                    @endforelse
                                </span>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @elseif (! $detalle['total_piezas'])
        <p class="mb-0">{{ $resumenAnterior ? (app()->isLocale('en') ? strtr($resumenAnterior, __('booking')) : $resumenAnterior) : __('Pendiente de asignación.') }}</p>
    @endif
    @if ($detalle['sin_asignar']['total_piezas'])
        <p class="mt-2 mb-0">{{ __('Equipaje de la reserva sin pasajero identificado') }}: {{ $detalle['sin_asignar']['resumen'] }}</p>
    @endif
</section>
