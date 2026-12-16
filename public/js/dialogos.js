'use strict';

(() => {
    if (typeof HTMLDialogElement === 'undefined' || typeof HTMLDialogElement.prototype.showModal !== 'function') return;

    let numeroDialogo = 0;
    const enviando = new WeakSet();

    function crearDialogo(titulo, clase, control, alCerrar) {
        const dialogo = document.createElement('dialog');
        const encabezado = document.createElement('header');
        const nombre = document.createElement('h2');
        const cerrar = document.createElement('button');
        const error = document.createElement('div');
        const cuerpo = document.createElement('div');

        dialogo.className = 'erp-dialogo ' + clase;
        dialogo.dataset.dialogo = '';
        nombre.id = 'erp-dialogo-' + ++numeroDialogo;
        nombre.textContent = titulo;
        dialogo.setAttribute('aria-labelledby', nombre.id);
        encabezado.className = 'erp-dialogo-encabezado';
        cerrar.type = 'button';
        cerrar.className = 'erp-dialogo-cerrar';
        cerrar.setAttribute('aria-label', 'Cerrar');
        cerrar.textContent = '×';
        cerrar.addEventListener('click', () => dialogo.close());
        encabezado.append(nombre, cerrar);

        error.className = 'notice error erp-dialogo-error';
        error.tabIndex = -1;
        error.hidden = true;
        cuerpo.className = 'erp-dialogo-contenido';

        dialogo.addEventListener('cancel', (evento) => {
            if (enviando.has(dialogo)) evento.preventDefault();
        });
        dialogo.addEventListener('close', () => {
            alCerrar?.(cuerpo);
            dialogo.remove();
            if (control.isConnected) control.focus({preventScroll: true});
        }, {once: true});
        dialogo.append(encabezado, error, cuerpo);
        const padre = control.closest('dialog[open]');
        (padre ?? document.getElementById('contenido')).append(dialogo);

        return {dialogo, nombre, cuerpo, error};
    }

    function activarPaneles(raiz) {
        raiz.querySelectorAll('details[data-dialogo-panel]').forEach((panel) => {
            if (panel.dataset.dialogoActivo) return;
            const resumen = panel.firstElementChild;
            if (!resumen?.matches('summary')) return;
            const accion = document.createElement('button');
            accion.type = 'button';
            accion.className = panel.dataset.dialogoBoton || 'erp-dialogo-accion';
            accion.setAttribute('aria-haspopup', 'dialog');
            accion.append(...Array.from(resumen.childNodes, (nodo) => nodo.cloneNode(true)));
            const abrirAlCargar = panel.open;
            const origen = panel.closest('dialog[data-ruta]')?.dataset.ruta;

            panel.dataset.dialogoActivo = '1';
            panel.before(accion);
            panel.hidden = true;
            accion.addEventListener('click', () => {
                const contenido = Array.from(panel.childNodes).filter(nodo => nodo !== resumen);
                const {dialogo, cuerpo} = crearDialogo(panel.dataset.dialogoTitulo || resumen.textContent.trim(), panel.dataset.dialogoPanel, accion, (area) => {
                    panel.append(...area.childNodes);
                });
                if (origen) dialogo.dataset.ruta = origen;
                cuerpo.append(...contenido);
                cuerpo.querySelectorAll('[data-cerrar-dialogo]').forEach((boton) => {
                    boton.hidden = false;
                    boton.onclick = () => dialogo.close();
                });
                dialogo.showModal();
            });
            if (abrirAlCargar) accion.click();
        });
    }

    function renombrarId(raiz, prefijo) {
        raiz.querySelectorAll('[id]').forEach(nodo => { nodo.id = prefijo + nodo.id; });
        const referencias = ['for', 'form', 'list', 'aria-labelledby', 'aria-describedby', 'aria-controls', 'aria-errormessage'];
        raiz.querySelectorAll(referencias.map(nombre => '[' + nombre + ']').join(',')).forEach((nodo) => {
            referencias.forEach((atributo) => {
                const valor = nodo.getAttribute(atributo);
                if (valor) nodo.setAttribute(atributo, valor.trim().split(/\s+/).map(id => prefijo + id).join(' '));
            });
        });
        raiz.querySelectorAll('a[href^="#"]').forEach((enlace) => {
            if (enlace.hash.length > 1) enlace.hash = prefijo + enlace.hash.slice(1);
        });
        raiz.querySelectorAll('template').forEach(plantilla => renombrarId(plantilla.content, prefijo));
    }

    async function abrirRuta(enlace) {
        const peticion = new AbortController();
        const {dialogo, nombre, cuerpo, error} = crearDialogo(enlace.dataset.dialogoTitulo || enlace.textContent.trim(),
            enlace.dataset.dialogoRuta, enlace, () => peticion.abort());
        if (enlace.dataset.dialogoCierre) {
            const cerrar = dialogo.querySelector(':scope > header button');
            cerrar.textContent = enlace.dataset.dialogoCierre;
            cerrar.setAttribute('aria-label', enlace.dataset.dialogoCierre);
        }
        if (enlace.hasAttribute('data-dialogo-ficha')) {
            dialogo.dataset.dialogoFicha = '';
            if (enlace.hasAttribute('data-dialogo-cuenta-nueva')) dialogo.dataset.dialogoCuentaNueva = '';
            dialogo.addEventListener('close', () => {
                if (dialogo.hasAttribute('data-ficha-actualizada')) {
                    document.dispatchEvent(new CustomEvent('erp:empleados-actualizar', {detail: enlace}));
                }
            }, {once: true});
        }
        if (enlace.hasAttribute('data-dialogo-compra')) {
            dialogo.dataset.dialogoCompra = '';
            dialogo.addEventListener('close', () => {
                if (dialogo.hasAttribute('data-ficha-actualizada')) location.reload();
            }, {once: true});
        }
        const carga = document.createElement('p');
        carga.setAttribute('role', 'status');
        carga.textContent = 'Cargando…';
        cuerpo.append(carga);
        dialogo.showModal();

        try {
            const respuesta = await fetch(enlace.href, {signal: peticion.signal, headers: {Accept: 'text/html'}});
            if (!dialogo.open) return;
            if (respuesta.redirected) {
                window.location.assign(respuesta.url);
                return;
            }
            if (!respuesta.ok) throw new Error('No se pudo abrir la vista');
            await mostrarContenido({dialogo, nombre, cuerpo}, respuesta, enlace.dataset.dialogoFragmento);
        } catch (fallo) {
            if (fallo.name === 'AbortError') return;
            const directo = document.createElement('a');
            directo.href = enlace.href;
            directo.textContent = 'Abrir en una página';
            error.hidden = false;
            error.replaceChildren('No se pudo abrir el formulario. ', directo);
            cuerpo.replaceChildren();
            error.focus();
        }
    }

    async function mostrarContenido({dialogo, nombre, cuerpo}, respuesta, fragmento, mostrarConfirmacion = false) {
        const documento = new DOMParser().parseFromString(await respuesta.text(), 'text/html');
        const contenido = fragmento
            ? Array.from(documento.querySelectorAll('[data-dialogo-fragmento]'))
                .find(parte => parte.dataset.dialogoFragmento === fragmento)
            : documento.getElementById('contenido');
        if (!dialogo.open) return;
        const confirmacion = mostrarConfirmacion ? documento.querySelector('[data-alerta-registro]') : null;
        if (!contenido) throw new Error('No se encontró el formulario');
        const encabezado = contenido.matches('details') ? contenido.firstElementChild : contenido.querySelector('[data-dialogo-titulo], h1');
        if (encabezado) {
            nombre.textContent = encabezado.textContent.trim();
            encabezado.remove();
        }
        contenido.querySelectorAll('[data-dialogo-omitir], script').forEach(nodo => nodo.remove());
        renombrarId(contenido, nombre.id + '-');
        dialogo.dataset.ruta = respuesta.url;
        cuerpo.replaceChildren(...contenido.childNodes);
        cuerpo.querySelectorAll('[data-cerrar-dialogo]').forEach(boton => {
            boton.hidden = false;
            boton.onclick = () => dialogo.close();
        });
        if (confirmacion) {
            cuerpo.prepend(confirmacion);
            cuerpo.dispatchEvent(new CustomEvent('erp:registro', {
                bubbles: true, detail: {aviso: confirmacion, contenedor: dialogo},
            }));
        }
        cuerpo.dispatchEvent(new CustomEvent('erp:contenido', {bubbles: true}));
    }

    async function recargarFicha(ficha, destino, guardado = true) {
        const nueva = ficha.hasAttribute('data-dialogo-cuenta-nueva');
        const ruta = nueva || ficha.hasAttribute('data-dialogo-compra') ? destino.href : ficha.dataset.ruta;
        const respuesta = await fetch(ruta, {headers: {Accept: 'text/html'}, cache: 'no-store'});
        if (respuesta.redirected) {
            window.location.assign(respuesta.url);
            return;
        }
        if (!respuesta.ok) throw new Error('No se pudo actualizar la ficha');
        if (!ficha.open) return;

        if (guardado) ficha.dataset.fichaActualizada = '';
        ficha.querySelectorAll('dialog[open]').forEach(dialogo => dialogo.close());
        delete ficha.dataset.dialogoCuentaNueva;
        const nombre = ficha.querySelector(':scope > header h2');
        const cuerpo = ficha.querySelector(':scope > .erp-dialogo-contenido');
        await mostrarContenido({dialogo: ficha, nombre, cuerpo}, respuesta, null, guardado);
        if (nueva) ficha.classList.add('em-detail');
        ficha.scrollTo({top: 0, left: 0});
        ficha.querySelector(':scope > header button').focus({preventScroll: true});
    }

    function mostrarErrores(dialogo, formulario, datos) {
        const area = dialogo.querySelector(':scope > .erp-dialogo-error');
        const lista = document.createElement('ul');
        const errores = Object.entries(datos.errors ?? {});
        for (const [campo, mensajes] of errores) {
            const [nombre, ...partes] = campo.split('.');
            const control = formulario.elements.namedItem(nombre + partes.map(parte => '[' + parte + ']').join(''));
            if (control instanceof HTMLElement && !control.hasAttribute('aria-invalid')) {
                control.setAttribute('aria-invalid', 'true');
                control.dataset.dialogoInvalido = '';
            }
            for (const texto of mensajes) {
                const elemento = document.createElement('li');
                elemento.textContent = texto;
                lista.append(elemento);
            }
        }

        area.replaceChildren(lista.childElementCount ? lista : document.createTextNode(datos.message || 'Revisa los datos del formulario.'));
        area.hidden = false;
        area.focus();
    }

    document.addEventListener('click', (evento) => {
        const actualizacion = evento.target.closest('a[data-em-actualizar]');
        const ficha = actualizacion?.closest('[data-dialogo-ficha]');
        if (ficha && evento.button === 0 && !evento.ctrlKey && !evento.metaKey && !evento.shiftKey && !evento.altKey) {
            evento.preventDefault();
            recargarFicha(ficha, new URL(actualizacion.href), false).catch(() => {
                window.location.assign(actualizacion.href);
            });
            return;
        }
        const enlace = evento.target.closest('a[data-dialogo-ruta]');
        if (!enlace || evento.defaultPrevented || evento.button !== 0 || evento.ctrlKey || evento.metaKey
            || evento.shiftKey || evento.altKey || enlace.origin !== location.origin) return;
        evento.preventDefault();
        abrirRuta(enlace);
    });

    document.addEventListener('submit', async (evento) => {
        const formulario = evento.target;
        const dialogo = formulario.closest('dialog[data-dialogo]');
        if (!dialogo || formulario.method !== 'post' || new URL(formulario.action).origin !== location.origin
            || evento.defaultPrevented) return;
        evento.preventDefault();
        if (enviando.has(dialogo)) return;

        const datos = new FormData(formulario, evento.submitter ?? undefined);
        const accion = evento.submitter;
        const cerrar = dialogo.querySelector(':scope > header button');
        const area = dialogo.querySelector(':scope > .erp-dialogo-error');
        const referrer = dialogo.dataset.ruta ?? location.href;

        area.hidden = true;
        formulario.querySelectorAll('[data-dialogo-invalido]').forEach((control) => {
            control.removeAttribute('aria-invalid');
            delete control.dataset.dialogoInvalido;
        });
        enviando.add(dialogo);
        if (accion) accion.disabled = true;
        cerrar.disabled = true;
        formulario.setAttribute('aria-busy', 'true');

        try {
            const respuesta = await fetch(formulario.action, {
                method: 'POST', body: datos, referrer,
                headers: {Accept: 'application/json', 'X-ERP-Modal': '1'}
            });
            if (respuesta.status === 401 || respuesta.status === 419) {
                mostrarErrores(dialogo, formulario, {message: 'La sesión venció. Vuelve a cargar la página antes de continuar.'});
                return;
            }
            if (respuesta.status === 403) {
                mostrarErrores(dialogo, formulario, {message: 'Tu cuenta no tiene permiso para realizar esta acción.'});
                return;
            }
            const resultado = await respuesta.json();
            if (respuesta.status === 422) {
                mostrarErrores(dialogo, formulario, resultado);
                return;
            }
            if (!respuesta.ok || !resultado.destino) throw new Error('Respuesta inesperada');
            const destino = new URL(resultado.destino, location.href);
            if (destino.origin !== location.origin) throw new Error('Redirección no válida');
            const ficha = dialogo.closest('[data-dialogo-ficha], [data-dialogo-compra]');
            if (ficha) {
                await recargarFicha(ficha, destino);
            } else {
                // La respuesta puede apuntar al editor independiente. Conserva la pantalla de origen y sus filtros.
                window.location.reload();
            }
        } catch {
            mostrarErrores(dialogo, formulario, {message: 'No se pudo confirmar el guardado. Revisa el registro antes de intentarlo otra vez.'});
        } finally {
            enviando.delete(dialogo);
            if (accion) accion.disabled = false;
            cerrar.disabled = false;
            formulario.removeAttribute('aria-busy');
        }
    });

    activarPaneles(document);
    const inicial = document.querySelector('a[data-dialogo-ruta][data-dialogo-al-cargar]');
    if (inicial) abrirRuta(inicial);
    document.addEventListener('erp:contenido', evento => activarPaneles(evento.target));
})();
