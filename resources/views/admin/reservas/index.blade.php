@extends('cabecera')

@section('contenido')
<div class="row justify-content-center">
    <div class="col-12 col-xl-11">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
            <div>
                <h2 class="fw-bold mb-1">{{ __('Gestión de reservas') }}</h2>
                <p class="text-muted mb-0">{{ __('Supervisión operativa de reservas y estado de check-in.') }}</p>
            </div>
        </div>

        <div class="card mb-4 shadow-sm border-0">
            <div class="card-body">
                <form method="GET" action="{{ route('admin.reservas.index') }}" class="row g-3 align-items-end">
                    <div class="col-12 col-md-4">
                        <label for="localizador" class="form-label">{{ __('Localizador') }}</label>
                        <input type="search" id="localizador" name="localizador" class="form-control"
                            value="@if(isset($filtros['localizador'])){{ $filtros['localizador'] }}@endif" placeholder="{{ __('Ej: AB12CD') }}">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="estado" class="form-label">{{ __('Estado de reserva') }}</label>
                        <select id="estado" name="estado" class="form-select">
                            <option value="">{{ __('Todos') }}</option>
                            <option value="confirmada" @selected(isset($filtros['estado']) && $filtros['estado'] === 'confirmada')>{{ __('Confirmada') }}</option>
                            <option value="completada" @selected(isset($filtros['estado']) && $filtros['estado'] === 'completada')>{{ __('Completada') }}</option>
                            <option value="cancelada_usuario" @selected(isset($filtros['estado']) && $filtros['estado'] === 'cancelada_usuario')>{{ __('Cancelada por usuario') }}</option>
                            <option value="cancelada_aerolinea" @selected(isset($filtros['estado']) && $filtros['estado'] === 'cancelada_aerolinea')>{{ __('Cancelada por aerolínea') }}</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="checkin" class="form-label">{{ __('Estado de check-in') }}</label>
                        <select id="checkin" name="checkin" class="form-select">
                            <option value="">{{ __('Todos') }}</option>
                            <option value="completado" @selected(isset($filtros['checkin']) && $filtros['checkin'] === 'completado')>{{ __('Completado') }}</option>
                            <option value="pendiente" @selected(isset($filtros['checkin']) && $filtros['checkin'] === 'pendiente')>{{ __('Pendiente') }}</option>
                        </select>
                    </div>
                    <div class="col-12 d-flex justify-content-end gap-2">
                        <button type="submit" class="btn btn-primary">{{ __('Filtrar') }}</button>
                        <a href="{{ route('admin.reservas.index') }}" class="btn btn-outline-secondary">{{ __('Limpiar') }}</a>
                    </div>
                </form>
            </div>
        </div>

        @if ($reservas->isEmpty())
            <div class="alert alert-info">{{ __('No hay reservas con los filtros aplicados.') }}</div>
        @else
            <div class="table-responsive" role="region" tabindex="0" aria-label="{{ __('Gestión de reservas') }}">
                <table class="table table-striped table-hover align-middle">
                    <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">{{ __('Localizador') }}</th>
                        <th scope="col">{{ __('Estado reserva') }}</th>
                        <th scope="col">{{ __('Estado check-in') }}</th>
                        <th scope="col">{{ __('Salida') }}</th>
                        <th scope="col">{{ __('Llegada') }}</th>
                        <th scope="col" class="text-end">{{ __('Acciones') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($reservas as $reserva)
                        <tr>
                            <td>{{ $reserva->id }}</td>
                            <td>{{ $reserva->localizador }}</td>
                            <td>
                                <span class="badge text-bg-secondary">{{ \App\Support\Formato::estado($reserva->estado) }}</span>
                            </td>
                            <td>
                                <x-estado-checkin :reserva="$reserva" />
                            </td>
                            <td><x-hora-vuelo :vuelo="$reserva->vueloIda" tramo="salida" :alternativa="$reserva->fecha_salida" /></td>
                            <td><x-hora-vuelo :vuelo="$reserva->vueloIda" tramo="llegada" :alternativa="$reserva->fecha_llegada" /></td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <a href="{{ route('admin.reservas.show', $reserva) }}" class="btn btn-sm btn-outline-primary">
                                        {{ __('Ver detalle') }}
                                    </a>
                                    @if ($esSuperadmin)
                                        <a href="{{ route('admin.reservas.edit', $reserva) }}" class="btn btn-sm btn-outline-secondary">
                                            {{ __('Editar') }}
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="d-flex justify-content-center mt-3">
                {{ $reservas->onEachSide(1)->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </div>
</div>
@endsection
