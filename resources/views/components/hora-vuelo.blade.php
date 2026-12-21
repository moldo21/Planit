@props(['vuelo', 'tramo', 'alternativa' => null, 'compacta' => false])
@php
    $original = $vuelo?->{'hora_'.$tramo.'_programada'} ?? $vuelo?->{'fecha_'.$tramo} ?? $alternativa;
    $estimada = $tramo === 'salida' ? $vuelo?->hora_salida_estimada : $vuelo?->llegadaPrevista();
    $cambio = $estimada && (! $original || ! $estimada->equalTo($original));
    $formato = $compacta ? 'H:i' : 'd/m/Y H:i';
@endphp
@if ($cambio)
    @if ($original)
        <span class="small text-body-secondary fw-normal"><span class="visually-hidden">{{ __('Programado') }}: </span><s>{{ $original->format($formato) }}</s></span>
    @endif
    <span class="fw-semibold text-warning-emphasis {{ $compacta ? 'd-block' : 'ms-1' }}">
        <span @class(['visually-hidden' => $compacta])>{{ __('Hora estimada') }}: </span>{{ $estimada->format($compacta && $original && ! $estimada->isSameDay($original) ? 'd/m H:i' : $formato) }}
    </span>
@else
    {{ $original?->format($formato) ?? '—' }}
@endif
