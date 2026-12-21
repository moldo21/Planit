<div class="col-12">
    <label for="avion_id" class="form-label">{{ __('Avión') }}</label>
    @if (isset($vuelo) && $vuelo->avion)
        <span class="small text-muted ms-2">{{ __('Actual') }}: {{ $vuelo->avion->matricula }}</span>
    @endif
    <select name="avion_id" id="avion_id" class="form-select" aria-describedby="ayuda-avion"
        data-url="{{ route('admin.flota.disponibles') }}" data-vuelo="{{ $vuelo->id ?? '' }}" data-old="{{ old('avion_id') }}"
        data-unavailable="{{ __('El avión elegido ya no está disponible. Se ha seleccionado la asignación automática.') }}"
        data-loading="{{ __('Buscando aviones…') }}" data-empty="{{ __('No hay aviones compatibles. El vuelo puede quedar pendiente de asignación.') }}"
        data-error="{{ __('No se pudo consultar la flota. Vuelve a intentarlo.') }}" data-ready="{{ __('Solo se muestran aviones compatibles con la ruta y el horario.') }}">
        <option value="">{{ __('Asignación automática') }}</option>
    </select>
    <div class="form-text" id="ayuda-avion" role="status">{{ __('Indica la ruta y los horarios para consultar la flota.') }}</div>
</div>
@push('scripts')
    <script src="{{ asset('js/admin-aviones.js') }}" defer></script>
@endpush
