'use strict';

const pregunta = document.querySelector('#rpForm textarea[name=pregunta]');
if (pregunta) {
    document.querySelectorAll('[data-pregunta]').forEach((boton) => {
        boton.addEventListener('click', () => {
            pregunta.value = boton.dataset.pregunta;
            pregunta.focus();
        });
    });
}

document.querySelectorAll('[data-reporte-grafico]').forEach(grafico => {
    const puntos = JSON.parse(grafico.dataset.reporteGrafico);
    const selector = grafico.querySelector('select');
    const area = grafico.querySelector('[data-area-grafico]');
    const nombre = grafico.dataset.metrica;
    const minimo = Math.min(0, ...puntos.map(([, v]) => v));
    const maximo = Math.max(0, ...puntos.map(([, v]) => v));
    const rango = maximo - minimo || 1;
    const escalaX = valor => 160 + (valor - minimo) * 450 / rango;
    const decimal = new Intl.NumberFormat('es-PE', {maximumFractionDigits: 2});

    function svg(tipo, atributos, texto) {
        const nodo = document.createElementNS('http://www.w3.org/2000/svg', tipo);
        for (const [clave, valor] of Object.entries(atributos)) nodo.setAttribute(clave, valor);
        if (texto) nodo.textContent = texto;
        return nodo;
    }

    function dibujar() {
        const barras = selector.value === 'barras';
        const altura = barras ? puntos.length * 28 + 10 : 230;
        const lienzo = svg('svg', {viewBox: '0 0 700 ' + altura, role: 'img', 'aria-label': nombre + ' por resultado'});
        const x = i => 50 + i * 600 / (puntos.length - 1);
        const y = v => 180 - (v - minimo) * 155 / rango;
        if (barras) {
            lienzo.append(svg('line', {x1: escalaX(0), x2: escalaX(0), y1: 0, y2: altura, stroke: 'var(--color-border-2)'}));
        } else {
            lienzo.append(svg('line', {x1: 50, x2: 650, y1: y(0), y2: y(0), stroke: 'var(--color-border-2)'}));
            lienzo.append(svg('polyline', {points: puntos.map(([, v], i) => x(i) + ',' + y(v)).join(' '), fill: 'none', stroke: 'var(--color-accent)', 'stroke-width': 3}));
        }
        puntos.forEach(([etiqueta, valor], i) => {
            const texto = etiqueta + ': ' + decimal.format(valor);
            if (barras) {
                const base = i * 28 + 5;
                lienzo.append(svg('text', {x: 150, y: base + 13, 'text-anchor': 'end', 'font-size': 12}, etiqueta.length > 23 ? etiqueta.slice(0, 22) + '…' : etiqueta));
                const barra = svg('rect', {x: Math.min(escalaX(valor), escalaX(0)), y: base, width: Math.abs(escalaX(valor) - escalaX(0)), height: 18, rx: 3, fill: 'var(--color-accent)'});
                barra.append(svg('title', {}, texto));
                lienzo.append(barra, svg('text', {x: 625, y: base + 13, 'font-size': 12}, decimal.format(valor)));
            } else {
                const punto = svg('circle', {cx: x(i), cy: y(valor), r: 4, fill: 'var(--color-accent)'});
                punto.append(svg('title', {}, texto));
                lienzo.append(punto);
                if (i % Math.max(1, Math.ceil(puntos.length / 6)) === 0) {
                    lienzo.append(svg('text', {x: x(i), y: 205, 'text-anchor': 'middle', 'font-size': 11}, etiqueta.slice(0, 12)));
                }
            }
        });
        area.replaceChildren(lienzo);
    }

    selector.addEventListener('change', dibujar);
    dibujar();
    grafico.hidden = false;
});
