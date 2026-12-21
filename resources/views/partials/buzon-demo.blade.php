@if(\App\Services\BuzonDemo::disponible())
    @php($pendientes = collect(\App\Services\BuzonDemo::mensajes())->where('leido', false)->count())
    <a href="{{ route('demo.buzon') }}" target="_blank" rel="noopener"
        class="{{ ($compacto ?? false) ? 'nav-link preference-button position-relative' : 'd-block text-center mb-3 small' }}"
        title="{{ __('Buzón de demo') }}">
        <i class="bi bi-envelope nav-icon" aria-hidden="true"></i>
        <span @class(['visually-hidden' => $compacto ?? false])>{{ __('Buzón de demo') }}</span>
        @if($pendientes)
            <span @class(['badge rounded-pill text-bg-danger', 'position-absolute top-0 end-0' => $compacto ?? false])>
                {{ $pendientes }} <span class="visually-hidden">{{ __('sin leer') }}</span>
            </span>
        @endif
    </a>
@endif
