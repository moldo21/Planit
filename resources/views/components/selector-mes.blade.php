@props(['min', 'max', 'value' => null])

@php
    $inicio = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $min)->locale(app()->getLocale());
    $fin = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $max);
@endphp

<select {{ $attributes }} data-selector-mes>
    <option value="">{{ __('Mes y año') }}</option>
    @for ($mes = $inicio; $mes <= $fin; $mes = $mes->addMonth())
        <option value="{{ $mes->format('Y-m') }}" @selected($value === $mes->format('Y-m'))>
            {{ ucfirst($mes->translatedFormat('F Y')) }}
        </option>
    @endfor
</select>
