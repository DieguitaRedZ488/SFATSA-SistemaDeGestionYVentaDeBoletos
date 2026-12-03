'use strict';
// Serves private rendered fixtures and the real assets on loopback. No operational POSTs.
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const { spawn } = require('node:child_process');
const assert = require('node:assert/strict');
const [directory, chrome = 'C:/Program Files/Google/Chrome/Application/chrome.exe'] = process.argv.slice(2);
if (!directory || !fs.existsSync(path.join(directory, 'operaciones.html'))) throw new Error('Se requiere la evidencia UI generada en MariaDB aislada.');
const assets = path.resolve(__dirname, '../public/assets');
const pages = ['operaciones', 'detalle', 'reembolso', 'viaje', 'financiero', 'caja', 'operativo', 'cancelado'];
let checks = 0, seq = 0, socket, browser;
const pending = new Map();
const exceptions = [];
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
const check = (condition, name) => { assert.ok(condition, name); checks++; };
const server = http.createServer((req, res) => {
  if (req.method !== 'GET') { res.writeHead(405); return res.end(); }
  const url = new URL(req.url, 'http://127.0.0.1');
  let filename;
  if (url.pathname.startsWith('/assets/')) {
    filename = path.resolve(assets, '.' + url.pathname.slice('/assets'.length));
    if (!filename.startsWith(assets + path.sep)) { res.writeHead(403); return res.end(); }
  } else if (url.searchParams.get('ruta') === 'boletos.qr') { filename = path.join(directory, 'qr.svg');
  } else {
    const page = url.pathname.slice(1).replace(/\.html$/, '');
    if (!pages.includes(page)) { res.writeHead(404); return res.end(); }
    filename = path.join(directory, page + '.html');
  }
  if (!fs.existsSync(filename)) { res.writeHead(404); return res.end(); }
  const mime = { '.html': 'text/html; charset=utf-8', '.css': 'text/css', '.svg': 'image/svg+xml', '.js': 'text/javascript', '.ttf': 'font/ttf' }[path.extname(filename)] || 'application/octet-stream';
  res.writeHead(200, { 'Content-Type': mime, 'Content-Security-Policy': "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'" });
  fs.createReadStream(filename).pipe(res);
});
const send = (method, params = {}) => new Promise((resolve, reject) => {
  const id = ++seq;
  const timer = setTimeout(() => { pending.delete(id); reject(new Error('Tiempo agotado: ' + method)); }, 12000);
  pending.set(id, { resolve, reject, timer }); socket.send(JSON.stringify({ id, method, params }));
});
const evaluate = async expression => {
  const r = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
  if (r.exceptionDetails) throw new Error('Falló la evaluación del navegador.');
  return r.result.value;
};
(async () => {
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const base = 'http://127.0.0.1:' + server.address().port;
  const profile = path.join(directory, 'chrome-profile-' + Date.now());
  const errorFile = fs.openSync(path.join(directory, 'chrome.log'), 'a');
  browser = spawn(chrome, ['--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--remote-debugging-address=127.0.0.1', '--remote-debugging-port=0', '--user-data-dir=' + profile, 'about:blank'], { windowsHide: true, stdio: ['ignore', errorFile, errorFile] });
  browser.on('error', () => {});
  const portfile = path.join(profile, 'DevToolsActivePort');
  for (let i = 0; i < 100 && !fs.existsSync(portfile); i++) await wait(100);
  if (!fs.existsSync(portfile)) throw new Error('Chrome no publicó el puerto de diagnóstico.');
  const port = Number(fs.readFileSync(portfile, 'utf8').split('\n')[0]);
  const targets = await (await fetch(`http://127.0.0.1:${port}/json`)).json();
  socket = new WebSocket(targets.find(t => t.type === 'page').webSocketDebuggerUrl);
  await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
  socket.onmessage = event => {
    const r = JSON.parse(event.data);
    if (r.method === 'Runtime.exceptionThrown') exceptions.push(r.params.exceptionDetails.text);
    const p = pending.get(r.id); if (!p) return;
    clearTimeout(p.timer); pending.delete(r.id); r.error ? p.reject(new Error(r.error.message)) : p.resolve(r.result);
  };
  await send('Page.enable'); await send('Runtime.enable');
  const navigate = async page => {
    await send('Page.navigate', { url: base + '/' + page + '.html' });
    for (let i = 0; i < 80; i++) {
      if (await evaluate(`location.pathname===${JSON.stringify('/' + page + '.html')}&&document.readyState==='complete'`)) { await wait(100); return; }
      await wait(50);
    }
    throw new Error('La vista no terminó de cargar.');
  };
  for (const width of [1440, 390]) {
    await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width === 390 });
    for (const page of pages) {
      await navigate(page);
      const dom = await evaluate(`({scroll:document.documentElement.scrollWidth,client:document.documentElement.clientWidth,h1:!!document.querySelector('h1'),inline:document.querySelectorAll('[onclick],[onchange],[style]').length,clear:[...document.querySelectorAll('[name="autorizacion_clave"]')].every(e=>e.value==='')})`);
      check(dom.scroll <= dom.client + 1, page + ': sin desbordamiento ' + width);
      check(dom.h1 && !dom.inline, page + ': encabezado y CSP');
      check(dom.clear, page + ': credenciales no conservadas');
      const screenshot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
      fs.writeFileSync(path.join(directory, page + '-' + width + '.png'), Buffer.from(screenshot.data, 'base64'));
    }
  }
  await navigate('detalle');
  check(await evaluate(`!!document.querySelector('[name="motivo"][required]')&&!!document.querySelector('[name="confirmacion"][required]')&&!!document.querySelector('[name="autorizacion_clave"][type="password"]')`), 'cancelación exige motivo confirmación y autorización');
  await evaluate(`window.submits=0;const f=document.querySelector('[data-comercial-confirm]');f.addEventListener('submit',e=>{if(!e.defaultPrevented)window.submits++;e.preventDefault()});f.dispatchEvent(new Event('submit',{cancelable:true}));f.dispatchEvent(new Event('submit',{cancelable:true}))`);
  check(await evaluate(`window.submits===1&&document.querySelector('[data-comercial-confirm] button[type="submit"]').disabled`), 'doble envío de cancelación bloqueado');
  await navigate('reembolso');
  check(await evaluate(`!!document.querySelector('[name="entregado"][required]')&&!document.querySelector('[name="importe"]')`), 'entrega expresa sin importe editable');
  await evaluate(`document.querySelector('[name="autorizacion_clave"]').value='PruebaQueNoDebePersistir';dispatchEvent(new Event('pageshow'))`);
  check(await evaluate(`document.querySelector('[name="autorizacion_clave"]').value===''`), 'credenciales borradas al restaurar vista');
  await navigate('viaje');
  check(await evaluate(`!!document.querySelector('[name="huella"]')&&!!document.querySelector('table')&&!!document.querySelector('[name="confirmacion"][required]')`), 'impacto de viaje visible y confirmación vinculada');
  await navigate('caja');
  check(await evaluate(`!document.querySelector('[name="id_cajero"]')&&!document.querySelector('a[href*="reportes.financiero"]')`), 'cajero no recibe filtro ajeno ni acceso financiero');
  await navigate('financiero');
  check(await evaluate(`[...document.querySelectorAll('a')].some(a=>a.href.includes('formato=csv'))&&document.body.textContent.includes('Ingreso neto')`), 'exportación e indicadores financieros');
  await send('Emulation.setEmulatedMedia', { media: 'print' });
  check(await evaluate(`getComputedStyle(document.querySelector('.sidebar')).display==='none'&&getComputedStyle(document.querySelector('.reporte-controls')).display==='none'`), 'reporte impreso sin navegación ni controles');
  check(await evaluate(`getComputedStyle(document.querySelector('.reporte-brand')).display!=='none'`), 'identidad SFATSA en impresión');
  const pdf = await send('Page.printToPDF', { printBackground: true, landscape: true, paperWidth: 8.27, paperHeight: 11.69 });
  fs.writeFileSync(path.join(directory, 'reporte-financiero.pdf'), Buffer.from(pdf.data, 'base64'));
  await send('Emulation.setEmulatedMedia', { media: '' });
  await navigate('cancelado');
  await send('Emulation.setEmulatedMedia', { media: 'print' });
  check(await evaluate(`document.querySelector('.ticket-cancelled').textContent.includes('CANCELADO')&&getComputedStyle(document.querySelector('.ticket-cancelled')).display!=='none'`), 'cancelación visible en reimpresión térmica');
  await send('Emulation.setEmulatedMedia', { media: '' });
  await send('Emulation.setScriptExecutionDisabled', { value: true });
  await navigate('detalle');
  check(await evaluate(`!!document.querySelector('form[action*="operaciones.cancelar"] button[type="submit"]')`), 'cancelación utilizable sin JavaScript');
  check(exceptions.length === 0, 'sin excepciones JavaScript');
  const result = { resultado: 'APROBADO', comprobaciones: checks, vistas: pages.length, anchos: [1440, 390], impresion: ['reporte A4', 'boleto cancelado'] };
  fs.writeFileSync(path.join(directory, 'resultado-ui06.json'), JSON.stringify(result, null, 2));console.log(JSON.stringify(result));
})().catch(error => { console.error(error.message); process.exitCode = 1; }).finally(async () => {
  if (socket?.readyState === WebSocket.OPEN) { try { await send('Browser.close'); } catch {} socket.close(); }
  if (browser && browser.exitCode === null) browser.kill();server.close();
});
