@php
    $ruta = $vuelo->ruta;
    $origen = $ruta?->aeropuertoOrigen;
    $destino = $ruta?->aeropuertoDestino;
    $salida = $vuelo->hora_salida_programada ?? $vuelo->fecha_salida;
    $llegada = $vuelo->llegadaProgramada();
    $minutos = $salida && $llegada && $llegada->gt($salida)
        ? (int) $salida->diffInMinutes($llegada)
        : $ruta?->duracion_estimada;
@endphp
<article class="card shadow-sm border-0" aria-labelledby="vuelo-{{ $vuelo->id }}">
    <div class="card-body p-3 p-md-4">
        <header class="d-flex align-items-center flex-wrap gap-2 mb-3">
            <h3 id="vuelo-{{ $vuelo->id }}" class="h5 fw-bold mb-0 me-1">
                <span class="visually-hidden">{{ __('Vuelo') }}</span>
                {{ $vuelo->numero_vuelo ?? $vuelo->codigo ?? '#'.$vuelo->id }}
            </h3>
            <x-estado-vuelo :codigo="$vuelo->estado_visible" />
            @if($ruta)
                <a class="ms-sm-auto small fw-semibold" href="{{ route('admin.rutas.index', ['ruta_id' => $ruta->id]) }}">
                    {{ __('Ruta #:id', ['id' => $ruta->id]) }} <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                </a>
                @unless($ruta->estado)
                    <span class="badge text-bg-secondary">{{ __('Ruta inactiva') }}</span>
                @endunless
            @endif
        </header>
        <div class="row g-3 align-items-start">
            <div class="col-12 col-lg-6">
                <div class="d-flex align-items-baseline gap-2 flex-wrap fw-semibold">
                    <span>{{ \App\Support\CityName::label($vuelo->ciudadOrigen?->nombre ?? $origen?->ciudad ?? $vuelo->origen) }}
                        <span class="text-primary">{{ $origen?->codigo_iata }}</span></span>
                    <span aria-hidden="true">→</span>
                    <span>{{ \App\Support\CityName::label($vuelo->ciudadDestino?->nombre ?? $destino?->ciudad ?? $vuelo->destino) }}
                        <span class="text-primary">{{ $destino?->codigo_iata }}</span></span>
                </div>
                <div class="small text-muted d-flex flex-wrap gap-3 mt-1">
                    <span><i class="bi bi-clock me-1" aria-hidden="true"></i><span class="visually-hidden">{{ __('Duración programada') }}:</span>
                        {{ $minutos ? intdiv($minutos, 60).' h '.($minutos % 60).' min' : '—' }}</span>
                    <span><i class="bi bi-signpost-split me-1" aria-hidden="true"></i><span class="visually-hidden">{{ __('Distancia') }}:</span>
                        {{ $ruta?->distancia_km !== null ? round($ruta->distancia_km).' km' : '—' }}</span>
                </div>
            </div>
            <div class="col-6 col-lg-3">
                <small class="d-block text-muted">{{ __('Salida') }}</small>
                <x-hora-vuelo :vuelo="$vuelo" tramo="salida" />
            </div>
            <div class="col-6 col-lg-3">
                <small class="d-block text-muted">{{ __('Llegada') }}</small>
                <x-hora-vuelo :vuelo="$vuelo" tramo="llegada" />
            </div>
        </div>
        <div class="row g-3 align-items-center mt-1">
            <div class="col-12 col-sm-6 col-lg-3">
                <small class="d-block text-muted">{{ __('Avión') }}</small>
                @include('admin.vuelos.avion')
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                @php
                    $capacidad = $vuelo->avion?->tipoAvion?->capacidad_pasajeros ?: \App\Support\Cabina::capacidad();
                    $vendidas = (int) $vuelo->vendidas;
                    $porcentaje = min(100, round(100 * $vendidas / $capacidad));
                @endphp
                <small class="d-block text-muted">{{ __('Ocupación') }}</small>
                <div class="small">{{ __('Vendidas') }}: {{ $vendidas }}/{{ $capacidad }}</div>
                <div class="progress my-1" style="height: .45rem" role="progressbar" aria-label="{{ __('Ocupación') }}" aria-valuenow="{{ $porcentaje }}" aria-valuemin="0" aria-valuemax="100">
                    <div class="progress-bar" style="width: {{ $porcentaje }}%"></div>
                </div>
                <small>{{ $porcentaje }}% · {{ __('Libres') }}: {{ $vuelo->asientos_disponibles }}</small>
            </div>
            <div class="col-6 col-lg-3">
                <small class="d-block text-muted">{{ __('Precio') }}</small>
                <strong>{{ \App\Support\Formato::euros((float) $vuelo->precio) }}</strong>
            </div>
            <div class="col-6 col-lg-3">
                <small class="d-block text-muted">{{ __('Activo') }}</small>
                <span class="badge {{ $vuelo->activo ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $vuelo->activo ? __('Sí') : __('No') }}</span>
            </div>
        </div>
        <div class="d-flex flex-wrap justify-content-sm-end gap-2 border-top mt-3 pt-3" role="group" aria-label="{{ __('Acciones') }}">
            <a href="{{ route('admin.vuelos.operaciones', $vuelo) }}" class="btn btn-sm btn-primary">
                {{ __('Operaciones') }}
            </a>
            @if (! in_array($vuelo->estado_visible, ['en_vuelo', 'aterrizado', 'cancelado'], true))
                <a href="{{ route('admin.vuelos.edit', $vuelo) }}" class="btn btn-sm btn-outline-primary">
                    {{ __('Editar') }}
                </a>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal"
                    data-bs-target="#horariosModal{{ $vuelo->id }}">
                    {{ __('Horarios') }}
                </button>
                <form method="POST" action="{{ route('admin.vuelos.destroy', $vuelo) }}"
                    onsubmit="return confirm(@js(__('¿Seguro que deseas eliminar este vuelo?')));">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger">{{ __('Eliminar') }}</button>
                </form>
            @endif
        </div>
    </div>
</article>
