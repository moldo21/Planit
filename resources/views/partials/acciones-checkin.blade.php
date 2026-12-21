@php
    $parametros = ['reserva' => $reserva];
    if ($invitado) {
        $parametros['localizador'] = $filtros['localizador'];
        $parametros['email_contacto'] = $filtros['email_contacto'];
    }
@endphp
@if ($reserva->puedeDescargarTarjetas())
    <a href="{{ route($invitado ? 'checkin.tarjetas.invitado' : 'checkin.tarjetas', $parametros) }}" class="btn btn-reserva-check btn-sm">
        <i class="bi bi-file-earmark-pdf me-1"></i>{{ __('Imprimir tarjetas de embarque') }}
    </a>
@elseif ($tipo === 'proximas' && ! $reserva->vueloCancelado())
    @if ($reserva->checkinRealizado())
        <span class="text-muted small">{{ __('El check-in está completado. Las tarjetas estarán disponibles cuando finalice su emisión.') }}</span>
    @elseif ($reserva->checkinDisponibleAhora())
        <a href="{{ route($invitado ? 'checkin.show.invitado' : 'checkin.show', $parametros) }}" class="btn btn-reserva-check btn-sm">
            <i class="bi bi-clipboard-check me-1"></i>{{ __('Check-in online') }}
        </a>
    @elseif (! $reserva->checkinCerrado())
        @php
            $tiempo = $reserva->checkinTiempoRestanteTexto();
            $cuando = $tiempo ? __('en :time', ['time' => $tiempo]) : __('próximamente');
        @endphp
        <button type="button" class="btn btn-reserva-check btn-sm" disabled title="{{ __('El check-in estará disponible :when.', ['when' => $cuando]) }}">
            <i class="bi bi-clipboard-check me-1"></i>{{ __('Check-in no disponible aún') }}
        </button>
    @endif
@endif
