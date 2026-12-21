let idaSeleccionada = false;
let idaId        = '';
let idaCodigo    = '';
let idaRuta      = '';
let idaPlan      = '';
let idaPrecio    = 0;
let idaHoraLlegada = 0;

let vueltaSeleccionada = false;
let vueltaId      = '';
let vueltaCodigo  = '';
let vueltaRuta    = '';
let vueltaPlan    = '';
let vueltaPrecio  = 0;
let vueltaHoraSalida = '';

const seccionResumen = document.getElementById('seccionResumen');
const tipoViaje      = seccionResumen.getAttribute('data-tipo-viaje');
const urlPasajeros   = seccionResumen.getAttribute('data-url-pasajeros');
const numAdultos     = Number(seccionResumen.getAttribute('data-num-adultos'));
const numMenores     = Number(seccionResumen.getAttribute('data-num-menores'));
const numInfantes    = Number(seccionResumen.getAttribute('data-num-infantes'));
const origenBusqueda = seccionResumen.getAttribute('data-origen') || '';
const destinoBusqueda = seccionResumen.getAttribute('data-destino') || '';
const fechaIdaBusqueda = seccionResumen.getAttribute('data-fecha-ida') || '';
const fechaVueltaBusqueda = seccionResumen.getAttribute('data-fecha-vuelta') || '';
const zonaBusqueda = seccionResumen.getAttribute('data-zona') || 'all';
const pasajerosFacturables = numAdultos + numMenores;

function actualizarTarjetas() {
    const idas = document.querySelectorAll('#columnaResultadosIda .result-card');
    const vueltas = document.querySelectorAll('#columnaResultadosVuelta .result-card');
    const id = tarjeta => tarjeta.querySelector('.plan-action').dataset.idVuelo;

    idas.forEach(tarjeta => {
        const incompatible = vueltaSeleccionada && Number(tarjeta.dataset.llegada) >= vueltaHoraSalida;
        tarjeta.classList.toggle('d-none', incompatible || (idaSeleccionada && id(tarjeta) !== idaId));
    });

    let compatibles = 0;
    vueltas.forEach(tarjeta => {
        const incompatible = idaSeleccionada && Number(tarjeta.dataset.salida) <= idaHoraLlegada;
        if (!incompatible) compatibles++;
        tarjeta.classList.toggle('d-none', incompatible || (vueltaSeleccionada && id(tarjeta) !== vueltaId));
    });
    document.getElementById('avisoHorarioVuelta')?.classList.toggle('d-none', !vueltas.length || compatibles > 0);
}

function mostrarAviso(mensaje) {
    if (window.PlanitNotificaciones && typeof window.PlanitNotificaciones.mostrar === 'function') {
        window.PlanitNotificaciones.mostrar(mensaje, 'warning', 3000);
        return;
    }
    window.alert(mensaje);
}

function limpiarVueltaSeleccion() {
    vueltaSeleccionada = false;
    document.getElementById('vueltaVuelo').textContent = planitText('No has seleccionado vuelo de vuelta.');
    document.getElementById('vueltaPlan').textContent   = planitText('Tarifa: -');
    document.getElementById('vueltaPrecio').textContent  = planitText('Precio vuelta: -');
    vueltaId = '';
    vueltaCodigo = '';
    vueltaRuta = '';
    vueltaPlan = '';
    vueltaPrecio = 0;
    vueltaHoraSalida = '';

    actualizarTarjetas();
}

// Ocultar la columna de vuelta si el viaje es solo ida
if (tipoViaje !== 'ida_vuelta') {
    document.getElementById('columnaVuelta').classList.add('d-none');
}

document.addEventListener('click', function(e) {
    const boton = e.target.closest('.plan-action');
    if (!boton) return;

    const tramo = boton.getAttribute('data-tramo');

    if (tramo === 'ida') {
        // Guardar los datos del vuelo de ida
        idaId     = boton.getAttribute('data-id-vuelo');
        idaCodigo = boton.getAttribute('data-codigo-vuelo');
        idaRuta   = boton.getAttribute('data-ruta');
        idaHoraLlegada = Number(boton.closest('.result-card').dataset.llegada);
        idaPlan   = boton.getAttribute('data-plan');
        idaPrecio = parseFloat(boton.getAttribute('data-precio'));
        idaSeleccionada = true;

        // Actualizar el resumen de ida
        document.getElementById('idaVuelo').textContent = idaCodigo + ' | ' + idaRuta;
        document.getElementById('idaPlan').textContent   = planitText('Tarifa: ') + boton.dataset.planLabel;
        document.getElementById('idaPrecio').textContent  = planitText('Precio ida: ') + planitEuros(idaPrecio * pasajerosFacturables);
        actualizarTarjetas();
    }

    if (tramo === 'vuelta') {
        // Guardar los datos del vuelo de vuelta
        vueltaId     = boton.getAttribute('data-id-vuelo');
        vueltaCodigo = boton.getAttribute('data-codigo-vuelo');
        vueltaRuta   = boton.getAttribute('data-ruta');
        vueltaHoraSalida = Number(boton.closest('.result-card').dataset.salida);
        vueltaPlan   = boton.getAttribute('data-plan');
        vueltaPrecio = parseFloat(boton.getAttribute('data-precio'));
        vueltaSeleccionada = true;

        // Actualizar el resumen de vuelta
        document.getElementById('vueltaVuelo').textContent = vueltaCodigo + ' | ' + vueltaRuta;
        document.getElementById('vueltaPlan').textContent   = planitText('Tarifa: ') + boton.dataset.planLabel;
        document.getElementById('vueltaPrecio').textContent  = planitText('Precio vuelta: ') + planitEuros(vueltaPrecio * pasajerosFacturables);
        actualizarTarjetas();
    }

    // Mostrar la sección de resumen, actualizar total y botón
    seccionResumen.classList.remove('d-none');
    actualizarPrecioTotal();
    actualizarBotonContinuar();
    seccionResumen.scrollIntoView({ behavior: 'smooth', block: 'start' });
});

document.getElementById('enlaceCambiarIda').addEventListener('click', function(e) {
    e.preventDefault();

    idaSeleccionada = false;
    document.getElementById('idaVuelo').textContent = planitText('No has seleccionado vuelo de ida.');
    document.getElementById('idaPlan').textContent   = planitText('Tarifa: -');
    document.getElementById('idaPrecio').textContent  = planitText('Precio ida: -');
    idaId = '';
    idaCodigo = '';
    idaRuta = '';
    idaPlan = '';
    idaPrecio = 0;
    idaHoraLlegada = 0;
    actualizarTarjetas();

    actualizarPrecioTotal();
    actualizarBotonContinuar();
    document.getElementById('columnaResultadosIda').scrollIntoView({ behavior: 'smooth', block: 'start' });
});

const enlaceCambiarVuelta = document.getElementById('enlaceCambiarVuelta');
if (enlaceCambiarVuelta) {
    enlaceCambiarVuelta.addEventListener('click', function(e) {
        e.preventDefault();

        limpiarVueltaSeleccion();

        actualizarPrecioTotal();
        actualizarBotonContinuar();
        const columnaVueltaResultados = document.getElementById('columnaResultadosVuelta');
        if (columnaVueltaResultados) {
            columnaVueltaResultados.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
}

document.getElementById('btnContinuar').addEventListener('click', function() {
    const url = urlPasajeros
        + '?adultos='          + numAdultos
        + '&menores='          + numMenores
        + '&infantes='         + numInfantes
        + '&tipo_viaje='       + tipoViaje
        + '&origen='           + encodeURIComponent(origenBusqueda)
        + '&destino='          + encodeURIComponent(destinoBusqueda)
        + '&fecha_ida='        + encodeURIComponent(fechaIdaBusqueda)
        + '&fecha_vuelta='     + encodeURIComponent(fechaVueltaBusqueda)
        + '&zona='             + encodeURIComponent(zonaBusqueda)
        + '&vuelo_ida_id='     + idaId
        + '&plan_ida='         + encodeURIComponent(idaPlan)
        + '&vuelo_vuelta_id='  + vueltaId
        + '&plan_vuelta='      + encodeURIComponent(vueltaPlan);

    window.location.href = url;
});


function actualizarPrecioTotal() {
    let total = 0;

    if (idaSeleccionada) {
        total += idaPrecio * pasajerosFacturables;
    }
    if (vueltaSeleccionada && tipoViaje === 'ida_vuelta') {
        total += vueltaPrecio * pasajerosFacturables;
    }

    document.getElementById('precioTotal').textContent = total > 0 ? planitEuros(total) : '-';
}

function actualizarBotonContinuar() {
    const boton = document.getElementById('btnContinuar');

    if (tipoViaje === 'ida_vuelta') {
        boton.disabled = !(idaSeleccionada && vueltaSeleccionada && vueltaHoraSalida > idaHoraLlegada);
    } else {
        boton.disabled = !idaSeleccionada;
    }
}

