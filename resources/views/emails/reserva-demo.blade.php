<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><title>{{ $asunto }}</title></head>
<body style="margin:0;padding:24px 16px;background:#f5f7fc;color:#17233c;font:16px/1.6 Arial,sans-serif">
    <div style="max-width:520px;margin:auto;background:white;border-radius:12px;padding:24px">
        <strong style="color:#3954cc;font-size:24px">Planit</strong>
        <h1 style="font-size:21px">{{ $asunto }}</h1>
        <p>{{ \App\Support\CityName::label($reserva->origen) }} → {{ \App\Support\CityName::label($reserva->destino) }}</p>
        <p>{{ __('Salida') }}: {{ $reserva->fecha_salida?->format('d/m/Y H:i') }}<br>
            {{ __('Llegada') }}: {{ $reserva->fecha_llegada?->format('d/m/Y H:i') }}</p>
        <strong>{{ __('Localizador') }}: {{ $reserva->localizador }}</strong>
    </div>
</body>
</html>
