<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Check-in completado') }}</title>
    @php
        $emailCssPath = public_path('css/email-checkin-completado.css');
        $emailCss = '';
        if (is_file($emailCssPath)) {
            $emailCss = file_get_contents($emailCssPath);
        }
    @endphp
    <style>
        {!! $emailCss !!}
    </style>
</head>
<body>
    <div class="wrapper">
        <div class="header">
            <h1>{{ __('Check-in completado') }}</h1>
            <p>{{ __('Tus tarjetas de embarque están adjuntas a este correo.') }}</p>
        </div>
        <div class="body">
            <div class="vuelo-box">
                <div class="ruta">{{ \App\Support\CityName::label($reserva->origen) }} → {{ \App\Support\CityName::label($reserva->destino) }}</div>
                <div class="detalle">
                    <strong>{{ __('Localizador:') }}</strong> {{ $reserva->localizador }}
                    &nbsp;|&nbsp;
                    <strong>{{ __('Salida:') }}</strong> {{ optional($reserva->salidaPrevista())->format('d/m/Y H:i') }}
                </div>
            </div>

            <p style="margin-bottom:12px;font-size:14px;">
                {{ __('El check-in se ha completado correctamente para los siguientes pasajeros:') }}
            </p>

            <ul class="pasajero-list">
                @foreach ($pasajeros as $p)
                    <li>
                        <strong>{{ $p->nombre }} {{ $p->apellidos }}</strong>
                        @if ($p->asiento_codigo)
                            <span class="asiento-badge">{{ __('Asiento') }} {{ $p->asiento_codigo }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>

            <div class="aviso">
                <strong>{{ __('Importante:') }}</strong> {{ __('Las tarjetas de embarque están adjuntas en PDF.') }}
                {{ __('Puedes descargarlas también desde') }} <em>{{ __('Mis Reservas') }}</em> {{ __('en la plataforma en cualquier momento.') }}
            </div>

            <p style="font-size:13px;color:#6b7280;margin:0;">
                {{ __('Si no realizaste este check-in o tienes alguna duda, contacta con nosotros respondiendo a este correo.') }}
            </p>
        </div>
        <div class="footer">
            © {{ date('Y') }} Planit &mdash; {{ __('Este mensaje se ha generado automáticamente.') }}
        </div>
    </div>
</body>
</html>
