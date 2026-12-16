'use strict';

(() => {
    const formularios = new WeakSet();
    const numeros = new Intl.NumberFormat('es-PE');

    function leerDecimal(texto, escala) {
        const coincidencia = /^(\d{1,8})(?:\.(\d{1,4}))?$/.exec(texto);
        if (!coincidencia || (coincidencia[2]?.length ?? 0) > escala) return null;
        return BigInt(coincidencia[1] + (coincidencia[2] ?? '').padEnd(escala, '0'));
    }

    function formatoDecimal(valor, escala, fijo = false) {
        const base = 10n ** BigInt(escala);
        const entero = numeros.format(valor / base);
        const decimal = (valor % base).toString().padStart(escala, '0');
        const visible = fijo ? decimal : decimal.replace(/0+$/, '');
        return visible ? entero + '.' + visible : entero;
    }

    function actualizar(formulario) {
        let total = 0n;
        let incompleto = false;
        for (const fila of formulario.querySelectorAll('[data-compra-linea]')) {
            const insumo = fila.querySelector('[data-compra-insumo]').selectedOptions[0];
            const cantidad = fila.querySelector('[data-compra-cantidad]').value;
            const precio = fila.querySelector('[data-compra-precio]').value;
            const compradas = leerDecimal(cantidad, 3);
            const factor = leerDecimal(fila.querySelector('[data-compra-factor]').value || '1', 3);
            const costo = leerDecimal(precio, 4);
            const conversion = fila.querySelector('.ab-compra-conversion');
            const unidades = conversion.querySelector('[data-compra-unidades]');
            const importe = conversion.querySelector('[data-compra-subtotal]');
            const completa = Boolean(insumo?.value && compradas > 0n && factor > 0n);

            conversion.hidden = !completa;
            unidades.textContent = completa ? 'Al recibir: ' + formatoDecimal(compradas * factor, 6) + ' ' + insumo.dataset.unidad : '';
            importe.hidden = !completa || costo === null;
            if (!importe.hidden) {
                // La compra redondea cada línea a céntimos antes de sumar.
                const subtotal = (compradas * costo + 50000n) / 100000n;
                importe.textContent = 'S/ ' + formatoDecimal(subtotal, 2, true);
                total += subtotal;
            } else if (insumo?.value || cantidad !== '' || precio !== '') {
                incompleto = true;
            }
        }
        const resumen = formulario.querySelector('[data-compra-resumen]');
        resumen.hidden = false;
        resumen.querySelector('[data-compra-pendientes]').hidden = !incompleto;
        const importe = resumen.querySelector('[data-compra-total]');
        const texto = 'S/ ' + formatoDecimal(total, 2, true);
        if (importe.value !== texto) importe.value = texto;
    }

    function iniciar(raiz) {
        raiz.querySelectorAll('[data-compra-pedido]').forEach(formulario => {
            if (formularios.has(formulario)) return;
            formularios.add(formulario);
            const lista = formulario.querySelector('[data-filas]');
            const refrescar = () => actualizar(formulario);
            lista.addEventListener('input', refrescar);
            lista.addEventListener('change', refrescar);
            new MutationObserver(refrescar).observe(lista, {childList: true});
            refrescar();
        });
    }

    iniciar(document);
    document.addEventListener('erp:contenido', evento => iniciar(evento.target));
})();
