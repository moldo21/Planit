@props(['vuelo'])
@if ($vuelo?->motivo_cancelacion)
    <div class="small text-danger-emphasis bg-danger-subtle rounded-3 p-3 my-2 text-break">
        <strong>{{ __('Motivo de cancelación') }}:</strong> {{ \App\Support\Formato::motivoCancelacion($vuelo->motivo_cancelacion) }}
    </div>
@endif
