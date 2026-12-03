'use strict';
// Revisión representativa de presentación contra Apache local. Solo autenticación y consultas GET.
const fs = require('node:fs'), path = require('node:path'), {spawn} = require('node:child_process');
const directory = process.argv[2];
const pendientes = process.argv.includes('--pendientes');
const tablas = process.argv.includes('--tablas');
if (!directory) throw Error('Indique el directorio privado de aceptación.');
const state = JSON.parse(fs.readFileSync(path.join(directory, 'aceptacion.json'), 'utf8'));
if (state.base !== 'sfatza_aceptacion' || !state.completo) throw Error('Entorno no preparado.');
const evidence = path.join(directory, 'revision-visual'); fs.mkdirSync(evidence, {recursive:true});
let socket, browser, seq=0; const pending=new Map(), results=[], exceptions=[];
const wait=ms=>new Promise(r=>setTimeout(r,ms));
const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq;const timer=setTimeout(()=>{pending.delete(id);reject(Error(method));},15000);pending.set(id,{resolve,reject,timer});socket.send(JSON.stringify({id,method,params}));});
const evaluate=async expression=>{const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw Error('Evaluación de presentación fallida');return r.result.value;};
const base='http://sfatsa.test/';
const go=async query=>{const url=base+'?'+new URLSearchParams(query);await send('Page.navigate',{url});for(let i=0;i<100;i++){if(await evaluate(`location.href===${JSON.stringify(url)}&&document.readyState==='complete'`)){await wait(120);return;}await wait(70);}throw Error('No cargó '+query.ruta);};
const login=async account=>{await send('Network.clearBrowserCookies');await go({ruta:'login'});const c=state.cuentas[account];await evaluate(`document.querySelector('[name="usuario"]').value=${JSON.stringify(c.usuario)};document.querySelector('[name="contrasena"]').value=${JSON.stringify(c.contrasena)};document.querySelector('form[data-form-acceso]').requestSubmit();`);for(let i=0;i<100;i++){await wait(70);if(await evaluate(`!!document.querySelector('.app-main h1')`))return;}throw Error('No se inició sesión DEMO');};
(async()=>{
 const profile=path.join(evidence,'chrome-'+Date.now()),log=fs.openSync(path.join(evidence,'chrome.log'),'a');
 browser=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new','--disable-gpu','--no-first-run','--no-default-browser-check','--remote-debugging-address=127.0.0.1','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:['ignore',log,log]});
 const portfile=path.join(profile,'DevToolsActivePort');for(let i=0;i<100&&!fs.existsSync(portfile);i++)await wait(100);
 const port=Number(fs.readFileSync(portfile,'utf8').split('\n')[0]),targets=await(await fetch('http://127.0.0.1:'+port+'/json')).json();
 socket=new WebSocket(targets.find(t=>t.type==='page').webSocketDebuggerUrl);await new Promise((r,j)=>{socket.onopen=r;socket.onerror=j;});
 socket.onmessage=event=>{const r=JSON.parse(event.data);if(r.method==='Runtime.exceptionThrown')exceptions.push(r.params.exceptionDetails.text);const p=pending.get(r.id);if(!p)return;clearTimeout(p.timer);pending.delete(r.id);r.error?p.reject(Error(r.error.message)):p.resolve(r.result);};
 await send('Page.enable');await send('Runtime.enable');await send('Network.enable');
 const today=new Date().toLocaleDateString('en-CA',{timeZone:'America/Mexico_City'}),period={desde:today,hasta:today},empty={desde:'2000-01-01',hasta:'2000-01-01'},p=state.pasos;
 const admin=[['dashboard',{ruta:'inicio'}],['usuarios',{ruta:'usuarios'}],['conductores',{ruta:'conductores'}],['vehiculos',{ruta:'vehiculos'}],['rutas',{ruta:'rutas'}],['tarifas',{ruta:'tarifas'}],['plantillas',{ruta:'plantillas'}],['plantilla-editor',{ruta:'plantillas.registrar',id:p.plantilla_8}],['viajes',{ruta:'viajes'}],['preparar',{ruta:'viajes.preparar'}],['disponibilidad',{ruta:'viajes.detalle',id:p.viaje_1}],['operaciones',{ruta:'operaciones',...period}],['operaciones-vacio',{ruta:'operaciones',...empty}],['detalle',{ruta:'operaciones.detalle',folio:p.venta_efectivo}],['devolucion-pendiente',{ruta:'operaciones.detalle',folio:p.venta_pendiente}],['devolucion-efectuada',{ruta:'operaciones.detalle',folio:p.venta_devuelta}],['cancelar-viaje',{ruta:'operaciones.viaje',viaje:p.viaje_1}],['financiero',{ruta:'reportes.financiero',...period}],['financiero-vacio',{ruta:'reportes.financiero',...empty}],['operativo',{ruta:'reportes.operativo',...period}],['operativo-vacio',{ruta:'reportes.operativo',...empty}],['caja',{ruta:'reportes.caja',...period}],['boletos',{ruta:'operaciones.imprimir',folio:p.venta_efectivo}]];
 for(const account of ((pendientes||tablas)?['admin','cajero1']:['admin','checadora','cajero1'])){
  await login(account);
  const pages=account==='admin'?admin:account==='checadora'?[['dashboard-checadora',{ruta:'inicio'}],['viajes-checadora',{ruta:'viajes'}]]:[['dashboard-cajero',{ruta:'inicio'}],['ventas',{ruta:'ventas'}],['venta-asientos',{ruta:'ventas.nueva',viaje:p.viaje_1}],['caja-cajero',{ruta:'reportes.caja',...period}]];
  for(const [width,height]of [[1366,768],[1920,1080],[390,844]]){
   await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:width===390});
   for(const [name,query]of pages){
    if(pendientes&&!['plantilla-editor','financiero','operativo','operativo-vacio','operaciones-vacio','venta-asientos'].includes(name)){continue;}
    if(tablas&&!['plantillas','financiero','operativo','operaciones','detalle','devolucion-pendiente','devolucion-efectuada','cancelar-viaje','ventas'].includes(name)){continue;}
    await go(query);const dom=await evaluate(`({scroll:document.documentElement.scrollWidth,client:document.documentElement.clientWidth,h1:document.querySelector('h1')?.innerText,raw:!!document.body.innerText.match(/Filtros:\\s*\\{/),pages:!!document.querySelector('.comercial-pages'),empty:!!document.querySelector('.empty-state'),badImages:[...document.images].filter(i=>!i.complete||!i.naturalWidth).length})`);results.push({name,width,height,...dom});const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(evidence,name+'-'+width+'.png'),Buffer.from(shot.data,'base64'));
    if(['financiero','operativo','operativo-vacio','operaciones-vacio','venta-asientos'].includes(name)){
     await evaluate(`(document.querySelector('.reporte-kpis,.table-card,.seat-scroll')||document.querySelector('main')).scrollIntoView({block:'start',behavior:'instant'});`);const content=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});fs.writeFileSync(path.join(evidence,name+'-contenido-'+width+'.png'),Buffer.from(content.data,'base64'));
    }
   }
  }
 }
 // Revisión de venta sin confirmar: cambia solo el borrador de sesión, no crea venta/pago.
 await go({ruta:'ventas.nueva',viaje:p.viaje_1});
 await evaluate(`document.querySelector('[name="asientos[]"][value="5"]').checked=true;document.querySelector('[name="recibido"]').value='100.00';document.querySelector('[data-sale-form]').requestSubmit();`);
 for(let i=0;i<100;i++){await wait(60);if(await evaluate(`!!document.querySelector('[data-sale-confirm]')`))break;}
 const revision=await evaluate(`!!document.querySelector('[data-sale-confirm] [name="clave"]')&&document.body.innerText.includes('$75.00')&&document.body.innerText.includes('$25.00')`);
 if(!revision)throw Error('No se conservó la revisión de venta');results.push({name:'revision-sin-emision',correcta:revision});
 // Fixtures solo para catálogos vacíos: mismo renderizador/estilos, sin borrar datos DEMO.
 for(const name of ['plantillas','ventas'])for(const [width,height]of [[1366,768],[1920,1080],[390,844]]){
  await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:width===390});await go({ruta:'inicio'});
  await send('Page.setDocumentContent',{frameId:(await send('Page.getFrameTree')).frameTree.frame.id,html:fs.readFileSync(path.join(evidence,name+'-vacio.html'),'utf8')});await wait(250);
  const dom=await evaluate(`({scroll:document.documentElement.scrollWidth,client:document.documentElement.clientWidth,h1:document.querySelector('h1')?.innerText,empty:!!document.querySelector('.empty-state'),pages:!!document.querySelector('.comercial-pages,.operation-pagination')})`);results.push({name:name+'-vacio-fixture',width,height,...dom});await evaluate(`document.querySelector('.empty-state').scrollIntoView({block:'center',behavior:'instant'})`);const shot=await send('Page.captureScreenshot',{format:'png'});fs.writeFileSync(path.join(evidence,name+'-vacio-'+width+'.png'),Buffer.from(shot.data,'base64'));
 }
 await login('admin');await send('Emulation.setDeviceMetricsOverride',{width:1366,height:768,deviceScaleFactor:1,mobile:false});
 const csv=await evaluate(`fetch('/?ruta=reportes.financiero&formato=csv&desde=${today}&hasta=${today}').then(async r=>({status:r.status,type:r.headers.get('content-type'),bytes:(await r.text()).length}))`);results.push({name:'csv',...csv});if(csv.status!==200||!csv.type.includes('csv')||!csv.bytes)throw Error('CSV no disponible');
 for(const [name,query]of [['reporte-impreso',{ruta:'reportes.financiero',...period,formato:'imprimir'}],['boleto-58',{ruta:'operaciones.imprimir',folio:p.venta_efectivo,ancho:'58'}],['boleto-80',{ruta:'operaciones.imprimir',folio:p.venta_efectivo,ancho:'80'}]]){
  await go(query);await send('Emulation.setEmulatedMedia',{media:'print'});const clean=await evaluate(`[...document.querySelectorAll('.sidebar,.topbar,.button,.sale-print-controls,.reporte-controls')].every(e=>!e.getBoundingClientRect().height||getComputedStyle(e).display==='none')`);results.push({name,printClean:clean});const pdf=await send('Page.printToPDF',{printBackground:true,preferCSSPageSize:true});fs.writeFileSync(path.join(evidence,name+'.pdf'),Buffer.from(pdf.data,'base64'));await send('Emulation.setEmulatedMedia',{media:''});
 }
 fs.writeFileSync(path.join(evidence,tablas?'revision-tablas.json':pendientes?'revision-pendientes.json':'revision.json'),JSON.stringify({fecha:new Date().toISOString(),results,exceptions},null,2));
 const failures=results.filter(r=>(r.width&&(r.scroll>r.client+1||!r.h1||r.raw||r.badImages))||r.printClean===false||(r.name.includes('vacio')&&(!r.empty||r.pages)));
 console.log(JSON.stringify({vistas:results.length,fallos:failures,erroresJS:exceptions.length,evidencia:evidence}));if(failures.length||exceptions.length)process.exitCode=1;
})().catch(()=>{console.error('Revisión detenida; no se imprimen credenciales ni contenido de sesión.');process.exitCode=1;}).finally(async()=>{if(socket?.readyState===1){await send('Browser.close').catch(()=>{});socket.close();}if(browser&&!browser.killed)browser.kill();});
