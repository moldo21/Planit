(() => {
    // Planit guarda los dos horarios en UTC, independientemente de la zona del navegador.
    function llegadaDe(salida, minutos) {
        if (!salida) return '';
        const fecha = new Date(`${salida}Z`);
        if (Number.isNaN(fecha.getTime())) return '';
        fecha.setUTCMinutes(fecha.getUTCMinutes() + Number(minutos));
        return fecha.toISOString().slice(0, 16);
    }

    document.querySelectorAll('[name="hora_llegada_programada"][data-minutos]').forEach(llegada => {
        if (!Number(llegada.dataset.minutos)) return;
        const salida = llegada.form.elements.hora_salida_programada;
        const calcular = () => { llegada.value = llegadaDe(salida.value, llegada.dataset.minutos); };
        salida.addEventListener('change', calcular);
        salida.addEventListener('input', calcular);
        calcular();
    });

    const resumen = document.getElementById('datos-ruta');
    if (!resumen) return;
    const rutas = JSON.parse(resumen.dataset.rutas);
    const origen = document.getElementById('origen_ciudad_id');
    const destino = document.getElementById('destino_ciudad_id');
    const salida = document.getElementById('fecha_salida');
    const llegada = document.getElementById('fecha_llegada');
    const bloqueado = origen.disabled;
    const idioma = document.documentElement.lang;

    function opciones(selector, datos, valor) {
        selector.options.length = 1;
        const lista = Object.entries(datos).sort(([, a], [, b]) => a.nombre.localeCompare(b.nombre, idioma));
        for (const [id, opcion] of lista) {
            const texto = opcion.activa === false ? `${opcion.nombre} · ${resumen.dataset.inactiva}` : opcion.nombre;
            selector.add(new Option(texto, id, false, id === valor));
        }
    }

    function calcular() {
        const ruta = rutas[origen.value]?.destinos[destino.value];
        const minutos = ruta?.minutos;
        const manual = Boolean(ruta && !minutos);
        llegada.readOnly = !manual;
        llegada.required = manual;
        document.getElementById('ayuda-llegada').hidden = manual;
        resumen.hidden = !ruta;
        if (!ruta) {
            llegada.value = '';
            return;
        }
        document.getElementById('distancia-ruta').textContent = ruta.km == null ? '—' : `${Math.round(ruta.km)} km`;
        document.getElementById('duracion-ruta').textContent = minutos ? `${Math.floor(minutos / 60)} h ${minutos % 60} min` : '—';
        if (manual) return;
        const original = origen.value === origen.dataset.actual && destino.value === destino.dataset.actual
            && salida.value === salida.dataset.actual && llegada.dataset.actual;
        llegada.value = original || llegadaDe(salida.value, minutos);
    }

    function destinos(valor) {
        opciones(destino, rutas[origen.value]?.destinos ?? {}, valor);
        destino.disabled = bloqueado || !origen.value;
        calcular();
    }

    opciones(origen, rutas, origen.dataset.inicial);
    destinos(destino.dataset.inicial);
    origen.addEventListener('change', () => destinos(''));
    destino.addEventListener('change', () => {
        llegada.value = '';
        calcular();
    });
    salida.addEventListener('input', calcular);
    salida.addEventListener('change', calcular);
})();
