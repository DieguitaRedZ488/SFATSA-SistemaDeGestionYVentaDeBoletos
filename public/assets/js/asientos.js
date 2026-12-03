'use strict';
document.querySelectorAll('[data-trayecto-consulta]').forEach(form => {
  form.querySelectorAll('[data-trayecto-select]').forEach(select => select.addEventListener('change', () => {
    const origen = form.querySelector('[name="origen"]');
    const destino = form.querySelector('[name="destino"]');
    Array.from(destino.options).forEach(option => { option.disabled = Number(option.value) <= Number(origen.value); });
    if (Number(destino.value) <= Number(origen.value)) {
      const siguiente = Array.from(destino.options).find(option => !option.disabled);
      if (!siguiente) return;
      destino.value = siguiente.value;
    }
    form.requestSubmit();
  }));
});
document.querySelectorAll('[data-editor-asientos]').forEach(form => {
  const json = form.querySelector('[data-distribucion]');
  const visual = form.querySelector('[data-editor-visual]');
  const grid = form.querySelector('[data-editor-grid]');
  const filas = form.querySelector('[data-filas]');
  const columnas = form.querySelector('[data-columnas]');
  const numero = form.querySelector('[data-numero]');
  const tipo = form.querySelector('[data-tipo]');
  const status = form.querySelector('[data-editor-status]');
  const cargar = form.querySelector('[data-cargar-json]');
  let mapa = [];
  const guardar = () => {
    json.value = JSON.stringify(mapa, null, 2);
    status.textContent = `${mapa.filter(c => c.tipo === 'ASIENTO').length} asientos comerciales. El conductor está excluido.`;
  };
  const render = () => {
    const f = Math.max(Number(filas.value) || 1, ...mapa.map(c => c.fila));
    const c = Math.max(Number(columnas.value) || 1, ...mapa.map(c => c.columna));
    if (f > 20 || c > 8 || f < 1 || c < 1) { status.textContent = 'Use hasta 20 filas y 8 columnas.'; return; }
    filas.value = f; columnas.value = c;
    grid.className = `seat-map seat-cols-${c}`;
    grid.replaceChildren();
    for (let row = 1; row <= f; row++) {
      for (let col = 1; col <= c; col++) {
        const actual = mapa.find(celda => celda.fila === row && celda.columna === col);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = `seat-cell seat-row-${row} seat-col-${col} ${actual?.tipo === 'ASIENTO' ? 'seat--libre' : 'seat--elemento'}`;
        button.textContent = actual ? (actual.tipo === 'ASIENTO' ? actual.numero : { CONDUCTOR: 'Conductor', PASILLO: 'Pasillo', PUERTA: 'Puerta' }[actual.tipo]) : '+';
        button.setAttribute('aria-label', `Fila ${row}, columna ${col}: ${actual ? button.textContent : 'vacía'}`);
        button.addEventListener('click', () => {
          const valor = Number(numero.value);
          if (tipo.value === 'ASIENTO' && (!Number.isInteger(valor) || valor < 1 || valor > 999)) { status.textContent = 'Indique un número de asiento entre 1 y 999.'; return; }
          mapa = mapa.filter(celda => celda.fila !== row || celda.columna !== col);
          if (tipo.value !== 'VACIO') mapa.push({ fila: row, columna: col, tipo: tipo.value, numero: tipo.value === 'ASIENTO' ? valor : null });
          if (tipo.value === 'ASIENTO') numero.value = valor + 1;
          guardar(); render();
          grid.querySelector(`.seat-row-${row}.seat-col-${col}`)?.focus();
        });
        grid.append(button);
      }
    }
  };
  const leer = () => {
    try {
      const entrada = JSON.parse(json.value);
      if (!Array.isArray(entrada) || entrada.length > 120 || entrada.some(c => !Number.isInteger(c.fila) || !Number.isInteger(c.columna) || c.fila < 1 || c.fila > 20 || c.columna < 1 || c.columna > 8 || !['ASIENTO', 'CONDUCTOR', 'PASILLO', 'PUERTA'].includes(c.tipo))) throw new Error();
      mapa = entrada;
      guardar(); render();
    } catch { status.textContent = 'La definición no puede representarse. Revise el JSON sin perder los datos capturados.'; }
  };
  visual.hidden = false; cargar.hidden = false;
  cargar.addEventListener('click', leer);
  filas.addEventListener('change', render); columnas.addEventListener('change', render);
  leer();
});
