@props(['reserva'])
@if ($reserva->checkinRealizado())
    <span class="badge text-bg-success">{{ __('Completado') }}</span>
@elseif ($reserva->checkinCerrado())
    <span class="badge text-bg-secondary">{{ __('Cerrado') }}</span>
@else
    <span class="badge text-bg-warning">{{ __('Pendiente') }}</span>
@endif
