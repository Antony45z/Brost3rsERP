'use strict';

function iniciarFotos(raiz) {
    raiz.querySelectorAll('[data-foto-previa]').forEach(input => {
        if (typeof createImageBitmap !== 'function') return;
        const zona = input.closest('form');
        const vista = zona.querySelector('[data-foto-lienzo]');
        const estado = zona.querySelector('[data-foto-estado]');
        let lectura = 0;
        input.addEventListener('change', async () => {
            const turno = ++lectura;
            const archivo = input.files[0];
            vista.hidden = true;
            estado.textContent = '';
            if (!archivo) return;
            let imagen;
            try {
                if (!['image/jpeg', 'image/png'].includes(archivo.type)) throw new Error();
                imagen = await createImageBitmap(archivo);
                if (turno !== lectura) return;
                const escala = Math.min(1, 240 / Math.max(imagen.width, imagen.height));
                vista.width = Math.max(1, Math.round(imagen.width * escala));
                vista.height = Math.max(1, Math.round(imagen.height * escala));
                vista.getContext('2d').drawImage(imagen, 0, 0, vista.width, vista.height);
                vista.hidden = false;
                estado.textContent = 'Vista previa de la imagen seleccionada.';
            } catch {
                if (turno === lectura) estado.textContent = 'No se pudo mostrar la vista previa.';
            } finally {
                imagen?.close();
            }
        });
    });
}

iniciarFotos(document);
document.addEventListener('erp:contenido', evento => iniciarFotos(evento.target));
