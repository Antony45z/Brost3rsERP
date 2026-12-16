'use strict';

(() => {
    if (!window.Swal) return;

    function confirmarRegistro(aviso, contenedor = document.body) {
        Swal.fire({
            target: contenedor,
            toast: true,
            position: 'top-end',
            icon: 'success',
            titleText: aviso.textContent.trim(),
            timer: 5500,
            showConfirmButton: false,
            showCloseButton: true,
            closeButtonAriaLabel: 'Cerrar confirmación',
        });
    }

    const aviso = document.querySelector('[data-alerta-registro]');
    if (aviso) confirmarRegistro(aviso);
    const pedido = document.querySelector('[data-aviso-pedido]');
    if (pedido) {
        const resumen = pedido.cloneNode(true);
        resumen.removeAttribute('data-aviso-pedido');
        Swal.fire({
            icon: 'success',
            titleText: 'Pedido guardado y enviado a Cocina',
            html: resumen,
            confirmButtonText: 'Volver a Mesas',
            timer: 6000,
            timerProgressBar: true,
            allowOutsideClick: false,
            returnFocus: false,
        }).then(() => window.location.replace(pedido.dataset.avisoPedido));
    }
    document.addEventListener('erp:registro', ({detail}) => confirmarRegistro(detail.aviso, detail.contenedor));

    document.querySelectorAll('[data-confirmar-registro]').forEach((formulario) => {
        const boton = formulario.querySelector('button[type="submit"]');
        boton.hidden = false;
        let confirmado = false;
        let consultando = false;

        formulario.addEventListener('submit', async (evento) => {
            if (confirmado) return;
            evento.preventDefault();
            if (consultando) return;
            consultando = true;
            try {
                const respuesta = await Swal.fire({
                    titleText: '¿Eliminar producto?',
                    text: formulario.dataset.nombre,
                    icon: 'warning',
                    confirmButtonText: 'Eliminar',
                    cancelButtonText: 'Cancelar',
                    focusCancel: true,
                    showCancelButton: true,
                });
                if (respuesta.isConfirmed) {
                    confirmado = true;
                    formulario.requestSubmit(boton);
                }
            } finally {
                consultando = false;
            }
        });
    });
})();
