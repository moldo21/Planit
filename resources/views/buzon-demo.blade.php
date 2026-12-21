@extends('cabecera')

@section('contenido')
<div class="mx-auto col-12 col-xl-10">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <h1 class="h3 fw-bold mb-0"><i class="bi bi-inbox me-2 text-primary" aria-hidden="true"></i>{{ __('Buzón de demo') }}</h1>
        <a class="btn btn-outline-primary" href="{{ route('demo.buzon') }}"><i class="bi bi-arrow-clockwise me-1"></i>{{ __('Actualizar buzón') }}</a>
    </div>
    <p class="text-muted">{{ __('Solo se muestran los últimos 10 mensajes de esta sesión. No se envían correos reales.') }}</p>
    @if($id !== null)
        @php($mensaje = $mensajes[$id])
        <a href="{{ route('demo.buzon') }}" class="d-inline-block mb-3">← {{ __('Volver al buzón') }}</a>
        <article class="card border-0 shadow-sm overflow-hidden">
            <div class="card-body text-break">
                <h2 class="h5 fw-bold">{{ $mensaje['asunto'] }}</h2>
                <div class="text-muted small">{{ __('Para:') }} {{ $mensaje['para'] }} · {{ $mensaje['fecha'] }} UTC</div>
                @if($mensaje['pdf'] !== null)
                    <a class="btn btn-primary mt-3" href="{{ route('demo.buzon.pdf', $id) }}">
                        <i class="bi bi-file-earmark-pdf me-1"></i>{{ __('Descargar PDF') }}
                    </a>
                @endif
            </div>
            <iframe sandbox="" referrerpolicy="no-referrer" title="{{ $mensaje['asunto'] }}" class="w-100 border-0"
                style="height:60vh" srcdoc="<meta http-equiv=&quot;Content-Security-Policy&quot; content=&quot;default-src 'none'; style-src 'unsafe-inline'; img-src data:&quot;>{{ $mensaje['html'] }}"></iframe>
        </article>
    @else
        <div class="list-group shadow-sm">
            @forelse($mensajes as $clave => $mensaje)
                <a href="{{ route('demo.buzon', $clave) }}" class="list-group-item list-group-item-action d-flex gap-3 p-3">
                    <i class="bi {{ $mensaje['leido'] ? 'bi-envelope-open text-muted' : 'bi-envelope-fill text-primary' }}" aria-hidden="true"></i>
                    <div class="flex-grow-1 text-break" style="min-width:0">
                        <div class="d-flex flex-wrap justify-content-between gap-1">
                            <span @class(['fw-bold' => ! $mensaje['leido']])>
                                @unless($mensaje['leido'])<span class="visually-hidden">{{ __('Sin leer') }}: </span>@endunless
                                {{ $mensaje['asunto'] }}
                                @if($mensaje['pdf'] !== null)<span class="badge text-bg-light">PDF</span>@endif
                            </span>
                            <small class="text-muted">{{ $mensaje['fecha'] }} UTC</small>
                        </div>
                        <small class="text-muted">{{ __('Para:') }} {{ $mensaje['para'] }}</small>
                    </div>
                </a>
            @empty
                <div class="list-group-item text-center p-5">
                    <i class="bi bi-envelope-open fs-2 text-primary"></i>
                    <p class="mt-2 mb-0">{{ __('Aún no hay mensajes. Regístrate o solicita un código de recuperación para probar el buzón.') }}</p>
                </div>
            @endforelse
        </div>
    @endif
</div>
@endsection
