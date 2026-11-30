'use strict';

function determinarTipoServicio(tipoAsociado) {
    return tipoAsociado || '';
}

function evaluarCompatibilidadParada(
    rutaSeleccionada,
    valorParada,
    rutaParada
) {
    if (!valorParada || !rutaParada) {
        return null;
    }

    return Boolean(rutaSeleccionada)
        && rutaParada !== rutaSeleccionada;
}

function debeRestablecerSeleccion(cambio, opcionDeshabilitada) {
    return Boolean(cambio && opcionDeshabilitada);
}

if (typeof module !== 'undefined' && module.exports) {
    module.exports = { determinarTipoServicio, evaluarCompatibilidadParada, debeRestablecerSeleccion };
}

// Mejora progresiva: los IDs y el orden se comprueban también en el servidor.
function importeParcial(valor) {
    return /^[0-9]{0,8}(?:\.[0-9]{0,2})?$/.test(valor);
}
function importeValido(valor) {
    return /^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/.test(valor)
        && !/^0(?:\.0{1,2})?$/.test(valor);
}
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, { importeParcial, importeValido });
}
if (typeof document !== 'undefined') {
    document.querySelectorAll('[data-operacion-captura]').forEach((form) => {
        const ruta = form.querySelector('[name="id_ruta"]');
        const tipo = form.querySelector('[name="id_tipo_servicio"]');
        const informacion = form.querySelector('[data-servicio-informativo]');
        const origen = form.querySelector('[name="id_origen_ruta_parada"]');
        const destino = form.querySelector('[name="id_destino_ruta_parada"]');
        const resumen = form.querySelector('[data-recorrido-resumen]');
        if (!ruta || !tipo) return;
        const legible = (valor) => ({ DIRECTO: 'Directo', PARADAS_CONTINUAS: 'Paradas continuas' }[valor] || valor);
        const opcionesRuta = (select) => [...select.options].filter((o) => o.value && o.dataset.ruta === ruta.value && o.dataset.orden);
        const elegida = (select) => select.selectedOptions[0];
        // Sin JavaScript las etiquetas incluyen la ruta para distinguir el catálogo.
        // Con la ruta filtrada basta el nombre del punto; no se cambian los IDs.
        [origen, destino].filter(Boolean).forEach((select) => [...select.options].forEach((opcion) => {
            if (opcion.dataset.nombre) opcion.textContent = opcion.dataset.orden + '. ' + opcion.dataset.nombre;
        }));
        const mostrarSeleccion = (select, campo) => {
            const texto = select.value ? elegida(select)?.textContent || '' : '';
            select.title = texto;
            const completa = form.querySelector('[data-seleccion-completa="' + campo + '"]');
            if (completa) completa.textContent = texto;
        };
        const sincronizar = (cambioRuta, cambioOrigen) => {
            const seleccion = elegida(ruta);
            tipo.value = determinarTipoServicio(seleccion?.dataset.tipo);
            if (informacion) informacion.value = seleccion?.dataset.servicio ? legible(seleccion.dataset.servicio) : 'Seleccione una ruta';
            mostrarSeleccion(ruta, 'id_ruta');
            if (!origen || !destino) return;
            const puntos = opcionesRuta(origen).sort((a, b) => Number(a.dataset.orden) - Number(b.dataset.orden));
            const directo = seleccion?.dataset.servicio === 'DIRECTO';
            if (cambioRuta) { origen.value = ''; destino.value = ''; }
            if (cambioOrigen) destino.value = '';
            [...origen.options].forEach((opcion) => {
                if (!opcion.value) return;
                const valida = Boolean(ruta.value) && opcion.dataset.ruta === ruta.value
                    && (directo ? puntos.length === 2 && opcion.value === puntos[0].value : Number(opcion.dataset.orden) < Number(puntos.at(-1)?.dataset.orden));
                opcion.hidden = !valida; opcion.disabled = !valida;
            });
            if (elegida(origen)?.disabled) origen.value = '';
            if (directo && puntos.length === 2) origen.value = puntos[0].value;
            const ordenOrigen = Number(elegida(origen)?.dataset.orden);
            [...destino.options].forEach((opcion) => {
                if (!opcion.value) return;
                const valida = Boolean(ruta.value && origen.value) && opcion.dataset.ruta === ruta.value
                    && Number(opcion.dataset.orden) > ordenOrigen
                    && (!directo || puntos.length === 2 && opcion.value === puntos[1].value);
                opcion.hidden = !valida; opcion.disabled = !valida;
            });
            if (elegida(destino)?.disabled) destino.value = '';
            if (directo && puntos.length === 2) destino.value = puntos[1].value;
            if (resumen) resumen.textContent = origen.value && destino.value
                ? elegida(origen).textContent + ' → ' + elegida(destino).textContent
                : (ruta.value ? 'Seleccione el origen y un destino posterior.' : 'Seleccione una ruta y su trayecto.');
            mostrarSeleccion(origen, 'id_origen_ruta_parada');
            mostrarSeleccion(destino, 'id_destino_ruta_parada');
        };
        ruta.addEventListener('change', () => sincronizar(true, false));
        origen?.addEventListener('change', () => sincronizar(false, true));
        destino?.addEventListener('change', () => sincronizar(false, false));
        sincronizar(false, false);

        const importe = form.querySelector('[data-importe]');
        if (importe) {
            const aviso = form.querySelector('[data-importe-aviso]');
            let aceptado = importeParcial(importe.value) ? importe.value : '';
            const advertir = (texto) => { if (aviso) aviso.textContent = texto; };
            const propuesto = (texto) => importe.value.slice(0, importe.selectionStart ?? importe.value.length) + texto + importe.value.slice(importe.selectionEnd ?? importe.value.length);
            const rechazo = 'No se incorporó el texto: use números, punto y máximo dos decimales.';
            importe.addEventListener('beforeinput', (evento) => {
                if (evento.isComposing || evento.data === null || evento.inputType?.startsWith('delete')) return;
                if (!importeParcial(propuesto(evento.data))) { evento.preventDefault(); advertir(rechazo); }
            });
            importe.addEventListener('paste', (evento) => {
                const pegado = evento.clipboardData?.getData('text');
                if (typeof pegado === 'string' && !importeParcial(propuesto(pegado))) { evento.preventDefault(); advertir(rechazo); }
            });
            const validarCaptura = () => {
                if (!importeParcial(importe.value)) { importe.value = aceptado; advertir(rechazo); }
                else { aceptado = importe.value; advertir(''); }
                importe.setCustomValidity('');
            };
            importe.addEventListener('input', (evento) => { if (!evento.isComposing) validarCaptura(); });
            importe.addEventListener('compositionend', validarCaptura);
            importe.addEventListener('blur', () => {
                const valido = importeValido(importe.value);
                importe.setCustomValidity(valido ? '' : 'Introduzca un importe de 0.01 a 99999999.99 MXN, con hasta dos decimales.');
                if (!valido && importe.value) advertir(importe.validationMessage);
            });
        }
        const inicial = form.querySelector('[name="fecha_inicial"]');
        const final = form.querySelector('[name="fecha_final"]');
        const actualizarFechas = () => {
            if (!inicial || !final) return;
            inicial.min = form.dataset.fechaMinima;
            final.min = inicial.value >= inicial.min ? inicial.value : inicial.min;
            const otraFechaPasada = inicial.value && form.dataset.hoy && inicial.value < form.dataset.hoy && inicial.value !== inicial.min;
            inicial.setCustomValidity(inicial.value && (inicial.value < inicial.min || otraFechaPasada) ? 'Seleccione hoy o una fecha futura; conserve sin cambios el inicio de una tarifa histórica.' : '');
            final.setCustomValidity(final.value && inicial.value && final.value < inicial.value ? 'La fecha final debe ser igual o posterior a la inicial.' : '');
        };
        inicial?.addEventListener('change', actualizarFechas);
        final?.addEventListener('change', actualizarFechas);
        actualizarFechas();
        form.addEventListener('submit', (evento) => {
            sincronizar(false, false);
            actualizarFechas();
            if (importe) importe.setCustomValidity(importeValido(importe.value) ? '' : 'Introduzca un importe positivo en MXN con máximo dos decimales.');
            if (!form.checkValidity()) { evento.preventDefault(); form.reportValidity(); }
        });
    });
}
