<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $asunto }}</title>
</head>
<body style="margin:0;background:#f5f7fc;color:#17233c;font:16px/1.5 Arial,sans-serif;padding:24px 12px">
    <div style="max-width:520px;margin:auto;background:white;border-radius:12px;padding:28px">
        <strong style="color:#3954cc;font-size:24px">Planit</strong>
        <h1 style="font-size:21px">{{ $asunto }}</h1>
        <p>{{ __('Hola,') }}</p>
        <p>{{ $introduccion }}</p>
        @isset($localizador)
            <p>{{ __('Localizador') }}: <strong>{{ $localizador }}</strong></p>
        @endisset
        <div style="padding:16px;background:#eef2ff;text-align:center;color:#294acb;font:bold 26px monospace;letter-spacing:4px">{{ $codigo }}</div>
        <p>{{ __('Este código es de un solo uso y caduca en :minutes minutos.', ['minutes' => $minutos]) }}</p>
        <p style="font-size:14px;color:#52617a">{{ __('Si no has solicitado este código, puedes ignorar este mensaje.') }}</p>
    </div>
</body>
</html>
