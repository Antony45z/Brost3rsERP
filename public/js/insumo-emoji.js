'use strict';

function activarEmojis(raiz) {
    raiz.querySelectorAll('[data-selector-emoji]').forEach(selector => {
        const abrir = selector.querySelector('[data-abrir-emoji]');
        const campo = selector.querySelector('input');
        const panel = selector.querySelector('.inv-emojis');
        const opciones = Array.from(panel.querySelectorAll('[data-emoji]'));
        abrir.hidden = false;

        function mostrar(visible) {
            panel.hidden = !visible;
            abrir.setAttribute('aria-expanded', String(visible));
            if (visible) {
                const actual = opciones.find(boton => boton.dataset.emoji === campo.value);
                (actual ?? opciones[0]).focus();
            }
        }

        abrir.addEventListener('click', () => mostrar(panel.hidden));
        selector.addEventListener('focusout', evento => {
            if (!selector.contains(evento.relatedTarget)) mostrar(false);
        });
        panel.addEventListener('click', evento => {
            const boton = evento.target.closest('[data-emoji]');
            if (!boton) return;
            campo.value = boton.dataset.emoji;
            campo.dispatchEvent(new Event('input', {bubbles: true}));
            mostrar(false);
            abrir.focus();
        });
        selector.addEventListener('keydown', evento => {
            if (panel.hidden) return;
            if (evento.key === 'Escape') {
                evento.preventDefault();
                mostrar(false);
                abrir.focus();
                return;
            }
            const indice = opciones.indexOf(evento.target);
            if (indice < 0) return;
            const columnas = getComputedStyle(evento.target.parentElement).gridTemplateColumns.split(' ').length;
            const avance = {ArrowLeft: -1, ArrowRight: 1, ArrowUp: -columnas, ArrowDown: columnas}[evento.key];
            if (avance) {
                evento.preventDefault();
                opciones[indice + avance]?.focus();
            }
        });
    });
}

activarEmojis(document);
document.addEventListener('erp:contenido', evento => activarEmojis(evento.target));
