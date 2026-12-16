'use strict';

(() => {
    const formulario = document.querySelector('[data-pos-directa]');
    if (!formulario) return;

    const recetas = JSON.parse(formulario.dataset.recetas);
    const cliente = formulario.elements.cliente_id;
    const beneficio = formulario.elements.beneficio;
    const panel = formulario.querySelector('[data-beneficio-panel]');
    const mensaje = formulario.querySelector('[data-beneficio-mensaje]');
    const registrar = formulario.querySelector('[data-pos-registrar]');
    const stock = formulario.querySelector('[data-pos-stock]');
    const rechazo = formulario.querySelector('[data-pos-rechazo]');
    const moneda = new Intl.NumberFormat('es-PE', {style: 'currency', currency: 'PEN'});
    let peticion;
    let porcentaje = 0;

    function actualizar() {
        const elegida = beneficio.value;
        const opciones = [new Option('Sin descuento', '')];
        const consumo = new Map();
        let subtotal = 0;
        let precioElegido = 0;
        let productos = 0;
        let saldoSuficiente = true;
        let cantidadesValidas = true;
        for (const fila of formulario.querySelectorAll('[data-fila]')) {
            const producto = fila.querySelector('select').selectedOptions[0];
            const campoCantidad = fila.querySelector('input');
            if (!producto?.value) continue;

            const cantidad = campoCantidad.valueAsNumber;
            const receta = recetas[producto.value];
            if (!Number.isInteger(cantidad) || cantidad < 1 || cantidad > 1000 || !receta) {
                cantidadesValidas = false;
                continue;
            }
            const precio = Math.round(Number(producto.dataset.precio) * 100);
            productos++;
            subtotal += precio * cantidad;
            opciones.push(new Option(producto.dataset.nombre, producto.value));
            if (producto.value === elegida) precioElegido = precio;

            for (const [id, {unitario, saldo}] of Object.entries(receta)) {
                const uso = (consumo.get(id) ?? 0) + consumoEnMilesimas(unitario, cantidad);
                consumo.set(id, uso);
                if (uso > saldo) saldoSuficiente = false;
            }
        }

        for (const fila of formulario.querySelectorAll('[data-fila]')) {
            const campoCantidad = fila.querySelector('input');
            const receta = recetas[fila.querySelector('select').value];
            const actual = campoCantidad.valueAsNumber;
            if (!receta || !Number.isInteger(actual) || actual < 1 || actual > 1000) continue;
            let maximo = 1000;
            for (const [id, {unitario, saldo}] of Object.entries(receta)) {
                const disponible = saldo - (consumo.get(id) ?? 0) + consumoEnMilesimas(unitario, actual);
                maximo = Math.min(maximo, Math.floor((disponible * 10000 + 4999) / unitario));
            }
            campoCantidad.max = String(Math.max(1, maximo));
        }

        beneficio.replaceChildren(...opciones);
        beneficio.value = opciones.some(opcion => opcion.value === elegida) ? elegida : '';
        panel.hidden = !porcentaje || !productos;
        beneficio.disabled = panel.hidden;
        if (panel.hidden) beneficio.value = '';
        registrar.disabled = !productos || !saldoSuficiente || !cantidadesValidas;
        stock.hidden = saldoSuficiente && cantidadesValidas;
        stock.textContent = !saldoSuficiente ? 'El carrito supera el stock disponible. Reduce las cantidades o cambia de pieza.' :
            (!cantidadesValidas ? 'Revisa las cantidades del carrito.' : '');

        const descuento = beneficio.value ? Math.floor((precioElegido * porcentaje + 5000) / 10000) : 0;
        formulario.querySelector('[data-pos-importe]').textContent = moneda.format(subtotal / 100);
        formulario.querySelector('[data-pos-descuento-fila]').hidden = !descuento;
        formulario.querySelector('[data-pos-descuento]').textContent = '− ' + moneda.format(descuento / 100);
        const total = (subtotal - descuento) / 100;
        formulario.elements.esperado.value = total.toFixed(2);
        formulario.querySelector('[data-pos-total-final]').textContent = moneda.format(total);
        formulario.querySelector('[data-pos-resumen-movil]').textContent = moneda.format(total);
    }

    async function consultar(seleccionAnterior = '') {
        peticion?.abort();
        porcentaje = 0;
        beneficio.value = '';
        actualizar();
        const url = cliente.value === '1' ? null : cliente.dataset.beneficio.replace(/0$/, cliente.value);
        mensaje.hidden = !url;
        if (!url) return;

        const actual = peticion = new AbortController();
        mensaje.textContent = 'Consultando el beneficio…';
        try {
            const respuesta = await fetch(url, {
                signal: actual.signal, headers: {Accept: 'application/json'}, cache: 'no-store',
            });
            if (!respuesta.ok) throw new Error('Beneficio no disponible');
            const datos = await respuesta.json();
            if (actual.signal.aborted) return;
            porcentaje = datos.disponible ? Math.round(Number(datos.porcentaje) * 100) : 0;
            mensaje.textContent = porcentaje ? 'El cliente tiene un beneficio disponible.' : 'El cliente aún no tiene un beneficio disponible.';
            formulario.querySelector('[data-beneficio-detalle]').textContent =
                porcentaje ? (porcentaje / 100).toLocaleString('es-PE') + ' % en una unidad del producto elegido.' : '';
            actualizar();
            if (seleccionAnterior && !beneficio.disabled) {
                beneficio.value = seleccionAnterior;
                actualizar();
            }
        } catch {
            if (!actual.signal.aborted) mensaje.textContent = 'No se pudo consultar el beneficio. Puedes continuar sin descuento.';
        }
    }

    const catalogo = formulario.querySelector('[data-pos-productos]');
    catalogo?.addEventListener('click', (evento) => {
        const boton = evento.target.closest('[data-pos-opcion]');
        const detalles = boton?.closest('details');
        if (!detalles) return;
        detalles.open = false;
        detalles.querySelector('summary').focus();
    });
    formulario.querySelector('[data-pos-total]').hidden = false;
    formulario.addEventListener('erp:carrito', () => {
        if (rechazo) rechazo.hidden = true;
        actualizar();
    });
    beneficio.addEventListener('change', actualizar);
    cliente.addEventListener('change', () => consultar());
    consultar(beneficio.dataset.beneficioElegido);
})();
