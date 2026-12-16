'use strict';

function iniciarPagos(raiz) {
    raiz.querySelectorAll('[data-metodos-pago]').forEach((panel) => {
        const selector = panel.querySelector('[name=metodo]');
        const efectivo = panel.querySelector('[name=recibido]');
        const botones = panel.querySelector('[data-pago-botones]');
        const teclado = panel.querySelector('[data-teclado-pago]');
        let importe = efectivo.value;

        function mostrarMetodo() {
            botones.querySelectorAll('button').forEach((boton) => {
                boton.setAttribute('aria-pressed', String(boton.dataset.metodo === selector.value));
            });
            teclado.hidden = selector.value !== 'efectivo';
        }

        botones.addEventListener('click', (evento) => {
            const boton = evento.target.closest('[data-metodo]');
            if (!boton) return;
            selector.value = boton.dataset.metodo;
            selector.dispatchEvent(new Event('change', {bubbles: true}));
        });
        selector.addEventListener('change', mostrarMetodo);
        efectivo.addEventListener('input', () => { importe = efectivo.value; });
        teclado.addEventListener('click', (evento) => {
            const boton = evento.target.closest('[data-tecla]');
            if (!boton) return;
            const tecla = boton.dataset.tecla;
            if (tecla === 'borrar') {
                importe = '';
            } else {
                const candidato = (importe || (tecla === '.' ? '0' : '')) + tecla;
                if (/^\d{1,8}(\.\d{0,2})?$/.test(candidato)) importe = candidato;
            }
            efectivo.value = importe.endsWith('.') ? importe.slice(0, -1) : importe;
        });

        botones.hidden = false;
        mostrarMetodo();
    });
}

iniciarPagos(document);
document.addEventListener('erp:contenido', (evento) => iniciarPagos(evento.target));
