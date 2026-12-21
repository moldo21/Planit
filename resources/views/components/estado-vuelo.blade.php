@props(['codigo' => null, 'vuelo' => null])
@php
    $codigo ??= $vuelo->estado_visible ?? app(\App\Services\EstadoVueloService::class)->resolver($vuelo);
    [$icono, $color] = match ($codigo) {
        'programado' => ['calendar-check', 'success'],
        'embarcando' => ['people', 'info'],
        'en_vuelo' => ['airplane', 'primary'],
        'retrasado' => ['clock-history', 'warning'],
        'aterrizado' => ['check-circle', 'secondary'],
        'cancelado' => ['x-circle', 'danger'],
        default => ['info-circle', 'secondary'],
    };
@endphp
<span class="badge rounded-pill d-inline-flex align-items-center gap-2 px-3 py-2 bg-{{ $color }}-subtle text-{{ $color }}-emphasis border border-{{ $color }}-subtle">
    <i class="bi bi-{{ $icono }}" aria-hidden="true"></i>{{ \App\Support\Formato::estado($codigo) }}
</span>
