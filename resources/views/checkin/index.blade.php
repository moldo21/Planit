@extends('cabecera')

@push('styles')
    <link href="{{ asset('css/checkin-index.css') }}" rel="stylesheet">
@endpush

@push('scripts')
    <script src="{{ asset('js/checkin-index.js') }}?v={{ filemtime(public_path('js/checkin-index.js')) }}"></script>
@endpush

@section('contenido')

<div class="row justify-content-center">
    <div class="col-12 col-xl-11 checkin-shell">
        @php
            if (Auth::check()) {
                $volverUrl = route('mis-reservas.index', ['tab' => 'proximas']);
            } else {
                $volverUrl = route('mis-viajes.index', [
                    'localizador' => request('localizador'),
                    'email_contacto' => request('email_contacto'),
                ]);
            }
        @endphp

        <div class="mb-4 checkin-hero">
            <h2 class="fw-bold mb-1">
                <i class="bi bi-clipboard-check me-2 text-primary"></i>{{ __('Check-in online') }}
            </h2>
            <p class="text-muted mb-1">
                {{ \App\Support\CityName::label($reserva->origen) }}
                <i class="bi bi-arrow-right mx-1 text-primary"></i>
                {{ \App\Support\CityName::label($reserva->destino) }} -
                <x-hora-vuelo :vuelo="$reserva->vueloIda" tramo="salida" :alternativa="$reserva->fecha_salida" />
            </p>
            <div class="checkin-route-meta">
                @if ($reserva->vueloIda)
                    <x-estado-vuelo :vuelo="$reserva->vueloIda" />
                @endif
                <span class="checkin-chip"><i class="bi bi-upc-scan"></i>{{ __('Localizador:') }} {{ $reserva->localizador }}</span>
                <span class="checkin-chip"><i class="bi bi-stars"></i>{{ $planNombre }}</span>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        <div class="wizard-steps" id="wizard-steps">
            <div class="wizard-step activo" aria-current="step" data-step="1">{{ __('1. Datos') }}</div>
            <div class="wizard-step" data-step="2">{{ __('2. Asientos') }}</div>
            <div class="wizard-step" data-step="3">{{ __('3. Equipaje') }}</div>
            <div class="wizard-step" data-step="4">{{ __('4. Resumen') }}</div>
            <div class="wizard-step" data-step="5">{{ __('5. Confirmación') }}</div>
        </div>

        @php
            if (Auth::check()) {
                $rutaCheckin = 'checkin.store';
            } else {
                $rutaCheckin = 'checkin.store.invitado';
            }

            $asientoIncluidoData = '0';
            if ($reserva->asientosIncluidosEnPlan()) {
                $asientoIncluidoData = '1';
            }
        @endphp
        <form method="POST" action="{{ route($rutaCheckin, $reserva) }}" id="form-checkin" data-precio-maleta="{{ $precioMaleta }}" data-locale="{{ app()->getLocale() }}" novalidate data-initial-step="{{ session('checkin_step', 1) }}" data-asiento-incluido-plan="{{ $asientoIncluidoData }}">
            @csrf

            @unless(Auth::check())
                <input type="hidden" name="localizador" value="{{ request('localizador') }}">
                <input type="hidden" name="email_contacto" value="{{ request('email_contacto') }}">
            @endunless

            <section class="wizard-panel activo" data-step="1">
                <div class="alert alert-info mb-4">
                    <i class="bi bi-card-checklist me-2"></i>
                    {{ $documentacionMensaje }}
                </div>

                <div id="datos-validacion-error" class="alert alert-danger d-none" role="alert">
                    {{ __('Debes completar todos los campos obligatorios de datos antes de continuar a asientos.') }}
                </div>

                @foreach ($pasajeros as $pasajero)
                    @php
                        $k = "pasajero_{$pasajero->id}";
                    @endphp
                    <div class="pasajero-card p-4 mb-3">
                        <h5 class="fw-bold mb-3">{{ __('Pasajero') }} {{ $loop->iteration }}: {{ $pasajero->nombre }} {{ $pasajero->apellidos }}</h5>
                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label for="{{ $k }}_nombre" class="form-label fw-semibold">{{ __('Nombre *') }}</label>
                                <input type="text" class="form-control @error("{$k}.nombre") is-invalid @enderror"
                                       id="{{ $k }}_nombre" name="{{ $k }}[nombre]" value="{{ old("{$k}.nombre", $pasajero->nombre) }}" required maxlength="100">
                                @error("{$k}.nombre") <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="{{ $k }}_apellidos" class="form-label fw-semibold">{{ __('Apellidos *') }}</label>
                                <input type="text" class="form-control @error("{$k}.apellidos") is-invalid @enderror"
                                       id="{{ $k }}_apellidos" name="{{ $k }}[apellidos]" value="{{ old("{$k}.apellidos", $pasajero->apellidos) }}" required maxlength="150">
                                @error("{$k}.apellidos") <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12 col-md-4">
                                <label for="{{ $k }}_fecha_nacimiento" class="form-label fw-semibold">{{ __('Fecha de nacimiento *') }}</label>
                                <input type="date" class="form-control @error("{$k}.fecha_nacimiento") is-invalid @enderror"
                                       id="{{ $k }}_fecha_nacimiento" name="{{ $k }}[fecha_nacimiento]"
                                       value="{{ old("{$k}.fecha_nacimiento", optional($pasajero->fecha_nacimiento)->format('Y-m-d')) }}"
                                       max="{{ now()->format('Y-m-d') }}" required>
                                @error("{$k}.fecha_nacimiento") <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12 col-md-4">
                                <label for="{{ $k }}_tipo_documento" class="form-label fw-semibold">{{ __('Tipo de documento *') }}</label>
                                <select class="form-select @error("{$k}.tipo_documento") is-invalid @enderror"
                                        id="{{ $k }}_tipo_documento" name="{{ $k }}[tipo_documento]" required>
                                    <option value="">{{ __('Seleccionar...') }}</option>
                                    @foreach ($tiposDocumentoPermitidos as $tipoDoc)
                                        <option value="{{ $tipoDoc }}" @selected(old("{$k}.tipo_documento") === $tipoDoc)>{{ $tipoDoc }}</option>
                                    @endforeach
                                </select>
                                @error("{$k}.tipo_documento") <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12 col-md-4">
                                <label for="{{ $k }}_numero_documento" class="form-label fw-semibold">{{ __('Número de documento *') }}</label>
                                <input type="text" class="form-control @error("{$k}.numero_documento") is-invalid @enderror"
                                       id="{{ $k }}_numero_documento" name="{{ $k }}[numero_documento]"
                                       value="{{ old("{$k}.numero_documento") }}"
                                       maxlength="15" required style="text-transform:uppercase;" data-doc-input="1">
                                @error("{$k}.numero_documento") <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>
                @endforeach

                <div class="d-flex justify-content-end wizard-actions">
                    <button type="button" class="btn btn-primary wizard-next" data-go-step="2">{{ __('Continuar') }}</button>
                </div>
            </section>

            <section class="wizard-panel" data-step="2">
                @php
                    $pasajerosConAsiento = $pasajeros->filter(function ($pasajero) use ($reserva) {
                        if (is_null($pasajero->fecha_nacimiento) || is_null($reserva->fecha_salida)) {
                            return true;
                        }

                        return \Carbon\Carbon::parse($pasajero->fecha_nacimiento)
                            ->diffInYears(\Carbon\Carbon::parse($reserva->fecha_salida)) >= 2;
                    });
                    $primerPasajeroConAsiento = $pasajerosConAsiento->first();
                    $primerPasajeroConAsientoId = null;
                    if ($primerPasajeroConAsiento) {
                        $primerPasajeroConAsientoId = $primerPasajeroConAsiento->id;
                    }
                @endphp

                @if ($reserva->asientosIncluidosEnPlan())
                    <div class="alert alert-success mb-4">
                        <i class="bi bi-check-circle me-2"></i>
                        <strong>{{ __('Selección de asientos incluida en tu plan') }}</strong> {{ __('- En tu plan Planit Comfort, todos los asientos son gratis.') }}
                    </div>
                @else
                    <div class="alert alert-info mb-4">
                        <i class="bi bi-info-circle me-2"></i>
                        <strong>{{ __('Selección de asiento en Planit Easy') }}</strong> {{ __('El precio depende del tipo de asiento. La asignación automática es gratuita.') }}
                    </div>
                @endif

                <div class="row g-4">
                    <div class="col-12 col-lg-4">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body">
                                <h5 class="fw-bold mb-3">{{ __('Pasajeros de la reserva') }}</h5>
                                <p class="text-muted small mb-3">
                                    {{ __('Selecciona un pasajero y luego pulsa su asiento en el mapa.') }}
                                    @if (!$reserva->asientosIncluidosEnPlan())
                                        {{ __('Consulta el precio de cada categoría en el mapa.') }}
                                    @else
                                        {{ __('Los asientos están incluidos sin costo extra.') }}
                                    @endif
                                    {{ __('Si prefieres no pagar asiento, deja ese pasajero sin selección.') }}
                                </p>
                                <div class="d-grid gap-2">
                                    @foreach ($pasajeros as $pasajero)
                                        @php
                                            $esBebe = false;
                                            if (!is_null($pasajero->fecha_nacimiento) && !is_null($reserva->fecha_salida)) {
                                                $esBebe = \Carbon\Carbon::parse($pasajero->fecha_nacimiento)
                                                    ->diffInYears(\Carbon\Carbon::parse($reserva->fecha_salida)) < 2;
                                            }
                                        @endphp
                                        <button type="button"
                                                @class([
                                                    'btn text-start selector-pasajero-btn',
                                                    'btn-outline-primary' => !$esBebe,
                                                    'btn-outline-secondary' => $esBebe,
                                                    'activo' => !$esBebe && $pasajero->id === $primerPasajeroConAsientoId,
                                                ])
                                                data-pasajero-id="{{ $pasajero->id }}"
                                                data-pasajero-nombre="{{ trim($pasajero->nombre . ' ' . $pasajero->apellidos) }}"
                                                data-es-bebe="@if($esBebe)1@else 0 @endif"
                                                @disabled($esBebe)>
                                            {{ trim($pasajero->nombre . ' ' . $pasajero->apellidos) }}
                                            @if ($esBebe)
                                                <span class="d-block small text-muted">{{ __('Bebé: viaja en el regazo de uno de sus padres') }}</span>
                                            @endif
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-lg-8">
                        @if (is_null($primerPasajeroConAsientoId))
                            <div class="alert alert-info">
                                <i class="bi bi-info-circle me-2"></i>
                                {{ __('Todos los pasajeros de esta reserva son bebés. No se asignarán asientos y viajarán en el regazo de uno de sus padres.') }}
                            </div>
                        @endif

                        @foreach ($pasajeros as $pasajero)
                            @php
                                $k = "pasajero_{$pasajero->id}";
                                $esBebe = false;
                                if (!is_null($pasajero->fecha_nacimiento) && !is_null($reserva->fecha_salida)) {
                                    $esBebe = \Carbon\Carbon::parse($pasajero->fecha_nacimiento)
                                        ->diffInYears(\Carbon\Carbon::parse($reserva->fecha_salida)) < 2;
                                }
                                $asientoActual = old("{$k}.asiento_codigo", $pasajero->asiento_codigo);
                                if ($esBebe) {
                                    $asientoActual = '';
                                }

                                if ($esBebe) {
                                    $claseMapaPasajero = 'd-none';
                                    $claseBadgeAsiento = 'bg-info text-dark';
                                    $textoBadgeAsiento = __('Bebé: viaja en regazo, sin asiento asignado');
                                } elseif ($asientoActual) {
                                    $claseMapaPasajero = '';
                                    $claseBadgeAsiento = 'bg-primary';
                                    $textoBadgeAsiento = __('Asiento seleccionado: ') . $asientoActual;
                                } else {
                                    $claseMapaPasajero = 'd-none';
                                    $claseBadgeAsiento = 'bg-secondary';
                                    $textoBadgeAsiento = __('Sin asiento de pago seleccionado');
                                }
                                if (!$esBebe && $pasajero->id === $primerPasajeroConAsientoId) {
                                    $claseMapaPasajero = '';
                                }
                            @endphp

                            <div @class(['card border-0 shadow-sm mapa-pasajero', $claseMapaPasajero]) id="mapa-pasajero-{{ $pasajero->id }}">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                                        <h5 class="fw-bold mb-0">{{ __('Mapa de asientos -') }} {{ trim($pasajero->nombre . ' ' . $pasajero->apellidos) }}</h5>
                                    </div>

                                    <input type="hidden" name="{{ $k }}[asiento_codigo]" id="asiento-sel-{{ $pasajero->id }}" value="{{ $asientoActual }}" data-es-bebe="@if($esBebe)1@else 0 @endif">
                                    <div class="mb-3">
                                        <span class="badge {{ $claseBadgeAsiento }} px-3 py-2" aria-live="polite" id="asiento-badge-{{ $pasajero->id }}">
                                            {{ $textoBadgeAsiento }}
                                        </span>
                                    </div>

                                    @if ($esBebe)
                                        <div class="alert alert-info mb-0">
                                            <i class="bi bi-info-circle me-2"></i>
                                            {{ __('Este pasajero es un bebé y no puede ocupar asiento propio. Se embarca en el regazo de uno de sus padres.') }}
                                        </div>
                                    @else
                                        <div class="mb-3">
                                            <button type="button" class="btn btn-sm btn-outline-secondary limpiar-asiento-btn" data-pasajero-id="{{ $pasajero->id }}">
                                                {{ __('Continuar sin asiento de pago') }}
                                            </button>
                                        </div>

                                        <div class="asiento-leyenda">
                                            <span class="asiento-leyenda-item">
                                                <span class="asiento-leyenda-dot libre"></span>{{ __('Estándar') }} @if (! $reserva->asientosIncluidosEnPlan()) · {{ \App\Support\Formato::euros($preciosAsientos['estandar']) }}@endif
                                            </span>
                                            <span class="asiento-leyenda-item">
                                                <span class="asiento-leyenda-dot seleccionado"></span>{{ __('Seleccionado') }}
                                            </span>
                                            <span class="asiento-leyenda-item">
                                                <span class="asiento-leyenda-dot ocupado"></span>{{ __('Ya escogido') }}
                                            </span>
                                            <span class="asiento-leyenda-item">
                                                <span class="asiento-leyenda-dot tipo-planit_plus"></span>PlanIT+ @if (! $reserva->asientosIncluidosEnPlan()) · {{ \App\Support\Formato::euros($preciosAsientos['planit_plus']) }}@endif
                                            </span>
                                            <span class="asiento-leyenda-item">
                                                <span class="asiento-leyenda-dot tipo-planit_one"></span>PlanIT One @if (! $reserva->asientosIncluidosEnPlan()) · {{ \App\Support\Formato::euros($preciosAsientos['planit_one']) }}@endif
                                            </span>
                                            <span class="asiento-leyenda-item">
                                                <span class="asiento-leyenda-dot tipo-planit_space"></span>PlanIT Space @if (! $reserva->asientosIncluidosEnPlan()) · {{ \App\Support\Formato::euros($preciosAsientos['planit_space']) }}@endif
                                            </span>
                                        </div>

                                        <div class="asiento-avion-wrapper">
                                            <div class="asiento-grid" data-pasajero-id="{{ $pasajero->id }}">

                                            <div></div>
                                            @foreach (\App\Support\Cabina::COLUMNAS as $col)
                                                @if ($loop->index === intdiv($loop->count, 2))
                                                    <div></div>
                                                @endif
                                                <div class="asiento-col-header">{{ $col }}</div>
                                            @endforeach

                                            @foreach (range(1, \App\Support\Cabina::FILAS) as $fila)
                                                <div class="asiento-row-num">{{ $fila }}</div>
                                                @foreach (\App\Support\Cabina::COLUMNAS as $col)
                                                    @if ($loop->index === intdiv($loop->count, 2))
                                                        <div></div>
                                                    @endif
                                                    @php
                                                        $cod = $fila . $col;
                                                        if (isset($asientosMap[$cod])) {
                                                            $info = $asientosMap[$cod];
                                                        } else {
                                                            $info = ['estado' => 'ocupado', 'tipo' => 'estandar'];
                                                        }
                                                        $estado = $info['estado'];
                                                        $tipo = $info['tipo'];
                                                        $esMio = strtoupper($asientoActual) === $cod;
                                                        if ($esMio) {
                                                            $estadoBoton = 'seleccionado';
                                                        } else {
                                                            $estadoBoton = $estado;
                                                        }
                                                        $clases = 'asiento-btn ' . $estadoBoton . ' tipo-' . $tipo;
                                                        if (in_array($estado, ['ocupado'], true) && !$esMio) {
                                                            $deshabilitado = true;
                                                        } else {
                                                            $deshabilitado = false;
                                                        }
                                                    @endphp
                                                    <button type="button"
                                                            class="{{ $clases }}"
                                                            data-codigo="{{ $cod }}"
                                                            aria-label="{{ __('Asiento') }} {{ $cod }} · {{ \App\Support\Formato::euros($asientoIncluidoData === '1' ? 0 : $preciosAsientos[$tipo]) }}"
                                                            aria-pressed="{{ $estadoBoton === 'seleccionado' ? 'true' : 'false' }}"
                                                            data-precio="{{ $asientoIncluidoData === '1' ? 0 : $preciosAsientos[$tipo] }}"
                                                            data-estado="{{ $estadoBoton }}"
                                                            @disabled($deshabilitado)>
                                                        {{ $col }}
                                                    </button>
                                                @endforeach
                                            @endforeach
                                            </div>
                                        </div>
                                    @endif

                                    @error("{$k}.asiento_codigo")
                                        <div class="text-danger small mt-2">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="d-flex justify-content-between wizard-actions">
                    <button type="button" class="btn btn-outline-secondary wizard-prev" data-go-step="1">{{ __('Volver') }}</button>
                    <button type="button" class="btn btn-primary wizard-next" data-go-step="3">{{ __('Continuar') }}</button>
                </div>
            </section>

            <section class="wizard-panel" data-step="3">
                @include('checkin.equipaje')

                <div class="d-flex justify-content-between wizard-actions">
                    <button type="button" class="btn btn-outline-secondary wizard-prev" data-go-step="2">{{ __('Volver') }}</button>
                    <button type="button" class="btn btn-primary wizard-next" data-go-step="4">{{ __('Continuar') }}</button>
                </div>
            </section>

            <section class="wizard-panel" data-step="4">
                <div class="card border-0 shadow-sm">
                    <div class="card-body">
                        <h5 class="fw-bold mb-3">{{ __('Resumen de check-in') }}</h5>
                        @include('checkin.resumen-equipaje')
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-2">
                                <thead>
                                    <tr>
                                        <th>{{ __('Concepto') }}</th>
                                        <th class="text-end">{{ __('Importe') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>{{ __('Asientos seleccionados') }}</td>
                                        <td class="text-end" id="resumen-importe-asientos">{{ \App\Support\Formato::euros(0) }}</td>
                                    </tr>
                                    <tr>
                                        <td>{{ __('Maletas extra') }}</td>
                                        <td class="text-end" id="resumen-importe-maletas">{{ \App\Support\Formato::euros(0) }}</td>
                                    </tr>
                                    <tr class="fw-bold">
                                        <td>{{ __('Total extras a pagar') }}</td>
                                        <td class="text-end" id="resumen-importe-total">{{ \App\Support\Formato::euros(0) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between wizard-actions">
                    <button type="button" class="btn btn-outline-secondary wizard-prev" data-go-step="3">{{ __('Volver') }}</button>
                    <button type="button" class="btn btn-primary wizard-next" data-go-step="5">{{ __('Continuar') }}</button>
                </div>
            </section>

            <section class="wizard-panel" data-step="5">
                <div class="alert alert-success mb-4">
                    <h5 class="fw-bold mb-2"><i class="bi bi-check2-circle me-2"></i>{{ __('Confirmación final') }}</h5>
                    <p class="mb-1">{{ __('Se confirmará el check-in de todos los pasajeros de la reserva.') }}</p>
                    <p class="mb-0">{{ __('Si añadiste asientos seleccionados o maletas extra, el importe se reflejará como extras a pagar.') }}</p>
                </div>

                @include('checkin.resumen-equipaje')
                <div class="equipaje-fila fw-bold mb-3">
                    <span>{{ __('Total extras a pagar') }}</span>
                    <span data-total-checkin></span>
                </div>

                <div class="d-flex justify-content-between align-items-center wizard-actions">
                    <button type="button" class="btn btn-outline-secondary wizard-prev" data-go-step="4">{{ __('Volver') }}</button>
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-check2-circle me-2"></i>{{ __('Confirmar check-in') }}
                    </button>
                </div>
            </section>

            <div class="d-flex justify-content-start mt-3">
                <a href="{{ $volverUrl }}" class="btn btn-outline-secondary">
                    <i class="bi bi-box-arrow-left me-1"></i>{{ __('Salir') }}
                </a>
            </div>
        </form>
    </div>
</div>

@endsection
