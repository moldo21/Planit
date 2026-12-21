@props(['reserva', 'administracion' => false])
@inject('pagos', 'App\Services\ResumenPagosService')
@php($resumen = $pagos->resumir($reserva))

<section @class(['servicio-reserva small' => ! $administracion]) aria-label="{{ __('Resumen de pagos') }}">
    <div class="{{ $administracion ? 'h5 mb-3' : 'servicio-cabecera' }}">
        <strong><i class="bi bi-credit-card text-primary me-2" aria-hidden="true"></i> {{ __('Resumen de pagos') }}</strong>
    </div>
    @if($resumen['sinCompra'])
        @if($reserva->precio_total !== null)
            <div class="d-flex justify-content-between gap-3 mb-1">
                <span>{{ __('Importe de la reserva') }} · {{ $reserva->nombrePlanTarifa() }}</span>
                <strong class="text-nowrap">{{ \App\Support\Formato::euros($reserva->precio_total) }}</strong>
            </div>
        @endif
        <p class="text-muted mb-2">{{ __('No consta un pago confirmado de la compra inicial.') }}</p>
    @endif
    @if($resumen['total'] !== null)
        <table class="{{ $administracion ? 'table table-sm align-middle mb-0' : 'servicio-desglose pagos-desglose' }}" aria-label="{{ __('Resumen de pagos') }}">
            <thead>
                <tr>
                    <th scope="col">{{ __('Concepto') }}</th>
                    <th scope="col" class="text-end">{{ __('Importe') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($resumen['filas'] as [$concepto, $detalle, $importe])
                    <tr>
                        <th scope="row">{{ $concepto }}@if($detalle) <span class="fw-normal">· {{ $detalle }}</span>@endif</th>
                        <td class="text-end text-nowrap">{{ \App\Support\Formato::euros($importe) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row">{{ __('Total pagado') }}</th>
                    <td class="text-end text-nowrap fw-bold">{{ \App\Support\Formato::euros($resumen['total']) }}</td>
                </tr>
            </tfoot>
        </table>
    @elseif ($administracion && $reserva->pagos->isNotEmpty())
        <div class="d-flex justify-content-between gap-3 fw-bold">
            <span>{{ __('Total pagado') }}</span>
            <span>{{ \App\Support\Formato::euros(0) }}</span>
        </div>
    @endif
</section>
