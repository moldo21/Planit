@props(['reserva'])

@php
    $eventos = $reserva->checkinEventos->keyBy('reserva_pasajero_id');
    $incluidos = $reserva->asientosIncluidosEnPlan();
    $asignados = $reserva->pasajeros->filter(fn ($p) => filled($p->asiento_codigo))->count();
@endphp

<section class="servicio-reserva small" aria-label="{{ __('Asientos de la reserva') }}">
    <div class="servicio-cabecera">
        <strong><i class="bi bi-grid-3x3-gap text-primary me-2" aria-hidden="true"></i> {{ __('Asientos de la reserva') }}</strong>
        <span class="servicio-total">{{ __('Asientos asignados') }}: <strong>{{ $asignados }}</strong></span>
    </div>
    @if ($reserva->pasajeros->isEmpty())
        <p class="mb-0">{{ __('Sin pasajeros registrados.') }}</p>
    @else
        <table class="servicio-desglose" aria-label="{{ __('Asientos por pasajero') }}">
            <thead>
                <tr>
                    <th scope="col">{{ __('Pasajero') }}</th>
                    <th scope="col">{{ __('Asiento') }}</th>
                    <th scope="col">{{ __('Asignación') }}</th>
                    <th scope="col">{{ __('Coste adicional') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($reserva->pasajeros as $pasajero)
                    @php
                        $meta = $eventos->get($pasajero->id)?->meta ?? [];
                        $origen = $meta['asiento_origen'] ?? null;
                        $codigo = $pasajero->asiento_codigo;
                        $seleccionIncluida = $meta['seleccion_incluida_en_plan'] ?? $incluidos;
                        // En Comfort, los eventos antiguos también marcaban como automáticas las elecciones manuales.
                        $automatica = $origen === 'asignacion_automatica'
                            && (! $seleccionIncluida || isset($meta['seleccion_incluida_en_plan']));
                        $regazo = ! $codigo && ($origen === 'sin_asiento_bebe' || ($pasajero->fecha_nacimiento && $reserva->fecha_salida && $pasajero->fecha_nacimiento->diffInYears($reserva->fecha_salida) < 2));
                        $asignacion = match (true) {
                            $regazo => __('En el regazo'),
                            ! $codigo => __('Pendiente de asignación.'),
                            $origen === 'seleccionado' => __('Seleccionado'),
                            $automatica => __('Automática'),
                            default => __('Asignado'),
                        };
                        $coste = match (true) {
                            $regazo => __('Sin coste'),
                            ! $codigo => '—',
                            $automatica => __('Sin coste'),
                            $seleccionIncluida => __('Incluido en tu plan'),
                            $origen === 'seleccionado' => isset($meta['importe_asiento'])
                                ? \App\Support\Formato::euros($meta['importe_asiento'])
                                : __('Con suplemento'),
                            default => '—',
                        };
                    @endphp
                    <tr>
                        <th scope="row">{{ $pasajero->nombre }} {{ $pasajero->apellidos }}</th>
                        <td>
                            <span class="servicio-etiqueta" aria-hidden="true" hidden>{{ __('Asiento') }}</span>
                            <strong class="text-primary">{{ $codigo ?: '—' }}</strong>
                        </td>
                        <td>
                            <span class="servicio-etiqueta" aria-hidden="true" hidden>{{ __('Asignación') }}</span>
                            <span>{{ $asignacion }}</span>
                        </td>
                        <td>
                            <span class="servicio-etiqueta" aria-hidden="true" hidden>{{ __('Coste adicional') }}</span>
                            <span>{{ $coste }}</span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
