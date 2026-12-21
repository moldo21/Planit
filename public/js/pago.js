(function () {
    const form      = document.getElementById('payment-form');
    const btn       = document.getElementById('pay-btn');
    const statusBox = document.getElementById('payment-status');

    const textoBoton = btn.textContent;

    function showStatus(type, message, asHtml) {
        statusBox.className = 'mb-3 alert alert-' + type;
        if (asHtml) {
            statusBox.innerHTML = message;
        } else {
            statusBox.textContent = message;
        }
        statusBox.style.display = 'block';
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();

        btn.disabled    = true;
        btn.textContent = planitText('Procesando pago...');
        showStatus('info', planitText('Procesando pago...'));

        const csrfToken = form.querySelector('input[name="_token"]').value;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: new FormData(form),
            });

            const data = await response.json();

            if (response.status === 409 && data.redirect) {
                window.location.replace(data.redirect);
                return;
            }

            if (data.success) {
                showStatus('success', planitText('Pago completado correctamente. Redirigiendo a la confirmación...'));
                btn.textContent = planitText('Pago completado');
                window.location.href = data.redirect || '/';
            } else {
                showStatus('danger', data.message || planitText('Ha ocurrido un error al procesar el pago.'));
                btn.disabled    = false;
                btn.textContent = textoBoton;
            }
        } catch (err) {
            showStatus('danger', planitText('Error de conexión. Por favor, inténtalo de nuevo.'));
            btn.disabled    = false;
            btn.textContent = textoBoton;
        }
    });
})();
