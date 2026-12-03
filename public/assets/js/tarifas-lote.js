'use strict';
document.querySelectorAll('[data-tarifas-lote]').forEach((form) => {
    const selector = document.querySelector('#ruta-lote');
    const aviso = document.querySelector('[data-lote-aviso]');
    const campos = form.querySelector('[data-lote-campos]');
    const cuerpo = form.querySelector('[data-trayectos]');
    const directo = form.querySelector('[data-directo]');
    const continuas = form.querySelector('[data-continuas]');
    const todos = form.querySelector('[data-todos]');
    const contador = form.querySelector('[data-conteo]');
    let rutaAnterior = selector.value, peticion = 0;
    const elegidos = JSON.parse(form.dataset.seleccion);
    const fecha = (valor) => valor ? valor.slice(0,10).split('-').reverse().join('/') : 'sin fin';
    const existentes = (tramo) => tramo.existentes.map((t) => t.importe + ' MXN · ' + fecha(t.desde) + '–' + fecha(t.hasta)).join('; ');
    const actualizar = () => {
        const filas = [...cuerpo.querySelectorAll('tr')];
        const cantidad = filas.filter((fila) => fila.querySelector('[data-elegir]').checked).length;
        contador.textContent = cantidad + ' de ' + filas.length + ' trayectos seleccionados';
        todos.checked = filas.length > 0 && cantidad === filas.length;
        todos.indeterminate = cantidad > 0 && cantidad < filas.length;
    };
    const monetario = (input, mensaje) => {
        let anterior = importeParcial(input.value) ? input.value : '';
        const rechazo = 'Texto rechazado: use números, punto y hasta dos decimales.';
        const propuesto = (texto) => input.value.slice(0,input.selectionStart ?? input.value.length) + texto + input.value.slice(input.selectionEnd ?? input.value.length);
        input.addEventListener('beforeinput',(e) => { if (!e.isComposing && e.data !== null && !e.inputType?.startsWith('delete') && !importeParcial(propuesto(e.data))) { e.preventDefault(); mensaje.textContent= rechazo; } });
        input.addEventListener('paste',(e) => { const texto=e.clipboardData?.getData('text'); if (typeof texto==='string'&&!importeParcial(propuesto(texto))) {e.preventDefault();mensaje.textContent=rechazo;} });
        input.addEventListener('input',() => { if (!importeParcial(input.value)) {input.value=anterior;mensaje.textContent=rechazo;} else {anterior=input.value;mensaje.textContent='';} input.setCustomValidity(''); });
        input.addEventListener('blur',() => input.setCustomValidity(importeValido(input.value)?'':'Introduzca un importe positivo con máximo dos decimales.'));
    };
    const dibujar = (datos, restaurar=false) => {
        form.hidden=false; campos.disabled=false;
        form.elements.id_ruta.value=datos.id_ruta;
        const esDirecto=datos.servicio==='DIRECTO';
        form.dataset.servicio=datos.servicio;
        form.querySelector('[data-lote-titulo]').textContent=esDirecto?'Tarifa directa':'Tarifas por trayecto';
        form.querySelector('[data-lote-servicio]').textContent=esDirecto?'Directo':'Paradas continuas';
        directo.hidden=!esDirecto;continuas.hidden=esDirecto;
        directo.querySelectorAll('input').forEach((i)=>{i.disabled=!esDirecto;i.required=esDirecto&&i.type!=='hidden';});
        cuerpo.replaceChildren();
        if (esDirecto) {
            const t=datos.trayectos[0];
            form.querySelector('[data-directo-trayecto]').textContent=t.nombre_origen+' → '+t.nombre_destino;
            form.elements.id_origen_ruta_parada.value=t.origen;form.elements.id_destino_ruta_parada.value=t.destino;
            form.querySelector('[data-directo-existentes]').textContent=existentes(t);
            form.elements.importe.value=restaurar?form.dataset.importeDirecto:'';
            form.elements.importe.dispatchEvent(new Event('input'));
        } else {
            datos.trayectos.forEach((t,n)=>{
                const fila=document.createElement('tr'), elegir=document.createElement('input');
                elegir.type='checkbox';elegir.dataset.elegir='';elegir.setAttribute('aria-label','Seleccionar '+t.nombre_origen+' a '+t.nombre_destino);
                const td=document.createElement('td');td.append(elegir);fila.append(td);
                const trayecto=document.createElement('td');const nombre=document.createElement('strong');nombre.textContent=t.nombre_origen+' → '+t.nombre_destino;trayecto.append(nombre);
                if(t.existentes.length){const info=document.createElement('details');const titulo=document.createElement('summary');titulo.textContent=t.existentes.length+' tarifa(s) existente(s)';const p=document.createElement('p');p.textContent=existentes(t);info.append(titulo,p);trayecto.append(info);}
                fila.append(trayecto);
                const valores=document.createElement('td');
                for(const [campo,valor] of [['id_origen_ruta_parada',t.origen],['id_destino_ruta_parada',t.destino]]){const i=document.createElement('input');i.type='hidden';i.name='trayectos['+n+']['+campo+']';i.value=valor;i.disabled=true;valores.append(i);}
                const importe=document.createElement('input');importe.type='text';importe.inputMode='decimal';importe.maxLength=11;importe.className='form-control field__control';importe.name='trayectos['+n+'][importe]';importe.dataset.importe='';importe.setAttribute('aria-label','Importe '+t.nombre_origen+' a '+t.nombre_destino);importe.disabled=true;
                const mensaje=document.createElement('p');mensaje.className='field-error';mensaje.setAttribute('role','status');valores.append(importe,mensaje);fila.append(valores);cuerpo.append(fila);
                const cambiar=()=>{valores.querySelectorAll('input').forEach(i=>i.disabled=!elegir.checked);importe.required=elegir.checked;actualizar();};
                elegir.addEventListener('change',cambiar);
                const clave=t.origen+'-'+t.destino;if(restaurar&&Object.hasOwn(elegidos,clave)){importe.value=elegidos[clave];elegir.checked=true;}
                monetario(importe,mensaje);cambiar();
            });
        }
        actualizar();
    };
    monetario(form.elements.importe, directo.querySelector('[data-importe-aviso]'));
    todos.addEventListener('change',()=>{const valor=todos.checked;cuerpo.querySelectorAll('[data-elegir]').forEach(c=>{c.checked=valor;c.dispatchEvent(new Event('change'));});});
    selector.addEventListener('change',async()=>{
        if([...form.querySelectorAll('[data-importe]')].some(i=>i.value!=='')&&!window.confirm('Cambiar de ruta descartará los importes capturados. ¿Desea continuar?')){selector.value=rutaAnterior;return;}
        rutaAnterior=selector.value;const actual=++peticion;form.hidden=true;campos.disabled=true;aviso.textContent='';
        document.querySelector('[data-ruta-completa]').textContent=selector.selectedOptions[0]?.textContent||'Seleccione una ruta.';
        if(!selector.value)return;
        aviso.textContent='Cargando trayectos…';
        try{const base=document.querySelector('meta[name="sfatsa-base"]')?.content||'';const r=await fetch(base+'/?ruta=tarifas.trayectos&id_ruta='+encodeURIComponent(selector.value),{headers:{Accept:'application/json'},cache:'no-store'});if(!r.ok)throw Error();const datos=await r.json();if(actual!==peticion)return;dibujar(datos);aviso.textContent='';}catch{if(actual===peticion)aviso.textContent='No se pudieron cargar los trayectos. Vuelva a seleccionar la ruta o inicie sesión de nuevo.';}
    });
    const inicial=form.elements.fecha_inicial, final=form.elements.fecha_final;
    const fechas=()=>{final.min=inicial.value||inicial.min;final.setCustomValidity(final.value&&inicial.value&&final.value<inicial.value?'La fecha final debe ser igual o posterior a la inicial.':'');};
    inicial.addEventListener('change',fechas);final.addEventListener('change',fechas);fechas();
    form.addEventListener('submit',(e)=>{
        aviso.textContent='';
        if(form.dataset.servicio==='PARADAS_CONTINUAS'&&!cuerpo.querySelector('[data-elegir]:checked')){e.preventDefault();aviso.textContent='Seleccione al menos un trayecto.';return;}
        form.querySelectorAll('[data-importe]:not(:disabled)').forEach(i=>i.setCustomValidity(importeValido(i.value)?'':'Introduzca un importe positivo en MXN con máximo dos decimales.'));
        fechas();if(!form.checkValidity()){e.preventDefault();form.reportValidity();}
    });
    const configuracion=JSON.parse(form.dataset.configuracion);if(configuracion){dibujar(configuracion,true);}
});
