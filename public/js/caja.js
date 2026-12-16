'use strict';

(() => {
    const cierre = document.querySelector('[data-caja-cierre]');
    if (!cierre) return;

    const contado = cierre.elements.contado;
    const resumen = cierre.querySelector('[data-diferencia]');
    const esperado = Math.round(Number(cierre.dataset.cajaCierre) * 100);
    const etiquetas = {cuadrada: 'Caja cuadrada', sobrante: 'Sobrante', faltante: 'Faltante'};
    const mostrarDiferencia = () => {
        resumen.hidden = !contado.value || !contado.validity.valid;
        if (resumen.hidden) return;

        const diferencia = Math.round(contado.valueAsNumber * 100) - esperado;
        const estado = diferencia === 0 ? 'cuadrada' : diferencia > 0 ? 'sobrante' : 'faltante';
        resumen.dataset.estado = estado;
        resumen.querySelector('.caja-difLabel').textContent = etiquetas[estado];
        const signo = diferencia === 0 ? '' : diferencia > 0 ? '+ ' : '− ';
        resumen.querySelector('.caja-difValue').textContent = signo + 'S/ ' + (Math.abs(diferencia) / 100).toFixed(2);
    };

    contado.addEventListener('input', mostrarDiferencia);
    mostrarDiferencia();
})();
