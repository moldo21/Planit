@extends('cabecera')

@section('contenido')
<div class="row justify-content-center">
    <div class="col-12 col-xl-11">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <h2 class="fw-bold mb-1">{{ __('Reserva #') }}{{ $reserva->id }}</h2>
                <p class="text-muted mb-0">{{ __('Localizador:') }} {{ $reserva->localizador }}</p>
            </div>
            <div class="d-flex gap-2">
                @if ($esSuperadmin)
                    <a href="{{ route('admin.reservas.edit', $reserva) }}" class="btn btn-outline-primary">{{ __('Editar reserva') }}</a>
                @endif
                <a href="{{ route('admin.reservas.index') }}" class="btn btn-outline-secondary">{{ __('Volver') }}</a>
            </div>
        </div>

        @if (session('exito'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('exito') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h5 class="fw-semibold mb-3">{{ __('Resumen de estado') }}</h5>
                <div class="row g-3">
                    <div class="col-12 col-md-3">
                        <small class="text-muted d-block">{{ __('Estado reserva') }}</small>
                        <span class="badge text-bg-secondary">{{ \App\Support\Formato::estado($reserva->estado) }}</span>
                    </div>
                    <div class="col-12 col-md-3">
                        <small class="text-muted d-block">{{ __('Estado check-in') }}</small>
                        <x-estado-checkin :reserva="$reserva" />
                    </div>
                    <div class="col-12 col-md-3">
                        <small class="text-muted d-block">{{ __('Salida') }}</small>
                        <x-hora-vuelo :vuelo="$reserva->vueloIda" tramo="salida" :alternativa="$reserva->fecha_salida" />
                    </div>
                    <div class="col-12 col-md-3">
                        <small class="text-muted d-block">{{ __('Llegada') }}</small>
                        <x-hora-vuelo :vuelo="$reserva->vueloIda" tramo="llegada" :alternativa="$reserva->fecha_llegada" />
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mb-4">
            <div class="card-body">
                <h5 class="fw-semibold mb-3">{{ __('Vuelos asociados') }}</h5>
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <small class="text-muted d-block">{{ __('Vuelo de ida') }}</small>
                        @if ($reserva->vueloIda)
                            <span>
                                @if(isset($reserva->vueloIda->numero_vuelo)){{ $reserva->vueloIda->numero_vuelo }}@else {{ __('N/D') }} @endif -
                                @if(isset($reserva->vueloIda->origen)){{ \App\Support\CityName::label($reserva->vueloIda->origen) }}@else {{ __('N/D') }} @endif → @if(isset($reserva->vueloIda->destino)){{ \App\Support\CityName::label($reserva->vueloIda->destino) }}@else {{ __('N/D') }} @endif
                            </span>
                            <x-estado-vuelo :vuelo="$reserva->vueloIda" />
                            <x-motivo-vuelo :vuelo="$reserva->vueloIda" />
                        @else
                            <span>-</span>
                        @endif
                    </div>
                    <div class="col-12 col-md-6">
                        <small class="text-muted d-block">{{ __('Vuelo de vuelta') }}</small>
                        @if ($reserva->vueloVuelta)
                            <span>
                                @if(isset($reserva->vueloVuelta->numero_vuelo)){{ $reserva->vueloVuelta->numero_vuelo }}@else {{ __('N/D') }} @endif -
                                @if(isset($reserva->vueloVuelta->origen)){{ \App\Support\CityName::label($reserva->vueloVuelta->origen) }}@else {{ __('N/D') }} @endif → @if(isset($reserva->vueloVuelta->destino)){{ \App\Support\CityName::label($reserva->vueloVuelta->destino) }}@else {{ __('N/D') }} @endif
                            </span>
                            <x-estado-vuelo :vuelo="$reserva->vueloVuelta" />
                            <x-motivo-vuelo :vuelo="$reserva->vueloVuelta" />
                        @else
                            <span>-</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <h5 class="fw-semibold mb-0">{{ __('Información de pasajeros') }}</h5>
                    <span class="badge text-bg-dark">{{ __('Datos protegidos') }}</span>
                </div>

                @if ($pasajeros->isEmpty())
                    <div class="alert alert-info mb-0">{{ __('No hay pasajeros asociados a esta reserva.') }}</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-striped align-middle mb-0">
                            <thead>
                            <tr>
                                <th>{{ __('Origen de dato') }}</th>
                                <th>{{ __('Nombre') }}</th>
                                <th>{{ __('Apellidos') }}</th>
                                <th>{{ __('Documento') }}</th>
                                <th>{{ __('Fecha nacimiento') }}</th>
                                <th>Check-in</th>
                                <th>{{ __('Asiento') }}</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($pasajeros as $pasajero)
                                <tr>
                                    <td>{{ $pasajero['fuente'] }}</td>
                                    <td>{{ $pasajero['nombre'] }}</td>
                                    <td>{{ $pasajero['apellidos'] }}</td>
                                    <td>{{ $pasajero['documento'] }}</td>
                                    <td>@if(isset($pasajero['fecha_nacimiento'])){{ $pasajero['fecha_nacimiento'] }}@else - @endif</td>
                                    <td>
                                        @if ($pasajero['checkin_completado'])
                                            <span class="badge text-bg-success">{{ __('Completado') }}</span>
                                        @else
                                            <span class="badge text-bg-warning">{{ __('Pendiente') }}</span>
                                        @endif
                                    </td>
                                    <td>@if(isset($pasajero['asiento'])){{ $pasajero['asiento'] }}@else - @endif</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="card border-0 shadow-sm mt-4">
            <div class="card-body">
                <x-pagos-reserva :reserva="$reserva" :administracion="true" />

                <h5 class="fw-semibold mt-4 mb-3" id="historial-pagos">{{ __('Historial de pagos') }}</h5>
                @if ($reserva->pagos->isEmpty())
                    <p class="text-muted mb-0">{{ __('No hay pagos registrados para esta reserva.') }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-striped align-middle mb-0" aria-labelledby="historial-pagos">
                            <thead>
                                <tr>
                                    <th scope="col">ID</th>
                                    <th scope="col">{{ __('Concepto') }}</th>
                                    <th scope="col">{{ __('Fecha y hora') }}</th>
                                    <th scope="col">{{ __('Método') }}</th>
                                    <th scope="col" class="text-end">{{ __('Importe') }}</th>
                                    <th scope="col" class="text-center">{{ __('Estado') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($reserva->pagos as $pago)
                                    <tr>
                                        <th scope="row">#{{ $pago->id }}</th>
                                        <td>{{ $pago->concepto === \App\Models\Pago::EXTRAS_CHECKIN ? __('Extras del check-in') : __('Compra inicial') }}</td>
                                        <td class="text-nowrap">{{ $pago->fecha_pago?->format('d/m/Y H:i') ?? '—' }}</td>
                                        <td>{{ $pago->metodo === 'paypal' ? 'PayPal' : __('Tarjeta') }}</td>
                                        <td class="text-end text-nowrap">{{ \App\Support\Formato::euros($pago->cantidad) }}</td>
                                        <td class="text-center">
                                            <span @class([
                                                'badge',
                                                'text-bg-success' => $pago->estado === 'completado',
                                                'text-bg-warning' => $pago->estado === 'pendiente',
                                                'text-bg-danger' => $pago->estado === 'fallido',
                                            ])>{{ \App\Support\Formato::estado($pago->estado) }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
