'use strict';
// Serves private rendered fixtures and the real assets on loopback. No operational POSTs.
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const { spawn } = require('node:child_process');
const assert = require('node:assert/strict');
const [directory, chrome = 'C:/Program Files/Google/Chrome/Application/chrome.exe'] = process.argv.slice(2);
if (!directory || !fs.existsSync(path.join(directory, 'formulario.html'))) throw new Error('Se requiere la evidencia UI generada en MariaDB aislada.');
const assets = path.resolve(__dirname, '../public/assets');
const pages = ['listado', 'formulario', 'revision', 'detalle', 'detalle58', 'verificar'];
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
      const dom = await evaluate(`({scroll:document.documentElement.scrollWidth,client:document.documentElement.clientWidth,h1:!!document.querySelector('h1'),inline:document.querySelectorAll('[onclick],[onchange],[style]').length,grid:document.querySelector('.seat-map')?getComputedStyle(document.querySelector('.seat-map')).display:null})`);
      check(dom.scroll <= dom.client + 1, page + ': sin desbordamiento ' + width);
      check(dom.h1 && !dom.inline, page + ': encabezado y CSP');
      if (page === 'formulario') check(dom.grid === 'grid', 'mapa visual');
      const screenshot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
      fs.writeFileSync(path.join(directory, page + '-' + width + '.png'), Buffer.from(screenshot.data, 'base64'));
    }
  }
  await navigate('formulario');
  check(await evaluate(`document.querySelectorAll('[name="asientos[]"]:disabled').length===1`), 'asiento ocupado deshabilitado');
  await evaluate(`document.querySelector('[name="asientos[]"]:not(:disabled)').click()`);
  check(await evaluate(`document.querySelector('[data-sale-summary]').textContent.includes('$12.35')`), 'resumen al seleccionar');
  await evaluate(`const c=document.querySelector('[data-cash]');c.value='20.00';c.dispatchEvent(new Event('input',{bubbles:true}))`);
  check(await evaluate(`document.querySelector('[data-change]').textContent.includes('7.65')`), 'cambio exacto visible');
  await evaluate(`const m=document.querySelector('[data-payment-method]');m.value='2';m.dispatchEvent(new Event('change',{bubbles:true}))`);
  check(await evaluate(`document.querySelector('[data-cash]').disabled&&document.querySelector('[data-cash]').value===''`), 'tarjeta no captura efectivo');
  await navigate('revision');
  await evaluate(`document.querySelector('[name="confirmacion"]').checked=true;window.submits=0;const f=document.querySelector('[data-sale-confirm]');f.addEventListener('submit',e=>{if(!e.defaultPrevented)window.submits++;e.preventDefault()});f.dispatchEvent(new Event('submit',{cancelable:true}));f.dispatchEvent(new Event('submit',{cancelable:true}))`);
  check(await evaluate(`window.submits===1&&document.querySelector('[data-sale-confirm] button[type="submit"]').disabled`), 'doble envío bloqueado');
  await navigate('detalle58');
  check(await evaluate(`document.querySelector('.ticket-qr').complete&&document.querySelector('.ticket-qr').naturalWidth>0`), 'QR cargado bajo CSP');
  await send('Emulation.setEmulatedMedia', { media: 'print' });
  check(await evaluate(`getComputedStyle(document.querySelector('.sidebar')).display==='none'&&getComputedStyle(document.querySelector('.sale-print-controls')).display==='none'`), 'impresión sin navegación ni botones');
  check(await evaluate(`Math.abs(document.querySelector('.ticket-qr').getBoundingClientRect().width-32*96/25.4)<1`), 'QR 32 mm en 58 mm');
  const pdf = await send('Page.printToPDF', { printBackground: true, paperWidth: 58 / 25.4, paperHeight: 250 / 25.4, marginTop: 0, marginBottom: 0, marginLeft: 0, marginRight: 0 });
  fs.writeFileSync(path.join(directory, 'boleto58.pdf'), Buffer.from(pdf.data, 'base64'));
  const box = await evaluate(`(()=>{const r=document.querySelector('.ticket-qr').getBoundingClientRect();return {x:r.x+scrollX,y:r.y+scrollY,width:r.width,height:r.height,scale:2}})()`);
  const qr = await send('Page.captureScreenshot', { format: 'png', clip: box, captureBeyondViewport: true });
  fs.writeFileSync(path.join(directory, 'qr-captura58.png'), Buffer.from(qr.data, 'base64'));
  await send('Emulation.setEmulatedMedia', { media: '' });
  await navigate('detalle');
  await send('Emulation.setEmulatedMedia', { media: 'print' });
  check(await evaluate(`Math.abs(document.querySelector('.ticket-qr').getBoundingClientRect().width-34*96/25.4)<1`), 'QR 34 mm en 80 mm');
  const pdf80 = await send('Page.printToPDF', { printBackground: true, paperWidth: 80 / 25.4, paperHeight: 250 / 25.4, marginTop: 0, marginBottom: 0, marginLeft: 0, marginRight: 0 });
  fs.writeFileSync(path.join(directory, 'boleto80.pdf'), Buffer.from(pdf80.data, 'base64'));
  await send('Emulation.setEmulatedMedia', { media: '' });
  await send('Emulation.setScriptExecutionDisabled', { value: true });
  await navigate('formulario');
  check(await evaluate(`document.querySelectorAll('[name="asientos[]"]').length===2&&!!document.querySelector('button[type="submit"]')`), 'venta y mapa sin JavaScript');
  check(exceptions.length === 0, 'sin excepciones JavaScript');
  const result = { resultado: 'APROBADO', comprobaciones: checks, vistas: pages.length, anchos: [1440, 390], impresion: ['58 mm', '80 mm'] };
  fs.writeFileSync(path.join(directory, 'resultado-ui05.json'), JSON.stringify(result, null, 2));
  console.log(JSON.stringify(result));
})().catch(error => { console.error(error.message); process.exitCode = 1; }).finally(async () => {
  if (socket?.readyState === WebSocket.OPEN) { try { await send('Browser.close'); } catch {} socket.close(); }
  if (browser && browser.exitCode === null) browser.kill();
  server.close();
});
