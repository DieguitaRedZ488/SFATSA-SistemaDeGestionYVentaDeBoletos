'use strict';
// Sólo navegación GET y DOM sintético. Nunca inicia sesión ni envía formularios.
const fs = require('node:fs');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const assert = require('node:assert/strict');
const [directorio, puerto] = process.argv.slice(2);
if (!directorio || !/^\d+$/.test(puerto || '')) throw new Error('Se requieren carpeta de vistas y puerto CDP local.');
const esperar = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
let socket;
let secuencia = 0;
let checks = 0;
const pendientes = new Map();
const paginas = ['tarifas-listado', 'tarifas-registro', 'tarifas-edicion', 'tarifas-eliminar', 'viajes-listado', 'viajes-salida', 'viajes-llegada', 'viajes-detalle', 'viajes-detalle-finalizado', 'viajes-historial'];
const resultados = [];
const comprobar = (ok, motivo) => { assert.ok(ok, motivo); checks++; };
const enviar = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++secuencia;
    const timer = setTimeout(() => { pendientes.delete(id); reject(new Error('Tiempo agotado: ' + method)); }, 12000);
    pendientes.set(id, { resolve, reject, timer }); socket.send(JSON.stringify({ id, method, params }));
});
const evaluar = async (expression) => {
    const r = await enviar('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    if (r.exceptionDetails) throw new Error(r.exceptionDetails.text + ': ' + (r.exceptionDetails.exception?.description || ''));
    return r.result.value;
};
const navegar = async (url) => {
    await enviar('Page.navigate', { url });
    for (let i = 0; i < 60; i++) {
        if (await evaluar('document.readyState === "complete"')) { await esperar(100); return; }
        await esperar(50);
    }
    throw new Error('La página no terminó de cargar.');
};
const captura = async (nombre) => {
    const dimensiones = await enviar('Page.getLayoutMetrics');
    const contenido = dimensiones.cssContentSize;
    const r = await enviar('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true,
        clip: { x: 0, y: 0, width: Math.ceil(contenido.width), height: Math.ceil(contenido.height), scale: 1 } });
    const archivo = path.join(directorio, nombre + '.png'); fs.writeFileSync(archivo, Buffer.from(r.data, 'base64')); return archivo;
};
const seleccionar = async (nombre, valor) => evaluar(`(() => {const c=document.querySelector('[name="${nombre}"]');c.value=${JSON.stringify(valor)};c.dispatchEvent(new Event('change',{bubbles:true}));return c.value;})()`);

(async () => {
    const targets = await (await fetch('http://127.0.0.1:' + puerto + '/json')).json();
    const target = targets.find((t) => t.type === 'page');
    socket = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
    socket.onmessage = (event) => {
        const r = JSON.parse(event.data); const p = pendientes.get(r.id); if (!p) return;
        clearTimeout(p.timer); pendientes.delete(r.id); r.error ? p.reject(new Error(r.error.message)) : p.resolve(r.result);
    };
    await enviar('Page.enable');
    for (const ancho of [1440, 390]) {
        await enviar('Emulation.setDeviceMetricsOverride', { width: ancho, height: 1050, deviceScaleFactor: 1, mobile: ancho === 390 });
        for (const pagina of paginas) {
            await navegar(pathToFileURL(path.join(directorio, pagina + '.html')).href);
            const medidas = await evaluar(`({titulo:document.title, ancho:innerWidth, cliente:document.documentElement.clientWidth, contenido:document.documentElement.scrollWidth, js:typeof determinarTipoServicio==='function', errores:[...document.querySelectorAll('body > pre')].length})`);
            comprobar(medidas.ancho === ancho, pagina + ': viewport real');
            comprobar(medidas.contenido <= medidas.cliente + 1, pagina + ': desbordamiento horizontal a ' + ancho);
            if (['tarifas-registro', 'tarifas-edicion', 'viajes-salida'].includes(pagina)) comprobar(medidas.js, pagina + ': JS de captura cargado');
            if (pagina === 'viajes-detalle-finalizado') {
                const detalle = await evaluar(`({texto:document.querySelector('main').innerText,llegadas:document.querySelectorAll('main a[href*="viajes.llegada"]').length})`);
                comprobar(detalle.texto.includes('1 h 45 min 5 s') && detalle.texto.includes('Finalizado'), 'Detalle finalizado: duración y estado legible');
                comprobar(detalle.texto.includes('13:45:05') && detalle.texto.includes('Responsable: control'), 'Detalle finalizado: hora y responsable de llegada');
                comprobar(detalle.llegadas === 0 && detalle.texto.includes('no puede reactivarse ni reutilizarse'), 'Historial no ofrece reapertura ni nueva llegada');
                comprobar(!/EN_CURSO|FINALIZADO|PARADAS_CONTINUAS/.test(detalle.texto), 'Detalle finalizado sin etiquetas técnicas');
            }
            if (pagina === 'viajes-historial') {
                const historial = await evaluar(`({texto:document.querySelector('main').innerText,llegadas:document.querySelectorAll('main a[href*="viajes.llegada"]').length,activa:document.querySelector('.operation-segment.active')?.textContent})`);
                comprobar(historial.activa.includes('Historial') && historial.texto.includes('Finalizado'), 'Pestaña historial conserva viaje finalizado');
                comprobar(historial.llegadas === 0, 'Historial no ofrece registrar otra llegada');
            }
            resultados.push({ pagina, ancho, ...medidas, captura: await captura(pagina + '-' + ancho) });
        }
    }
    await navegar(pathToFileURL(path.join(directorio, 'tarifas-registro.html')).href);
    await seleccionar('id_ruta', '1');
    let datos = await evaluar(`({origen:document.querySelector('[name="id_origen_ruta_parada"]').value,destino:document.querySelector('[name="id_destino_ruta_parada"]').value,servicio:document.querySelector('[data-servicio-informativo]').value,readonly:document.querySelector('[data-servicio-informativo]').readOnly})`);
    comprobar(datos.origen === '11' && datos.destino === '12' && datos.servicio === 'Directo' && datos.readonly, 'Directo: extremos automáticos y servicio informativo');
    await seleccionar('id_ruta', '2');
    datos = await evaluar(`({o:document.querySelector('[name="id_origen_ruta_parada"]').value,d:document.querySelector('[name="id_destino_ruta_parada"]').value,s:document.querySelector('[data-servicio-informativo]').value})`);
    comprobar(datos.o === '' && datos.d === '' && datos.s === 'Paradas continuas', 'Cambio de ruta reinicia selecciones');
    await seleccionar('id_origen_ruta_parada', '22');
    datos = await evaluar(`[...document.querySelector('[name="id_destino_ruta_parada"]').options].filter(o=>o.value&&!o.disabled).map(o=>o.value)`);
    comprobar(datos.join(',') === '23', 'Sólo destinos posteriores y de la misma ruta');
    await seleccionar('id_destino_ruta_parada', '23'); await seleccionar('id_origen_ruta_parada', '21');
    comprobar(await evaluar(`document.querySelector('[name="id_destino_ruta_parada"]').value === ''`), 'Cambio de origen reinicia destino');
    datos = await evaluar(`({ruta:document.querySelector('[data-seleccion-completa="id_ruta"]').textContent,origen:document.querySelector('[data-seleccion-completa="id_origen_ruta_parada"]').textContent,ancho:document.documentElement.clientWidth,contenido:document.documentElement.scrollWidth})`);
    comprobar(datos.ruta.includes('SAN SEBASTIÁN GÜILA') && datos.origen.includes('OAXACA DE JUÁREZ'), 'Nombres completos de ruta y origen visibles fuera del selector');
    comprobar(datos.contenido <= datos.ancho + 1, 'Textos completos envuelven en móvil sin desbordarse');
    await seleccionar('id_destino_ruta_parada', '23');
    comprobar(await evaluar(`document.querySelector('[data-seleccion-completa="id_destino_ruta_parada"]').textContent.includes('SAN SEBASTIÁN GÜILA')`), 'Destino completo visible bajo selector');
    await captura('tarifas-tramo-390');

    await enviar('Emulation.setScriptExecutionDisabled', { value: true });
    await navegar(pathToFileURL(path.join(directorio, 'tarifas-registro.html')).href);
    datos = await evaluar(`({fallback:[...document.querySelectorAll('noscript')].some(n=>n.textContent.includes('servidor obtiene')),ruta:!!document.querySelector('[name="id_ruta"]'),servicio:document.querySelector('[name="id_tipo_servicio"]').value})`);
    comprobar(datos.fallback && datos.ruta && datos.servicio === '', 'Sin JS: formulario y explicación progresiva presentes; backend verificado por pruebas PHP');
    resultados.push({ pagina: 'tarifas-sin-js', ancho: 390, captura: await captura('tarifas-sin-js-390') });
    await enviar('Emulation.setScriptExecutionDisabled', { value: false });

    for (const ruta of ['/', '/?ruta=tarifas', '/?ruta=viajes']) {
        await navegar('http://sfatsa.test' + ruta);
        const estado = await evaluar(`({titulo:document.title,login:!!document.querySelector('input[type="password"]'),ancho:innerWidth,cliente:document.documentElement.clientWidth,contenido:document.documentElement.scrollWidth})`);
        comprobar(estado.login, 'Sitio real anónimo muestra login: ' + ruta);
        comprobar(estado.contenido <= estado.cliente + 1, 'Login sin desbordamiento: ' + ruta);
        resultados.push({ pagina: 'anonimo ' + ruta, ...estado });
    }
    resultados.push({ pagina: 'login-real-anonimo', captura: await captura('login-real-anonimo-390') });
    fs.writeFileSync(path.join(directorio, 'resultado-navegador.json'), JSON.stringify({ checks, resultados }, null, 2));
    console.log(`Navegador Sprint III: ${checks} comprobaciones correctas; 10 vistas ficticias a 1440/390, historial, selectores, sin JS y sitio real anónimo.`);
    console.log('Evidencia: ' + directorio);
})().catch((error) => { console.error(error.message); process.exitCode = 1; }).finally(async () => {
    if (socket?.readyState === WebSocket.OPEN) { try { await enviar('Browser.close'); } catch {} socket.close(); }
});
