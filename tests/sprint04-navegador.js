'use strict';
// Serves private rendered fixtures and the real assets on loopback. No operational POSTs.
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const { spawn } = require('node:child_process');
const assert = require('node:assert/strict');
const [directory, chrome = 'C:/Program Files/Google/Chrome/Application/chrome.exe'] = process.argv.slice(2);
if (!directory || !fs.existsSync(path.join(directory, 'editor.html'))) throw new Error('Se requiere la evidencia UI generada en MariaDB aislada.');
const assets = path.resolve(__dirname, '../public/assets');
const pages = ['viajes', 'detalle', 'preparar', 'salida', 'plantillas', 'editor', 'cajero'];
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
  } else {
    const page = url.pathname.slice(1).replace(/\.html$/, '');
    if (!pages.includes(page)) { res.writeHead(404); return res.end(); }
    filename = path.join(directory, page + '.html');
  }
  if (!fs.existsSync(filename)) { res.writeHead(404); return res.end(); }
  const mime = { '.html': 'text/html; charset=utf-8', '.css': 'text/css', '.js': 'text/javascript', '.ttf': 'font/ttf' }[path.extname(filename)] || 'application/octet-stream';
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
  const profile = path.join(directory, 'chrome-profile');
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
      const dom = await evaluate(`({width:innerWidth,scroll:document.documentElement.scrollWidth,client:document.documentElement.clientWidth,h1:document.querySelector('h1')?.textContent,css:document.querySelector('.seat-map')?getComputedStyle(document.querySelector('.seat-map')).display:'none',inline:document.querySelectorAll('[onclick],[onchange],[style]').length})`);
      check(dom.width === width, page + ': viewport');
      check(dom.scroll <= dom.client + 1, page + ': desbordamiento a ' + width);
      check(Boolean(dom.h1), page + ': encabezado');
      check(dom.inline === 0, page + ': CSP sin eventos/estilos inline');
      if (['editor', 'detalle'].includes(page)) check(dom.css === 'grid', page + ': distribución dinámica');
      const screenshot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
      fs.writeFileSync(path.join(directory, page + '-' + width + '.png'), Buffer.from(screenshot.data, 'base64'));
    }
  }
  await navigate('editor');
  check(await evaluate(`!document.querySelector('[data-editor-visual]').hidden`), 'editor activo');
  const before = await evaluate(`JSON.parse(document.querySelector('[data-distribucion]').value).length`);
  await evaluate(`document.querySelector('[data-tipo]').value='ASIENTO';document.querySelector('[data-numero]').value='9';document.querySelector('.seat-row-3.seat-col-1').click()`);
  check(await evaluate(`JSON.parse(document.querySelector('[data-distribucion]').value).some(c=>c.fila===3&&c.columna===1&&c.numero===9)`), 'edición visual serializada');
  check(await evaluate(`document.activeElement.classList.contains('seat-row-3')`), 'foco conservado tras edición');
  await evaluate(`document.querySelector('[data-tipo]').value='VACIO';document.querySelector('.seat-row-3.seat-col-1').click()`);
  check(await evaluate(`JSON.parse(document.querySelector('[data-distribucion]').value).length===${before}`), 'eliminación visual de posición');
  await navigate('cajero');
  check(await evaluate(`document.querySelectorAll('main a[href*="viajes.preparar"],main a[href*="viajes.salida"],main a[href*="viajes.llegada"]').length===0`), 'cajero sin acciones operativas');
  await navigate('detalle');
  check(await evaluate(`document.querySelectorAll('.seat--libre').length===2&&document.querySelectorAll('.seat-cell[aria-label="Conductor"]').length===1`), 'asientos y conductor separados');
  await evaluate(`window.solicitudes=0;document.querySelector('[data-trayecto-consulta]').addEventListener('submit',e=>{e.preventDefault();window.solicitudes++});const o=document.querySelector('[name="origen"]');o.value='2';o.dispatchEvent(new Event('change',{bubbles:true}))`);
  check(await evaluate(`window.solicitudes===1&&document.querySelector('[name="destino"]').value==='3'`), 'actualización al cambiar trayecto');
  await send('Emulation.setScriptExecutionDisabled', { value: true });
  await navigate('detalle');
  check(await evaluate(`document.querySelectorAll('.seat-cell').length===5&&!!document.querySelector('[data-trayecto-consulta] button[type="submit"]')`), 'consulta y mapa sin JavaScript');
  check(exceptions.length === 0, 'sin excepciones JavaScript');
  fs.writeFileSync(path.join(directory, 'resultado-ui.json'), JSON.stringify({ resultado: 'APROBADO', comprobaciones: checks, vistas: pages.length, anchos: [1440, 390] }, null, 2));
  console.log(`Interfaz Sprint IV: ${checks} comprobaciones aprobadas, 7 vistas a 1440 y 390 px, editor, permisos visuales y consulta sin JavaScript.`);
})().catch(error => { console.error(error.message); process.exitCode = 1; }).finally(async () => {
  if (socket?.readyState === WebSocket.OPEN) { try { await send('Browser.close'); } catch {} socket.close(); }
  if (browser && browser.exitCode === null) browser.kill();
  server.close();
});
