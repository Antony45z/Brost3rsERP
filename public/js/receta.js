'use strict';

function iniciarRecetas(raiz) {
    raiz.querySelectorAll('[data-receta]').forEach((formulario) => {
        const tipo = formulario.elements.tipo;
        const grupos = formulario.querySelectorAll('[data-modos]');

        function actualizarTipo() {
            grupos.forEach((grupo) => {
                grupo.hidden = !grupo.dataset.modos.split(' ').includes(tipo.value);
                grupo.disabled = grupo.hidden;
            });
            formulario.querySelectorAll('[data-pieza]').forEach((campo) => {
                campo.hidden = tipo.value !== 'variantes';
                campo.querySelector('input').disabled = campo.hidden;
            });
        }

        grupos.forEach((grupo) => {
            const lista = grupo.querySelector('[data-filas]');
            const agregar = grupo.querySelector('[data-agregar]');
            const plantilla = grupo.querySelector('template');
            let indice = lista.children.length;

            function habilitarFila(fila) {
                const quitar = fila.querySelector('[data-quitar]');
                quitar.hidden = false;
                quitar.addEventListener('click', () => {
                    const destino = fila.nextElementSibling?.querySelector('input, select')
                        ?? fila.previousElementSibling?.querySelector('input, select') ?? agregar;
                    fila.remove();
                    agregar.disabled = false;
                    destino.focus();
                });
            }

            Array.from(lista.children).forEach(habilitarFila);
            agregar.hidden = false;
            agregar.disabled = lista.children.length >= Number(grupo.dataset.max);
            agregar.addEventListener('click', () => {
                const nueva = plantilla.content.firstElementChild.cloneNode(true);
                nueva.querySelectorAll('[id], [name], [for]').forEach((control) => {
                    ['id', 'name', 'for'].forEach((atributo) => {
                        if (control.hasAttribute(atributo)) {
                            control.setAttribute(atributo, control.getAttribute(atributo).replace('__indice__', String(indice)));
                        }
                    });
                });
                indice += 1;
                lista.append(nueva);
                habilitarFila(nueva);
                actualizarTipo();
                agregar.disabled = lista.children.length >= Number(grupo.dataset.max);
                nueva.querySelector('input, select').focus();
            });
        });

        tipo.addEventListener('change', actualizarTipo);
        actualizarTipo();
    });
}

iniciarRecetas(document);
document.addEventListener('erp:contenido', (evento) => iniciarRecetas(evento.target));
