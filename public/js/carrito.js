'use strict';

function consumoEnMilesimas(unitario, cantidad) {
    return Math.floor((unitario * cantidad + 5000) / 10000);
}

function permiteAgregar(formulario, opcion) {
    const recetas = JSON.parse(formulario.dataset.recetas);
    const rechazo = formulario.querySelector('[data-pos-rechazo]');
    const receta = recetas[opcion];
    if (rechazo) rechazo.hidden = true;
    if (!receta) return false;

    const usado = new Map();
    const reservas = JSON.parse(formulario.dataset.reservas ?? '{}');
    let existe = false;
    for (const fila of formulario.querySelectorAll('[data-fila]')) {
        const clave = fila.querySelector('select').value;
        const cantidad = fila.querySelector('input').valueAsNumber;
        if (!recetas[clave] || !Number.isInteger(cantidad) || cantidad < 1) continue;

        const extra = clave === opcion && !existe;
        existe ||= extra;
        for (const [id, {unitario}] of Object.entries(recetas[clave])) {
            const adicional = consumoEnMilesimas(unitario, cantidad + Number(extra)) - (reservas[clave]?.[id] ?? 0);
            usado.set(id, (usado.get(id) ?? 0) + Math.max(0, adicional));
        }
    }
    const insuficiente = Object.entries(receta).find(([id, {unitario, saldo}]) =>
        (usado.get(id) ?? 0) + (existe ? 0 : consumoEnMilesimas(unitario, 1)) > saldo);
    if (insuficiente) {
        rechazo.hidden = false;
        rechazo.textContent = `No se agregó otra unidad. Stock insuficiente de ${insuficiente[1].nombre}.`;
    }
    return !insuficiente;
}

function iniciarCarritos(raiz) {
    raiz.querySelectorAll('[data-carrito]').forEach((carrito) => {
        const lista = carrito?.querySelector('[data-filas]');
        const plantilla = carrito?.querySelector('template');
        const agregar = carrito?.querySelector('[data-agregar]');

        const formulario = carrito.closest('form');
        const catalogo = formulario.querySelector('[data-pos-productos]');
        const filtros = formulario.querySelector('[data-pos-filtros]');
        if (catalogo) catalogo.hidden = false;
        if (filtros) filtros.hidden = false;
        const busqueda = formulario.querySelector('[data-pos-busqueda]');
        const campo = busqueda?.querySelector('input');
        let categoria = '';
        function filtrar() {
            const texto = campo?.value.trim().toLocaleLowerCase('es') ?? '';
            catalogo.querySelectorAll('[data-grupo]').forEach(producto => {
                producto.hidden = (Boolean(categoria) && producto.dataset.grupo !== categoria)
                    || (texto !== '' && !producto.dataset.nombre.toLocaleLowerCase('es').includes(texto));
            });
        }
        if (busqueda) busqueda.hidden = false;
        campo?.addEventListener('input', filtrar);
        filtros?.addEventListener('click', (evento) => {
            const filtro = evento.target.closest('[data-categoria]');
            if (!filtro) return;
            filtros.querySelectorAll('button').forEach((boton) => boton.setAttribute('aria-pressed', String(boton === filtro)));
            categoria = filtro.dataset.categoria;
            filtrar();
        });
        if (lista && plantilla && agregar) {
            let indice = lista.children.length;
            const limite = Number(carrito.dataset.max ?? 200);
            const total = formulario.querySelector('[data-pos-total]');
            const aviso = formulario.querySelector('[data-pos-mensaje]');
            const directo = formulario.hasAttribute('data-pos-directa');
            const compacto = carrito.hasAttribute('data-carrito-compacto');
            const vacio = carrito.querySelector('[data-pos-carrito-vacio]');
            const moneda = new Intl.NumberFormat('es-PE', {style: 'currency', currency: 'PEN'});

            function actualizarSubtotal() {
                if (compacto) {
                    let seleccionadas = 0;
                    for (const fila of lista.children) {
                        const opcion = fila.querySelector('select').selectedOptions[0];
                        const nombre = fila.querySelector('[data-pos-linea-nombre]');
                        fila.hidden = !opcion?.value;
                        if (fila.hidden) continue;
                        seleccionadas++;
                        nombre.hidden = false;
                        nombre.textContent = opcion.dataset.nombre;
                        fila.querySelector('.pos-linea-selector').hidden = true;
                        fila.querySelector('[data-quitar]').setAttribute('aria-label', 'Quitar ' + opcion.dataset.nombre);
                    }
                    vacio.hidden = seleccionadas > 0;
                }
                if (directo) {
                    formulario.dispatchEvent(new Event('erp:carrito'));
                    return;
                }
                if (!total) return;
                const importe = Array.from(lista.children).reduce((suma, fila) => {
                    const precio = Number(fila.querySelector('select').selectedOptions[0]?.dataset.precio ?? 0);
                    return suma + Math.round(precio * 100) * Number(fila.querySelector('input').value);
                }, 0);
                total.querySelector('[data-pos-importe]').textContent = moneda.format(importe / 100);
                total.hidden = false;
            }

            function habilitar(fila) {
                const quitar = fila.querySelector('[data-quitar]');
                quitar.hidden = false;
                quitar.addEventListener('click', () => {
                    const destino = fila.nextElementSibling?.querySelector('select')
                        ?? fila.previousElementSibling?.querySelector('select') ?? agregar;
                    fila.remove();
                    agregar.disabled = false;
                    actualizarSubtotal();
                    if (compacto) {
                        const siguiente = lista.querySelector('[data-fila]:not([hidden]) input')
                            ?? catalogo?.querySelector('[data-grupo]:not([hidden]) > details > summary')
                            ?? catalogo?.querySelector('[data-grupo]:not([hidden]) > button');
                        siguiente?.focus();
                    } else {
                        destino.focus();
                    }
                });
            }

            Array.from(lista.children).forEach(habilitar);
            agregar.hidden = compacto;
            agregar.disabled = lista.children.length >= limite;
            function crearFila() {
                const fila = plantilla.content.firstElementChild.cloneNode(true);
                fila.querySelectorAll('[for], [id], [name]').forEach((control) => {
                    ['for', 'id', 'name'].filter(atributo => control.hasAttribute(atributo)).forEach((atributo) => {
                        control.setAttribute(atributo, control.getAttribute(atributo).replace('__indice__', String(indice)));
                    });
                });
                indice += 1;
                lista.append(fila);
                habilitar(fila);
                agregar.disabled = lista.children.length >= limite;
                return fila;
            }

            agregar.addEventListener('click', () => crearFila().querySelector('select').focus());
            lista.addEventListener('input', actualizarSubtotal);
            lista.addEventListener('change', actualizarSubtotal);

            catalogo?.addEventListener('click', (evento) => {
                const boton = evento.target.closest('[data-pos-opcion]');
                if (!boton) return;
                const opcion = boton.dataset.posOpcion;
                if (formulario.dataset.recetas && !permiteAgregar(formulario, opcion)) return;
                const filas = Array.from(lista.children);
                let fila = filas.find((elemento) => elemento.querySelector('select').value === opcion);
                fila ??= filas.find((elemento) => !elemento.querySelector('select').value);
                if (!fila && filas.length < limite) fila = crearFila();
                if (!fila || Number(fila.querySelector('input').value) >= 1000) {
                    aviso.textContent = 'Se alcanzó el límite del carrito para este producto.';
                    return;
                }
                const cantidad = fila.querySelector('input');
                const seleccion = fila.querySelector('select');
                cantidad.value = seleccion.value === opcion ? Number(cantidad.value) + 1 : 1;
                seleccion.value = opcion;
                aviso.textContent = `${boton.getAttribute('aria-label').replace(/^Agregar /, '')} · ${cantidad.value} en el carrito.`;
                actualizarSubtotal();
            });
            actualizarSubtotal();
        }
    });
}

iniciarCarritos(document);
document.addEventListener('erp:contenido', (evento) => iniciarCarritos(evento.target));
