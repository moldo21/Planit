<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __('Planit: Gestiona tu vuelo') }}</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

    <link href="{{ asset('css/cabecera.css') }}?v={{ filemtime(public_path('css/cabecera.css')) }}" rel="stylesheet">
    @stack('styles')
    @php
        $flatpickr = 'https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist';
    @endphp
    <link rel="stylesheet" href="{{ $flatpickr }}/flatpickr.min.css">
    <link rel="stylesheet" href="{{ $flatpickr }}/plugins/monthSelect/style.css">
    <script defer src="{{ $flatpickr }}/flatpickr.min.js"></script>
    @if (app()->getLocale() === 'es')
        <script defer src="{{ $flatpickr }}/l10n/es.js"></script>
    @endif
    <script defer src="{{ $flatpickr }}/plugins/monthSelect/index.js"></script>
    <script defer src="{{ asset('js/calendarios.js') }}?v={{ filemtime(public_path('js/calendarios.js')) }}"></script>
    @include('partials.preferences')
</head>

<body>
    <a class="visually-hidden-focusable skip-content" href="#contenido">{{ __('Saltar al contenido') }}</a>

    @php
        $esAdminCabecera = false;
        $esSuperadminCabecera = false;
        if (auth()->check()) {
            $usuarioCabecera = \App\Models\Usuario::query()
                ->with('rol')
                ->find(Auth::id());
            $rolCabecera = mb_strtolower(trim((string) optional($usuarioCabecera?->rol)->nombre), 'UTF-8');
            $esAdminCabecera = in_array($rolCabecera, ['admin', 'superadmin'], true);
            $esSuperadminCabecera = $rolCabecera === 'superadmin';
        }
    @endphp

    <nav class="navbar planit-header" aria-label="{{ __('Navegación principal') }}">
        <div class="container">

            <!-- Enlaces izquierda -->
            @php
                if (auth()->check()) {
                    $rutaMisViajesCabecera = route('mis-reservas.index');
                } else {
                    $rutaMisViajesCabecera = route('mis-viajes.index');
                }
            @endphp
            <ul class="navbar-nav travel-nav d-flex flex-row align-items-center">
                <li class="nav-item">
                    <a class="nav-link" href="{{ route('destinos.index') }}" @if(request()->routeIs('destinos.*', 'flight.*')) aria-current="page" @endif>{{ __('Planea tu vuelo') }}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="{{ route('flights.index') }}" @if(request()->routeIs('flights.*')) aria-current="page" @endif>{{ __('Estado de vuelos') }}</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="{{ $rutaMisViajesCabecera }}" @if(request()->routeIs('mis-viajes.*', 'mis-reservas.*', 'checkin.*')) aria-current="page" @endif>{{ __('Mis viajes') }}</a>
                </li>
            </ul>

            <!-- Marca centrada -->
            <a class="navbar-brand navbar-brand-center" href="{{ route('destinos.index') }}">
                <img src="{{ asset('img/planit3.png') }}" alt="Planit" width="136" height="70">
            </a>

            <!-- Enlaces derecha -->
            <ul class="navbar-nav header-actions flex-row align-items-center">
                @if(\App\Services\BuzonDemo::disponible() && ! request()->routeIs('demo.buzon'))
                    <li class="nav-item">@include('partials.buzon-demo', ['compacto' => true])</li>
                @endif
                <li class="nav-item dropdown">
                    <button type="button" class="nav-link preference-button" id="language-toggle"
                        data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('Cambiar idioma') }}: {{ app()->isLocale('en') ? 'English' : 'Español' }}"
                        title="{{ __('Cambiar idioma') }}">
                        <i class="bi bi-translate nav-icon" aria-hidden="true"></i>
                        <span>{{ strtoupper(app()->getLocale()) }}</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="language-toggle">
                        @foreach (['es' => 'Español', 'en' => 'English'] as $locale => $label)
                            <li>
                                <form action="{{ route('locale.update', $locale) }}" method="POST">
                                    @csrf
                                    <button type="submit" lang="{{ $locale }}" class="dropdown-item d-flex justify-content-between align-items-center"
                                        @if (app()->isLocale($locale)) aria-current="true" @endif>
                                        {{ $label }}
                                        @if (app()->isLocale($locale))
                                            <i class="bi bi-check-lg" aria-hidden="true"></i>
                                        @endif
                                    </button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </li>
                @auth
                    {{-- Desplegable usuario (icono + nombre) --}}
                    <li class="nav-item dropdown">
                        <button type="button" class="nav-link dropdown-toggle user-chip" id="userDropdown"
                            data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ Auth::user()->nombre }}" title="{{ Auth::user()->nombre }}">
                            <i class="bi bi-person-circle nav-icon" aria-hidden="true"></i>
                            <span class="user-chip-name">{{ Auth::user()->nombre }}</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2"
                                    href="{{ route('area-personal') }}">
                                    <i class="bi bi-gear"></i>
                                    {{ __('Área Personal') }}
                                </a>
                            </li>
                            @if ($esAdminCabecera)
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2"
                                        href="{{ route('admin.vuelos.index') }}">
                                        <i class="bi bi-airplane"></i>
                                        {{ __('Gestión de vuelos') }}
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2" href="{{ route('admin.rutas.index') }}">
                                        <i class="bi bi-signpost-split"></i> {{ __('Rutas') }}
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2" href="{{ route('admin.flota.index') }}">
                                        <i class="bi bi-airplane-engines"></i> {{ __('Flota') }}
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2"
                                        href="{{ route('admin.reservas.index') }}">
                                        <i class="bi bi-journal-text"></i>
                                        {{ __('Gestión de reservas') }}
                                    </a>
                                </li>
                            @endif
                            @if ($esSuperadminCabecera)
                                <li>
                                    <a class="dropdown-item d-flex align-items-center gap-2"
                                        href="{{ route('superadmin.usuarios.index') }}">
                                        <i class="bi bi-people"></i>
                                        {{ __('Gestión de usuarios') }}
                                    </a>
                                </li>
                            @endif
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="dropdown-item d-flex align-items-center gap-2">
                                        <i class="bi bi-box-arrow-right"></i>
                                        {{ __('Cerrar sesión') }}
                                    </button>
                                </form>
                            </li>
                        </ul>
                    </li>
                @else
                    <!-- Botón Iniciar sesión -->
                    <li class="nav-item">
                        <a href="{{ route('login') }}" class="btn btn-login btn-sm">{{ __('Iniciar sesión') }}</a>
                    </li>
                @endauth
            </ul>

        </div>
    </nav>

    <main @class([
        'container mt-4',
        'admin-page' => request()->routeIs('admin.*', 'superadmin.*'),
        'account-page' => request()->routeIs('area-personal', 'area-personal.*', 'pasajeros-frecuentes.*'),
    ]) id="contenido" tabindex="-1">
        @yield('contenido')
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
</body>

</html>
