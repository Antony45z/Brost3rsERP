'use strict';

(() => {
    const tablero = document.querySelector('[data-cocina-tablero]');
    if (!tablero) return;
    const recargar = document.querySelector('[data-cocina-actualizar]');
    const mensaje = document.querySelector('[data-cocina-sync]');
    const sonido = document.querySelector('[data-cocina-sonido]');
    const tandas = nodo => new Set(Array.from(nodo.querySelectorAll('[data-tanda]'), elemento => elemento.dataset.tanda));
    let conocidas = tandas(tablero);
    let ocupado = false;
    let ultimaRespuesta;
    let audio;

    if (window.AudioContext) {
        sonido.hidden = false;
        sonido.addEventListener('click', async () => {
            try {
                audio ??= new AudioContext();
                const activar = sonido.getAttribute('aria-pressed') === 'false';
                if (activar) await audio.resume();
                sonido.setAttribute('aria-pressed', String(activar));
                sonido.textContent = activar ? 'Silenciar' : 'Activar sonido';
            } catch {
                mensaje.textContent = 'El navegador no pudo activar el sonido.';
            }
        });
    }

    async function actualizar() {
        if (ocupado || document.hidden || tablero.contains(document.activeElement) || document.querySelector('dialog[open]')) return;
        ocupado = true;
        try {
            const respuesta = await fetch(recargar.href, {headers: {Accept: 'text/html'}, cache: 'no-store'});
            if (!respuesta.ok || respuesta.redirected) throw new Error('No se recibió el tablero');
            const siguiente = new DOMParser().parseFromString(await respuesta.text(), 'text/html').querySelector('[data-cocina-tablero]');
            if (!siguiente) throw new Error('Falta el tablero');
            if (tablero.contains(document.activeElement) || document.querySelector('dialog[open]')) return;
            const nuevas = tandas(siguiente);
            if (audio?.state === 'running' && sonido.getAttribute('aria-pressed') === 'true' && [...nuevas].some(id => !conocidas.has(id))) {
                const nota = audio.createOscillator();
                const volumen = audio.createGain();
                nota.frequency.value = 720;
                volumen.gain.setValueAtTime(0.12, audio.currentTime);
                volumen.gain.exponentialRampToValueAtTime(0.001, audio.currentTime + 0.22);
                nota.connect(volumen).connect(audio.destination);
                nota.start();
                nota.stop(audio.currentTime + 0.22);
            }
            conocidas = nuevas;
            if (ultimaRespuesta !== siguiente.innerHTML) {
                ultimaRespuesta = siguiente.innerHTML;
                tablero.replaceChildren(...siguiente.childNodes);
                tablero.dispatchEvent(new CustomEvent('erp:contenido', {bubbles: true}));
            }
            mensaje.textContent = '';
        } catch {
            mensaje.textContent = 'No se pudieron actualizar los pedidos. Usa Actualizar para intentarlo de nuevo.';
        } finally {
            ocupado = false;
        }
    }

    window.setInterval(actualizar, 8000);
})();
