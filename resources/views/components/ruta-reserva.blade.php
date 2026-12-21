@props(['reserva'])

<div class="ruta-reserva mb-4 p-3 p-sm-4 bg-light rounded-3">
    <div>
        <p class="text-muted small mb-1">{{ __('Origen') }}</p>
        <p class="fw-bold fs-5 mb-0">{{ \App\Support\CityName::label($reserva->origen) }}</p>
    </div>
    <span class="ruta-reserva-flecha text-primary" aria-hidden="true"></span>
    <div class="text-end">
        <p class="text-muted small mb-1">{{ __('Destino') }}</p>
        <p class="fw-bold fs-5 mb-0">{{ \App\Support\CityName::label($reserva->destino) }}</p>
    </div>
</div>

<x-motivo-vuelo :vuelo="$reserva->vueloIda" />

@php
    $prevision = $reserva->meteorologia_resumen ?: 'No disponible.';
    if ($prevision === 'Prevision de vuelo estable con nubosidad variable.') {
        $prevision = 'Previsión de vuelo estable con nubosidad variable.';
    }

    $datosVuelo = [
        ['bi-calendar3', __('Salida'), 'salida'],
        ['bi-calendar3', __('Llegada'), 'llegada'],
        ['bi-clock', __('Duración total'), $reserva->duracionTexto()],
        ['bi-cloud', __('Meteorología'), __($prevision)],
    ];
@endphp

<div class="row g-3 mb-4">
    @foreach ($datosVuelo as [$icono, $etiqueta, $valor])
        <div class="col-sm-6 d-flex gap-2 align-items-baseline">
            <i class="bi {{ $icono }} text-primary reserva-icono" aria-hidden="true"></i>
            <div>
                <p class="text-muted small mb-1">{{ $etiqueta }}</p>
                <p class="mb-0">
                    @if ($icono === 'bi-calendar3')
                        <x-hora-vuelo :vuelo="$reserva->vueloIda" :tramo="$valor" :alternativa="$valor === 'salida' ? $reserva->fecha_salida : $reserva->fecha_llegada" />
                    @else
                        {{ $valor }}
                    @endif
                </p>
            </div>
        </div>
    @endforeach
</div>
