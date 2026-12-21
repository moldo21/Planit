<div class="mb-3 small">
    @foreach ($equipaje['pasajeros'] as $id => $detalle)
        <div class="equipaje-resumen border-bottom py-2" data-resumen-equipaje="{{ $id }}">
            <div class="equipaje-fila fw-semibold"><span>{{ $detalle['nombre'] }}</span><span>{{ __('Asiento') }}: <span data-asiento-resumen></span></span></div>
            <div>{{ $detalle['resumen'] }}</div>
            <div data-extra-resumen>{{ __('Nuevas maletas') }}: <span data-nuevas></span> × {{ $pesoMaleta }} kg · <span data-importe></span></div>
            <strong>{{ __('Total de piezas') }}: <span data-piezas></span></strong>
        </div>
    @endforeach
    @if ($equipaje['sin_asignar']['total_piezas'])
        <p class="mt-2">{{ __('Equipaje de la reserva sin pasajero identificado') }}: {{ $equipaje['sin_asignar']['resumen'] }}</p>
    @endif
</div>
