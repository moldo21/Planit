(() => {
    const selector = document.getElementById('avion_id');
    const ayuda = document.getElementById('ayuda-avion');
    const campos = ['origen_ciudad_id', 'destino_ciudad_id', 'fecha_salida', 'fecha_llegada'].map(id => document.getElementById(id));
    const inicial = ayuda.textContent;
    let consulta;
    let preferido = selector.dataset.old;
    selector.addEventListener('change', () => { preferido = selector.value; });
    async function actualizar() {
        consulta?.abort();
        selector.disabled = false;
        selector.options.length = 1;
        ayuda.textContent = inicial;
        if (campos.some(campo => !campo.value) || campos[0].value === campos[1].value || campos[2].value >= campos[3].value) return;
        const url = new URL(selector.dataset.url);
        campos.forEach(campo => url.searchParams.set(campo.id, campo.value));
        if (selector.dataset.vuelo) url.searchParams.set('vuelo_id', selector.dataset.vuelo);
        consulta = new AbortController();
        const { signal } = consulta;
        selector.disabled = true;
        ayuda.textContent = selector.dataset.loading;
        try {
            const respuesta = await fetch(url, { signal, headers: { Accept: 'application/json' } });
            if (!respuesta.ok) throw new Error();
            const aviones = await respuesta.json();
            if (signal.aborted) return;
            for (const avion of aviones) {
                selector.add(new Option(avion.nombre, avion.id, false, String(avion.id) === preferido));
            }
            const perdido = preferido && !selector.value;
            preferido = selector.value;
            ayuda.textContent = perdido ? selector.dataset.unavailable
                : (aviones.length ? selector.dataset.ready : selector.dataset.empty);
        } catch (error) {
            if (!signal.aborted) ayuda.textContent = selector.dataset.error;
        } finally {
            if (!signal.aborted) selector.disabled = false;
        }
    }
    campos.forEach(campo => campo.addEventListener('change', actualizar));
    actualizar();
})();
