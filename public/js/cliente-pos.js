'use strict';

document.querySelectorAll('[data-clientes]').forEach(panel => {
    const campo = panel.querySelector('input[type="search"]');
    const cliente = panel.querySelector('[name="cliente_id"]');
    const resultados = panel.querySelector('[role="group"]');
    const estado = panel.querySelector('[data-cliente-estado]');
    let temporizador;
    let peticion;

    function limpiarBusqueda() {
        clearTimeout(temporizador);
        peticion?.abort();
        resultados.replaceChildren();
    }

    function elegir(id, nombre) {
        limpiarBusqueda();
        cliente.value = id;
        campo.value = nombre;
        campo.setCustomValidity('');
        estado.textContent = nombre ? 'Cliente seleccionado.' : 'Venta sin cliente. El DNI es voluntario.';
        cliente.dispatchEvent(new Event('change', {bubbles: true}));
        campo.focus();
    }

    async function buscar(texto) {
        const actual = peticion = new AbortController();
        const url = new URL(panel.dataset.clientes);
        url.searchParams.set('q', texto);
        try {
            const respuesta = await fetch(url, {signal: actual.signal, headers: {Accept: 'application/json'}});
            if (!respuesta.ok) throw new Error('Búsqueda no disponible');
            const filas = await respuesta.json();
            if (actual.signal.aborted) return;
            estado.textContent = filas.length ? 'Elige un cliente de la lista.' : 'Sin coincidencias. Puedes registrar al cliente o continuar sin DNI.';
            for (const fila of filas) {
                const boton = document.createElement('button');
                boton.type = 'button';
                boton.textContent = fila.nombre + (fila.numero_documento ? ' · ' + fila.numero_documento : '');
                boton.addEventListener('click', () => elegir(fila.id, boton.textContent));
                resultados.append(boton);
            }
        } catch {
            if (!actual.signal.aborted) estado.textContent = 'No se pudo buscar. Revisa la conexión e inténtalo otra vez.';
        }
    }

    campo.addEventListener('input', () => {
        limpiarBusqueda();
        if (cliente.value !== '1') {
            cliente.value = '1';
            cliente.dispatchEvent(new Event('change', {bubbles: true}));
        }
        const texto = campo.value.trim();
        campo.setCustomValidity(texto ? 'Selecciona un resultado o continúa sin cliente.' : '');
        estado.textContent = texto ? 'Buscando…' : 'Venta sin cliente. El DNI es voluntario.';
        if (texto) temporizador = setTimeout(() => buscar(texto), 220);
    });

    campo.addEventListener('keydown', evento => {
        if (evento.key === 'ArrowDown' || evento.key === 'Enter') {
            evento.preventDefault();
            resultados.firstElementChild?.focus();
        }
    });
    panel.addEventListener('keydown', evento => {
        if (evento.key === 'Escape' && resultados.childElementCount) {
            evento.preventDefault();
            elegir(1, '');
        }
    });
    panel.querySelector('[data-cliente-limpiar]').addEventListener('click', () => elegir(1, ''));
});
