'use strict';

(() => {
    const boton = document.querySelector('[data-carta-qr]');
    const dialogo = document.getElementById('carta-qr');
    if (!boton || !dialogo?.showModal || typeof qrcode !== 'function') return;

    const lienzo = dialogo.querySelector('canvas');
    const contexto = lienzo.getContext('2d');
    if (!contexto) return;

    const codigo = qrcode(0, 'M');
    codigo.addData(dialogo.dataset.menu);
    codigo.make();

    const modulos = codigo.getModuleCount();
    const escala = Math.floor(lienzo.width / (modulos + 8));
    const margen = Math.floor((lienzo.width - modulos * escala) / 2);
    contexto.fillStyle = '#fff';
    contexto.fillRect(0, 0, lienzo.width, lienzo.height);
    contexto.fillStyle = '#181818';
    for (let fila = 0; fila < modulos; fila++) {
        for (let columna = 0; columna < modulos; columna++) {
            if (codigo.isDark(fila, columna)) {
                contexto.fillRect(margen + columna * escala, margen + fila * escala, escala, escala);
            }
        }
    }

    const descarga = dialogo.querySelector('[data-qr-descargar]');
    descarga.href = lienzo.toDataURL('image/png');
    descarga.hidden = false;
    boton.hidden = false;
    boton.addEventListener('click', () => dialogo.showModal());
})();
