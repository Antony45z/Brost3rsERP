'use strict';

const ojo = document.getElementById('eyeBtn');
ojo?.addEventListener('click', () => {
    const campo = document.getElementById('passwordInput');
    const visible = campo.type === 'password';
    campo.type = visible ? 'text' : 'password';
    ojo.setAttribute('aria-pressed', String(visible));
    ojo.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
    document.getElementById('eyeOpen').toggleAttribute('hidden', visible);
    document.getElementById('eyeClosed').toggleAttribute('hidden', !visible);
});

const formulario = document.getElementById('loginForm');
const ingresar = document.getElementById('loginBtn');
const errorAcceso = document.getElementById('loginError');
errorAcceso?.focus();

const espera = Number(formulario?.dataset.retrySeconds);
const receptor = formulario?.querySelector('[data-verificacion]');
const mensaje = formulario?.querySelector('[data-mensaje]');
const progreso = document.getElementById('loginProgress');
const token = formulario?.elements.captcha;
let bloqueado = espera > 0;
let verificando = false;
let enviando = false;
let widget = null;

function actualizarBoton() {
    ingresar.disabled = bloqueado || (receptor && widget === null) || verificando || enviando;
}

function mostrarValidacion() {
    if (window.Swal?.isVisible()) return;
    if (window.Swal) {
        window.Swal.fire({
            // El desafío de reCAPTCHA debe poder recibir el foco mientras se valida.
            toast: true,
            position: 'center',
            titleText: 'Validando…',
            showConfirmButton: false,
            customClass: {container: 'login-validation', popup: 'login-validationPopup'},
            didOpen: () => window.Swal.showLoading(),
        });
        return;
    }
    progreso.textContent = 'Validando…';
    progreso.hidden = false;
}

function restablecer(texto) {
    if (token) token.value = '';
    verificando = false;
    enviando = false;
    if (window.Swal?.isVisible()) window.Swal.close();
    progreso.hidden = true;
    if (mensaje && texto) mensaje.textContent = texto;
    actualizarBoton();
}

if (formulario && ingresar) {
    if (bloqueado) {
        const estado = document.getElementById('loginRetryStatus');
        estado.hidden = false;
        estado.textContent = 'El botón se habilitará cuando termine la espera.';
        window.setTimeout(() => {
            bloqueado = false;
            estado.textContent = 'Ya puedes volver a intentar.';
            actualizarBoton();
        }, espera * 1000);
    }
    actualizarBoton();
    formulario.addEventListener('submit', (evento) => {
        if (ingresar.disabled) {
            evento.preventDefault();
            return;
        }

        mostrarValidacion();
        if (!receptor || token.value) {
            enviando = true;
            actualizarBoton();
            return;
        }

        evento.preventDefault();
        verificando = true;
        actualizarBoton();
        try {
            window.grecaptcha.reset(widget);
            window.grecaptcha.execute(widget);
        } catch {
            restablecer('No se pudo iniciar la verificación. Vuelve a intentar.');
        }
    });

    window.addEventListener('pageshow', (evento) => {
        if (evento.persisted) restablecer();
    });
}

if (receptor?.dataset.sitio) {
    const errorCarga = 'No se pudo cargar reCAPTCHA. Recarga la página para volver a intentar.';
    const esperaCarga = window.setTimeout(() => {
        if (widget === null) restablecer(errorCarga);
    }, 10000);

    window.brost3rsRecaptchaLista = () => {
        window.clearTimeout(esperaCarga);
        try {
            widget = window.grecaptcha.render(receptor, {
                sitekey: receptor.dataset.sitio,
                size: 'invisible',
                callback: (resultado) => {
                    if (!verificando || !resultado) return;
                    token.value = resultado;
                    verificando = false;
                    actualizarBoton();
                    formulario.requestSubmit();
                },
                'expired-callback': () => restablecer('La verificación venció. Pulsa Ingresar para repetirla.'),
                'error-callback': () => restablecer('La verificación no está disponible. Vuelve a intentar.'),
            });
            mensaje.textContent = 'La verificación de seguridad se realizará al ingresar.';
            actualizarBoton();
        } catch {
            restablecer(errorCarga);
        }
    };

    const api = document.createElement('script');
    api.src = 'https://www.google.com/recaptcha/api.js?onload=brost3rsRecaptchaLista&render=explicit&hl=es';
    api.addEventListener('error', () => {
        window.clearTimeout(esperaCarga);
        restablecer(errorCarga);
    }, {once: true});
    document.head.append(api);

}
