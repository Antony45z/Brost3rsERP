'use strict';

const aviso = document.querySelector('[data-aviso-cocina]');
if (aviso) {
    async function actualizar() {
        if (document.hidden) {
            return;
        }
        try {
            const respuesta = await fetch(aviso.dataset.avisoCocina, {headers: {Accept: 'application/json'}, redirect: 'error'});
            if (!respuesta.ok) {
                return;
            }
            const {listas} = await respuesta.json();
            const texto = listas === 1 ? '1 mesa tiene platos listos para servir.'
                : listas > 1 ? `${listas} mesas tienen platos listos para servir.` : '';
            if (aviso.textContent !== texto) {
                aviso.textContent = texto;
            }
        } catch {
            // La lista sigue disponible desde Cocina si se interrumpe la conexión.
        }
    }

    actualizar();
    window.setInterval(actualizar, 60000);
    document.addEventListener('visibilitychange', actualizar);
}
