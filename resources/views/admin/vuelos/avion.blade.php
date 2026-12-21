@if ($vuelo->avion)
    <a class="fw-semibold text-nowrap" href="{{ route('admin.flota.show', $vuelo->avion) }}">{{ $vuelo->avion->matricula }}</a>
    <small class="d-block text-muted">{{ $vuelo->avion->tipoAvion?->modelo }}</small>
@elseif (! $vuelo->cancelado() && ! $vuelo->hora_salida_real)
    <span class="badge text-bg-warning"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('Sin avión asignado') }}</span>
@else
    —
@endif
