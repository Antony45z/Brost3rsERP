'use strict';

(() => {
    const panel = document.querySelector('[data-resultado-cobro]');
    if (!panel) return;

    const clave = 'brosters-cobro-pendiente-' + panel.dataset.usuario;
    const aviso = panel.querySelector('[data-estado-cobro]');
    const consultar = panel.querySelector('[data-consultar-cobro]');
    const revisado = panel.querySelector('[data-revisado-cobro]');
    let pendiente;
    try {
        pendiente = JSON.parse(sessionStorage.getItem(clave));
        if (pendiente?.clave === panel.dataset.confirmado) {
            sessionStorage.removeItem(clave);
            pendiente = null;
        }
    } catch {
        return;
    }
    panel.hidden = !pendiente;

    document.addEventListener('submit', (evento) => {
        const formulario = evento.target;
        if (evento.defaultPrevented || !formulario.matches('[data-recuperar-cobro]')) return;
        if (pendiente) {
            evento.preventDefault();
            panel.hidden = false;
            panel.querySelector('h2').focus();
            return;
        }
        const pedido = formulario.dataset.pedidoCobro;
        const solicitud = formulario.elements.solicitud?.value;
        const datos = pedido ? {clave: 'mesa-' + pedido, pedido} : {clave: solicitud, solicitud};
        try {
            sessionStorage.setItem(clave, JSON.stringify(datos));
            pendiente = datos;
        } catch {
            // La transacción conserva su protección contra cobros repetidos.
        }
    });

    consultar.addEventListener('click', async () => {
        if (!pendiente) return;
        consultar.disabled = true;
        revisado.hidden = true;
        aviso.textContent = 'Consultando el resultado…';
        try {
            const url = new URL(panel.dataset.resultadoCobro);
            if (pendiente.pedido) url.searchParams.set('pedido', pendiente.pedido);
            else url.searchParams.set('solicitud', pendiente.solicitud);
            const respuesta = await fetch(url, {headers: {Accept: 'application/json'}, cache: 'no-store'});
            if (!respuesta.ok) throw new Error('Consulta no disponible');
            const {venta} = await respuesta.json();
            if (venta) {
                sessionStorage.removeItem(clave);
                window.location.assign(venta);
                return;
            }
            aviso.textContent = 'Todavía no se encontró la venta. Revisa el historial de Ventas o Mesas y confirma el pago con el cliente antes de volver a cobrar.';
            revisado.hidden = false;
        } catch {
            aviso.textContent = 'No se pudo consultar el cobro. Comprueba la conexión y vuelve a intentarlo.';
        } finally {
            consultar.disabled = false;
        }
    });

    revisado.addEventListener('click', () => {
        sessionStorage.removeItem(clave);
        pendiente = null;
        panel.hidden = true;
        document.querySelector('main h1')?.focus();
    });

    window.addEventListener('pageshow', (evento) => {
        if (!evento.persisted) return;
        pendiente = JSON.parse(sessionStorage.getItem(clave));
        panel.hidden = !pendiente;
    });
})();
