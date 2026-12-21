<link rel="stylesheet" href="{{ asset('css/preferences.css') }}?v={{ filemtime(public_path('css/preferences.css')) }}">
<script>
    const planitMessages = @js(app()->isLocale('en') ? __('browser') : []);
    function planitText(text) {
        return planitMessages[text] ?? text;
    }
    const planitCurrency = new Intl.NumberFormat(document.documentElement.lang === 'en' ? 'en-GB' : 'es-ES', {
        style: 'currency', currency: 'EUR', useGrouping: 'always',
    });
    function planitEuros(amount) {
        return planitCurrency.format(amount);
    }
</script>
