const campoNombre = document.querySelector('[data-person-name]');
if (campoNombre) {
    const limpiar = texto => texto.normalize('NFC')
        .replace(/[^\p{L}\p{M} ]/gu, '')
        .replace(/(^| )\p{M}+/gu, '$1')
        .replace(/^ +/u, '').replace(/ {2,}/gu, ' ');
    const aplicar = () => {
        const valor = campoNombre.value;
        const limpio = limpiar(valor);
        if (valor === limpio) return;
        const posicion = limpiar(valor.slice(0, campoNombre.selectionStart)).length;
        campoNombre.value = limpio;
        campoNombre.setSelectionRange(posicion, posicion);
    };
    campoNombre.addEventListener('input', evento => { if (!evento.isComposing) aplicar(); });
    campoNombre.addEventListener('compositionend', aplicar);
    campoNombre.addEventListener('blur', () => { campoNombre.value = limpiar(campoNombre.value).trimEnd(); });
}

const telefono = document.querySelector('[data-telefono-nacional]');
if (telefono) {
    const aviso = document.getElementById('aviso-telefono');
    const digitos = texto => texto.replace(/[^0-9]/g, '');

    telefono.addEventListener('input', () => {
        aviso.textContent = '';
        const limpio = digitos(telefono.value);
        if (limpio === telefono.value) return;
        const cursor = digitos(telefono.value.slice(0, telefono.selectionStart)).length;
        telefono.value = limpio;
        telefono.setSelectionRange(cursor, cursor);
    });

    telefono.addEventListener('paste', evento => {
        if (!evento.clipboardData) return;
        evento.preventDefault();
        // Filtrar antes de que maxlength recorte un número pegado con espacios o guiones.
        const numeros = digitos(evento.clipboardData.getData('text/plain'));
        const {selectionStart: inicio, selectionEnd: fin} = telefono;
        if (!numeros || telefono.value.length - (fin - inicio) + numeros.length > telefono.maxLength) {
            aviso.textContent = telefono.title;
            return;
        }
        telefono.setRangeText(numeros, inicio, fin, 'end');
        telefono.dispatchEvent(new Event('input', {bubbles: true}));
    });
}

document.querySelectorAll('[data-password-toggle]').forEach(boton => {
    const campo = document.getElementById(boton.getAttribute('aria-controls'));
    if (!campo) return;
    boton.hidden = false;
    boton.addEventListener('click', () => {
        const mostrar = campo.type === 'password';
        campo.type = mostrar ? 'text' : 'password';
        boton.setAttribute('aria-label', mostrar ? boton.dataset.hide : boton.dataset.show);
        boton.classList.toggle('bbb-eye-visible', mostrar);
    });
});
