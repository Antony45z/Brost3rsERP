(() => {
    'use strict';
    const clave = 'brostres-theme';
    function aplicar(valor) {
        const oscuro = valor !== 'light';
        document.documentElement.dataset.theme = oscuro ? 'dark' : 'light';
        document.querySelectorAll('[data-theme-toggle]').forEach((boton) => {
            const sol = boton.querySelector('#nbThemeSun');
            const luna = boton.querySelector('#nbThemeMoon');
            const texto = boton.querySelector('[data-theme-label]');
            boton.title = oscuro ? 'Activar modo claro' : 'Activar modo oscuro';
            boton.setAttribute('aria-label', boton.title);
            boton.setAttribute('aria-pressed', String(!oscuro));
            if (sol) sol.toggleAttribute('hidden', !oscuro);
            if (luna) luna.toggleAttribute('hidden', oscuro);
            if (texto) texto.textContent = oscuro ? 'Modo claro' : 'Modo oscuro';
            if (!boton.children.length) boton.textContent = oscuro ? 'Modo claro' : 'Modo oscuro';
        });
    }
    let inicial;
    try { inicial = localStorage.getItem(clave); } catch { /* El tema inicial es oscuro. */ }
    aplicar(inicial);
    document.addEventListener('DOMContentLoaded', () => aplicar(document.documentElement.dataset.theme));
    document.addEventListener('click', (evento) => {
        if (!evento.target.closest('[data-theme-toggle]')) return;
        const tema = document.documentElement.dataset.theme === 'light' ? 'dark' : 'light';
        aplicar(tema);
        try { localStorage.setItem(clave, tema); } catch { /* Conserva el tema durante la visita. */ }
    });
    window.addEventListener('storage', (evento) => {
        if (evento.key === clave) aplicar(evento.newValue);
    });
})();
