(() => {
    'use strict';
    // Activación explícita: usuarios de acceso, contraseñas e identificadores quedan fuera.
    const selector = 'input[data-normalizar-nombre]';
    const normalizar = (valor, finalizar) => {
        const texto = valor.normalize('NFC').toLocaleUpperCase('es-MX').replace(/[\s\p{Z}]+/gu, ' ');
        return finalizar ? texto.trim() : texto;
    };
    document.querySelectorAll(selector).forEach((campo) => {
        let componiendo = false;
        const aplicar = (finalizar = false) => {
            if (componiendo) return;
            const anterior = campo.value;
            const posicion = campo.selectionStart;
            const fin = campo.selectionEnd;
            const valor = normalizar(anterior, finalizar);
            if (valor === anterior) return;
            campo.value = valor;
            // Conservar el punto de escritura incluso cuando una letra se expande (ß → SS).
            if (typeof posicion === 'number' && typeof fin === 'number') {
                campo.setSelectionRange(
                    Math.min(normalizar(anterior.slice(0, posicion), finalizar).length, valor.length),
                    Math.min(normalizar(anterior.slice(0, fin), finalizar).length, valor.length)
                );
            }
        };
        campo.addEventListener('compositionstart', () => { componiendo = true; });
        campo.addEventListener('compositionend', () => { componiendo = false; aplicar(); });
        campo.addEventListener('input', () => aplicar(), true);
        campo.addEventListener('blur', () => aplicar(true));
        if (campo.form) campo.form.addEventListener('submit', () => aplicar(true), true);
    });
})();
