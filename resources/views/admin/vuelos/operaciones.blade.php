@extends('cabecera')

@section('contenido')
<div class="mx-auto col-12 col-xl-10">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                <h2 class="fw-bold mb-0">{{ __('Vuelo') }} {{ $vuelo->numero_vuelo ?? $vuelo->codigo ?? '#'.$vuelo->id }}</h2>
                <x-estado-vuelo :codigo="$estado" />
            </div>
            <p class="text-muted mb-0">{{ \App\Support\CityName::label($vuelo->origen) }} → {{ \App\Support\CityName::label($vuelo->destino) }}</p>
        </div>
        <div>@include('admin.vuelos.avion')</div>
        <a class="btn btn-outline-secondary" href="{{ route('admin.vuelos.index') }}">{{ __('Volver') }}</a>
    </div>
    @if (session('exito'))
        <div role="status" class="alert alert-success">{{ session('exito') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    <section class="card shadow-sm border-0 mb-4">
        <div class="card-body p-4">
            <h5 class="fw-semibold">{{ __('Horarios') }} · {{ config('app.timezone') }}</h5>
            <div class="table-responsive">
                <table class="table align-middle text-nowrap mb-0">
                    <thead><tr><th>{{ __('Horario') }}</th><th>{{ __('Salida') }}</th><th>{{ __('Llegada') }}</th></tr></thead>
                    <tbody>
                        @foreach ([
                            [__('Programado'), $vuelo->hora_salida_programada ?? $vuelo->fecha_salida, $vuelo->llegadaProgramada()],
                            [__('Estimado'), $vuelo->hora_salida_estimada, $vuelo->hora_llegada_estimada],
                            [__('Real'), $vuelo->hora_salida_real, $vuelo->hora_llegada_real],
                        ] as [$titulo, $salida, $llegada])
                            <tr><th scope="row">{{ $titulo }}</th><td>{{ $salida?->format('d/m/Y H:i') ?? '—' }}</td><td>{{ $llegada?->format('d/m/Y H:i') ?? '—' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($estado === 'cancelado')
                <x-motivo-vuelo :vuelo="$vuelo" />
            @endif
        </div>
    </section>
    @if ($acciones)
        <section class="card shadow-sm border-0">
            <div class="card-body p-4">
                <h5 class="fw-semibold mb-3">{{ __('Operaciones') }}</h5>
                @foreach (['embarcando' => __('Iniciar embarque'), 'en_vuelo' => __('Registrar despegue'), 'aterrizado' => __('Registrar aterrizaje')] as $codigo => $titulo)
                    @continue(! in_array($codigo, $acciones, true))
                    <form method="POST" action="{{ route('admin.vuelos.estado', $vuelo) }}"
                          onsubmit="return confirm(@js(__('¿Confirmas esta operación?')))">
                        @csrf
                        @method('PATCH')
                        <button class="btn btn-primary" name="estado" value="{{ $codigo }}">{{ $titulo }}</button>
                    </form>
                @endforeach
                @if (in_array('retrasado', $acciones, true))
                    <details class="border-top mt-4 pt-3" @if(old('estado') === 'retrasado') open @endif>
                        <summary class="fw-semibold">{{ $estado === 'retrasado' ? __('Modificar retraso') : __('Comunicar retraso') }}</summary>
                        <form method="POST" action="{{ route('admin.vuelos.estado', $vuelo) }}" class="row g-3 mt-1">
                            @csrf
                            @method('PATCH')
                            @foreach (['hora_salida_estimada' => __('Salida estimada'), 'hora_llegada_estimada' => __('Llegada estimada')] as $campo => $texto)
                                <div class="col-md-6">
                                    <label for="{{ $campo }}" class="form-label">{{ $texto }}</label>
                                    <input type="datetime-local" class="form-control" id="{{ $campo }}" name="{{ $campo }}" required
                                           min="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old($campo, $vuelo->$campo?->format('Y-m-d\TH:i')) }}">
                                </div>
                            @endforeach
                            <div><button class="btn btn-primary" name="estado" value="retrasado">{{ __('Guardar previsión') }}</button></div>
                        </form>
                    </details>
                @endif
                @if (in_array('cancelado', $acciones, true))
                    <details class="border-top mt-3 pt-3" @if(old('estado') === 'cancelado') open @endif>
                        <summary class="fw-semibold text-danger">{{ __('Cancelar vuelo') }}</summary>
                        <form method="POST" action="{{ route('admin.vuelos.estado', $vuelo) }}" class="mt-3"
                              onsubmit="return confirm(@js(__('¿Confirmas la cancelación de este vuelo?')))">
                            @csrf
                            @method('PATCH')
                            <p class="text-muted">{{ __('Se cerrará la venta. Las reservas y los pagos se gestionan por separado.') }}</p>
                            <label for="motivo" class="form-label">{{ __('Motivo de cancelación') }}</label>
                            <textarea id="motivo" name="motivo_cancelacion" class="form-control mb-3" maxlength="255" required>{{ old('motivo_cancelacion') }}</textarea>
                            <button class="btn btn-danger" name="estado" value="cancelado">{{ __('Confirmar cancelación') }}</button>
                        </form>
                    </details>
                @endif
            </div>
        </section>
    @endif
</div>
@endsection
