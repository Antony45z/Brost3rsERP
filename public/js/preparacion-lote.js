'use strict';

function iniciarLotes(raiz) {
    const formato = new Intl.NumberFormat('es-PE', {maximumFractionDigits: 3, useGrouping: false});
    raiz.querySelectorAll('[data-lote]').forEach(formulario => {
        const cantidad = formulario.elements.cantidad;
        const origenes = formulario.querySelectorAll('[data-origen-lote]');
        const resultados = formulario.querySelectorAll('[data-resultado-lote]');
        const actualizar = (ajustar) => {
            const tandas = cantidad.valueAsNumber;
            if (!Number.isFinite(tandas) || tandas <= 0) return;
            for (const vista of origenes) vista.textContent = formato.format(Number(vista.dataset.origenLote) * tandas);
            for (const campo of resultados) {
                const esperado = Math.round(Number(campo.dataset.resultadoLote) * tandas * 1000) / 1000;
                campo.max = String(esperado);
                if (ajustar && !campo.dataset.editado) campo.value = String(esperado);
            }
        };
        cantidad.addEventListener('input', () => actualizar(true));
        resultados.forEach(campo => campo.addEventListener('input', () => campo.dataset.editado = ''));
        actualizar(false);
    });
}

iniciarLotes(document);
document.addEventListener('erp:contenido', evento => iniciarLotes(evento.target));
