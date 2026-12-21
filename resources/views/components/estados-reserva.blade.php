@props(['reserva', 'detalle' => false])
<div class="d-flex flex-wrap align-items-center gap-3">
    <div>
        <small class="text-muted d-block mb-1">{{ __('Estado de la reserva') }}</small>
        <strong class="small">{{ \App\Support\Formato::estado($reserva->estado) }}</strong>
    </div>
    @if ($reserva->vueloIda)
        <div>
            <small class="text-muted d-block mb-1">{{ __('Estado del vuelo') }}</small>
            <x-estado-vuelo :vuelo="$reserva->vueloIda" />
        </div>
    @endif
    @if ($detalle)
        <div>
            <small class="text-muted d-block mb-1">Check-in</small>
            <x-estado-checkin :reserva="$reserva" />
        </div>
    @endif
</div>
