'use strict';

const campana = document.getElementById('nbNotifBtn');
const notificaciones = document.getElementById('nbDropdown');
const avisos = document.getElementById('nbKitchenList');
const turno = document.querySelector('[data-turno]');

if (turno) {
    async function actualizarTurno() {
        const horario = turno.querySelector('[data-turno-horario]');
        const entrada = turno.querySelector('[value=entrada]');
        const salida = turno.querySelector('[value=salida]');
        try {
            const respuesta = await fetch(turno.dataset.turno, {headers: {Accept: 'application/json'}, cache: 'no-store'});
            if (!respuesta.ok) throw new Error('No se pudo consultar el turno');
            const estado = await respuesta.json();
            if (horario.textContent !== estado.horario) horario.textContent = estado.horario;
            turno.querySelector('[data-turno-status]').textContent = estado.mensaje;
            entrada.disabled = !estado.entrada;
            salida.disabled = !estado.salida;
        } catch {
            horario.textContent = 'Consulta el turno en Mi perfil.';
            entrada.disabled = true;
            salida.disabled = true;
        }
    }
    actualizarTurno();
    window.setInterval(actualizarTurno, 30000);
}

if (campana && notificaciones) {
    function mostrarNotificaciones(abiertas) {
        notificaciones.hidden = !abiertas;
        campana.setAttribute('aria-expanded', String(abiertas));
    }

    campana.addEventListener('click', () => mostrarNotificaciones(notificaciones.hidden));
    document.addEventListener('click', (evento) => {
        if (!evento.target.closest('[data-notif]')) mostrarNotificaciones(false);
    });
    document.addEventListener('keydown', (evento) => {
        if (evento.key === 'Escape' && !notificaciones.hidden) {
            mostrarNotificaciones(false);
            campana.focus();
        }
    });

    async function actualizarAvisos() {
        try {
            const respuesta = await fetch(avisos.dataset.avisos, {headers: {Accept: 'application/json'}});
            if (!respuesta.ok) return;
            const {listas} = await respuesta.json();
            const badge = document.getElementById('nbBadge');
            badge.textContent = listas;
            badge.hidden = !(listas > 0);
            avisos.querySelector('a').textContent = listas > 0 ? `${listas} pedidos con productos listos` : 'Ver pedidos de mesa';
        } catch {
            // El enlace al módulo sigue disponible si falla el contador.
        }
    }

    if (avisos) {
        actualizarAvisos();
        campana.addEventListener('click', actualizarAvisos);
    }
}
