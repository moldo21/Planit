@if ($equipaje['sin_asignar']['total_piezas'])
    <p class="alert alert-warning">{{ __('Equipaje de la reserva sin pasajero identificado') }}: {{ $equipaje['sin_asignar']['resumen'] }}</p>
@endif

@foreach ($equipaje['pasajeros'] as $id => $detalle)
    @php
        $cantidad = min(3, max(0, (int) old("pasajero_{$id}.equipaje_extra", 0)));
        $nombre = $detalle['nombre'];
    @endphp
    <article class="pasajero-card equipaje-card p-3 mb-3" data-equipaje="{{ $id }}" data-base="{{ $detalle['total_piezas'] }}">
        <div class="equipaje-fila mb-3">
            <h5 class="fw-bold mb-0"><i class="bi bi-person me-2" aria-hidden="true"></i>{{ $nombre }}</h5>
            <span class="checkin-chip">{{ $planNombre }}</span>
        </div>
        <h6 class="fw-semibold">{{ __('Incluido en tu tarifa') }}</h6>
        @foreach (['cabina' => __('Equipaje de mano'), 'incluido' => __('Equipaje facturado')] as $grupo => $etiqueta)
            @foreach ($detalle[$grupo] as $kg => $piezas)
                <div class="equipaje-fila small mb-1"><span>{{ $etiqueta }}</span><strong>{{ $piezas }} × {{ $kg }} kg</strong></div>
            @endforeach
        @endforeach
        @if ($detalle['compra'])
            <h6 class="fw-semibold mt-3">{{ __('Equipaje adquirido durante la compra') }}</h6>
            @foreach ($detalle['compra'] as $kg => $piezas)
                <div class="equipaje-fila small mb-1">
                    <span>{{ $piezas }} × {{ $kg }} kg</span>
                    <span class="text-success"><i class="bi bi-check-circle me-1" aria-hidden="true"></i>{{ __('Pagado') }}</span>
                </div>
            @endforeach
        @endif
        @foreach ($detalle['checkin'] as $kg => $piezas)
            <div class="equipaje-fila small"><span>{{ __('Maletas extra') }}</span><strong>{{ $piezas }} × {{ $kg }} kg</strong></div>
        @endforeach
        <div class="equipaje-fila equipaje-extra my-3">
            <div>
                <strong>{{ __('Añadir equipaje adicional') }}</strong>
                <div class="small">{{ __('Hasta :peso kg por maleta', ['peso' => $pesoMaleta]) }} · {{ \App\Support\Formato::euros($precioMaleta) }}</div>
                <div class="small text-muted">{{ __('Máximo 3 maletas adicionales por pasajero') }}</div>
            </div>
            <div class="equipaje-contador" role="group" aria-label="{{ __('Maletas extra') }}: {{ $nombre }}">
                <button type="button" data-cambio="-1" aria-label="{{ __('Quitar una maleta a :nombre', ['nombre' => $nombre]) }}" @disabled($cantidad === 0)>−</button>
                <output data-cantidad>{{ $cantidad }}</output>
                <input type="hidden" name="pasajero_{{ $id }}[equipaje_extra]" data-equipaje-input value="{{ $cantidad }}">
                <button type="button" data-cambio="1" aria-label="{{ __('Añadir una maleta a :nombre', ['nombre' => $nombre]) }}" @disabled($cantidad === 3)>+</button>
            </div>
        </div>
        <div class="equipaje-fila small"><span>{{ __('Piezas ya contratadas') }}</span><span>{{ $detalle['total_piezas'] }}</span></div>
        <div class="equipaje-fila small"><span>{{ __('Nuevas maletas') }}</span><span data-nuevas></span></div>
        <div aria-live="polite" aria-atomic="true">
            <div class="equipaje-fila fw-semibold"><span>{{ __('Total de piezas') }}</span><span data-piezas></span></div>
            <div class="equipaje-fila fw-bold"><span>{{ __('Importe adicional') }}</span><span data-importe></span></div>
        </div>
    </article>
@endforeach
