'use strict';

function iniciarFichas(raiz) {
    raiz.querySelectorAll('[data-em-ficha]').forEach((ficha) => {
        const dialogo = ficha.closest('dialog');
        const pestanas = Array.from(ficha.querySelectorAll('[data-em-pestana]'));
        const barra = ficha.querySelector('[data-em-tabs]');
        const paneles = Array.from(ficha.querySelectorAll('[data-em-panel]'));

        function activar(pestana, moverFoco = false) {
            const clave = pestana.dataset.emPestana;
            if (dialogo) dialogo.dataset.fichaPestana = clave;
            for (const control of pestanas) {
                control.tabIndex = control === pestana ? 0 : -1;
                control.setAttribute('aria-selected', String(control === pestana));
            }
            for (const panel of paneles) panel.hidden = panel.dataset.emPanel !== clave;
            if (moverFoco) pestana.focus();
        }

        barra.setAttribute('role', 'tablist');
        barra.hidden = false;
        if (dialogo?.hasAttribute('data-dialogo-ficha')) {
            const encabezado = dialogo.querySelector(':scope > header');
            encabezado.querySelector('[data-em-tabs]')?.remove();
            encabezado.append(barra);
            encabezado.classList.add('em-detailTop');
            const cerrar = encabezado.querySelector('button');
            cerrar.textContent = 'Cerrar';
        }
        for (const panel of paneles) panel.setAttribute('role', 'tabpanel');
        for (const pestana of pestanas) {
            pestana.setAttribute('role', 'tab');
            pestana.addEventListener('click', () => activar(pestana));
            pestana.addEventListener('keydown', (evento) => {
                const actual = pestanas.indexOf(pestana);
                const destinos = {ArrowRight: (actual + 1) % pestanas.length,
                    ArrowLeft: (actual + pestanas.length - 1) % pestanas.length, Home: 0, End: pestanas.length - 1};
                if (!Object.hasOwn(destinos, evento.key)) return;
                evento.preventDefault();
                activar(pestanas[destinos[evento.key]], true);
            });
        }
        activar(pestanas.find(pestana => pestana.dataset.emPestana === dialogo?.dataset.fichaPestana) ?? pestanas[0]);
    });

    raiz.querySelectorAll('[data-em-turno]').forEach((fila) => {
        const dia = fila.querySelector('input[type="checkbox"]');
        const horas = fila.querySelectorAll('input[type="time"]');
        const actualizar = () => {
            for (const campo of horas) {
                campo.disabled = !dia.checked;
                campo.required = dia.checked;
            }
        };
        dia.addEventListener('change', actualizar);
        actualizar();
    });
}

iniciarFichas(document);
document.addEventListener('erp:contenido', evento => iniciarFichas(evento.target));
document.addEventListener('erp:empleados-actualizar', async (evento) => {
    const lista = document.querySelector('[data-empleados-lista]');
    if (!lista) return;
    try {
        const respuesta = await fetch(location.href, {headers: {Accept: 'text/html'}, cache: 'no-store'});
        if (!respuesta.ok || respuesta.redirected) return;
        const datos = new DOMParser().parseFromString(await respuesta.text(), 'text/html');
        const nueva = datos.querySelector('[data-empleados-lista]');
        if (!nueva) return;
        const restaurar = lista.contains(document.activeElement);
        lista.replaceChildren(...nueva.childNodes);
        if (restaurar) {
            const enlace = Array.from(lista.querySelectorAll('a')).find(a => a.href === evento.detail.href);
            (enlace ?? lista).focus({preventScroll: true});
        }
    } catch {
        // La lista será consultada de nuevo en la siguiente visita.
    }
});
