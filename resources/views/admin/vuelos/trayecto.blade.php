@php
    $bloqueado = $bloquearRuta ?? false;
    $origen = $vuelo->origen_ciudad_id ?? '';
    $destino = $vuelo->destino_ciudad_id ?? '';
    $salida = isset($vuelo) ? $vuelo->fecha_salida?->format('Y-m-d\TH:i') : '';
    $llegada = isset($vuelo) ? $vuelo->fecha_llegada?->format('Y-m-d\TH:i') : '';
@endphp
@foreach(['origen_ciudad_id' => [$origen, __('Ciudad origen'), __('Selecciona origen')], 'destino_ciudad_id' => [$destino, __('Ciudad destino'), __('Selecciona destino')]] as $campo => [$actual, $titulo, $texto])
    <div class="col-12 col-md-6">
        <label class="form-label" for="{{ $campo }}">{{ $titulo }}</label>
        <select class="form-select" id="{{ $campo }}" name="{{ $campo }}" required @disabled($bloqueado)
            data-actual="{{ $actual }}" data-inicial="{{ $bloqueado ? $actual : old($campo, $actual) }}">
            <option value="">{{ $texto }}</option>
        </select>
        @if($bloqueado)
            <input type="hidden" name="{{ $campo }}" value="{{ $actual }}">
        @endif
    </div>
@endforeach
<div class="col-12" id="datos-ruta" data-rutas="{{ json_encode($opciones) }}" data-inactiva="{{ __('Inactiva') }}" hidden>
    <div class="d-flex flex-wrap gap-3 bg-light rounded p-3" role="status">
        <span><i class="bi bi-signpost-split me-1"></i>{{ __('Distancia') }}: <strong id="distancia-ruta"></strong></span>
        <span><i class="bi bi-clock me-1"></i>{{ __('Duración estimada') }}: <strong id="duracion-ruta"></strong></span>
    </div>
</div>
<div class="col-12 col-md-6">
    <label class="form-label" for="fecha_salida">{{ __('Fecha y hora de salida') }}</label>
    <input type="datetime-local" class="form-control" id="fecha_salida" name="fecha_salida"
        value="{{ old('fecha_salida', $salida) }}" data-actual="{{ $salida }}" min="{{ $minFechaHora }}" required>
</div>
<div class="col-12 col-md-6">
    <label class="form-label" for="fecha_llegada">{{ __('Fecha y hora de llegada') }}</label>
    <input type="datetime-local" class="form-control" id="fecha_llegada" name="fecha_llegada"
        value="{{ old('fecha_llegada', $llegada) }}" data-actual="{{ $llegada }}" readonly>
    <div class="form-text" id="ayuda-llegada">{{ __('La llegada se calcula a partir de la salida y la duración de la ruta.') }}</div>
</div>
@push('scripts')
    <script src="{{ asset('js/admin-trayecto.js') }}" defer></script>
@endpush
