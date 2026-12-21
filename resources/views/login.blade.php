<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('Iniciar sesión') }}</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

    <link href="{{ asset('css/login.css') }}" rel="stylesheet">
    @include('partials.preferences')
</head>

<body>

    <div class="card">
        <h1 class="h3 fw-bold mb-4">{{ __('Iniciar sesión') }}</h1>
        @include('partials.buzon-demo')

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form id="loginForm" method="POST" action="{{ route('login') }}" novalidate>
            @csrf


            <div class="mb-3">
                <label class="form-label" for="email">{{ __('Correo electrónico') }}</label>
                <div class="input-group position-relative">
                    <input type="email" name="email" id="email" autocomplete="username" value="{{ old('email') }}" class="form-control"
                        placeholder="{{ __('Correo electrónico') }}" required>
                    <span id="emailCheck" class="d-none position-absolute" style="right: 10px; top: 50%; transform: translateY(-50%);">
                        <i class="bi bi-check2 text-success" style="font-size: 1.2rem;"></i>
                    </span>
                </div>
                <small class="text-danger d-none" id="emailError">{{ __('Introduce un correo electrónico válido.') }}</small>
            </div>


            <div class="mb-3">
                <label class="form-label" for="password">{{ __('Contraseña') }}</label>
                <div class="input-group position-relative">
                    <input type="password" name="password" id="password" autocomplete="current-password" class="form-control border-end-0"
                        placeholder="{{ __('Contraseña') }}" required>

                    <button class="input-group-text bg-white border-start-0" type="button" id="togglePassword" aria-label="{{ __('Mostrar contraseña') }}" aria-pressed="false">
                        <i class="bi bi-eye-slash"></i>
                    </button>

                    <span id="passwordCheck" class="d-none position-absolute" style="right: 40px; top: 50%; transform: translateY(-50%);">
                        <i class="bi bi-check2 text-success" style="font-size: 1.2rem;"></i>
                    </span>
                </div>
                <small class="text-danger d-none" id="passwordError">{{ __('Se necesita una contraseña para iniciar sesión.') }}</small>
            </div>

            {{-- Fila con enlace y botón --}}
            <div class="d-flex justify-content-between align-items-center mb-3">
                <a href="{{ route('password.request') }}" class="small text-primary">
                    {{ __('¿Olvidaste tu contraseña?') }}
                </a>
                <button type="submit" class="btn btn-primary btn-sm" style="width: 120px;">
                    {{ __('Iniciar sesión') }}
                </button>
            </div>
        </form>

        @if (config('planit.demo'))
            <form method="POST" action="{{ route('login') }}" class="demo-login">
                @csrf
                <input type="hidden" name="email" value="moldo@planit.local">
                <input type="hidden" name="password" value="Usuario123">
                <input type="hidden" name="demo" value="1">
                <button type="submit" class="btn btn-outline-primary w-100">{{ __('Probar la demo como Moldo') }}</button>
                <small>{{ __('Abre Mis viajes para hacer el check-in o descargar una tarjeta de embarque.') }}</small>
            </form>
        @endif

        <div class="register-link text-center">
            {{ __('¿Aún no tienes cuenta?') }}
            <a href="{{ route('register') }}">{{ __('Crear Cuenta') }}</a>
        </div>
        <div class="mt-3 text-center">
            <a href="{{ route('principal') }}">{{ __('← Volver a la página principal') }}</a>
        </div>
    </div>

    <script src="{{ asset('js/login.js') }}"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>
