'use strict';
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
let checks = 0;
const verificar = (valor) => { assert.ok(valor); checks++; };
const eventosFormulario = [];
const campo = {
    value: '', selectionStart: 0, selectionEnd: 0, eventos: {},
    form: { addEventListener: (tipo, accion, captura) => eventosFormulario.push({ tipo, accion, captura }) },
    addEventListener(tipo, accion) { this.eventos[tipo] = accion; },
    setSelectionRange(inicio, fin) { this.selectionStart = inicio; this.selectionEnd = fin; },
};
const codigo = fs.readFileSync(__dirname + '/../public/assets/js/normalizacion-nombres.js', 'utf8');
vm.runInNewContext(codigo, { document: { querySelectorAll: (selector) => { verificar(selector === 'input[data-normalizar-nombre]'); return [campo]; } } });
const escribir = (texto) => { campo.value = texto; campo.selectionStart = campo.selectionEnd = texto.length; campo.eventos.input(); };
escribir('José güémez muñoz'); verificar(campo.value === 'JOSÉ GÜÉMEZ MUÑOZ');
escribir('Ana '); verificar(campo.value === 'ANA '); // Sigue siendo posible escribir el apellido.
escribir("  María\u00A0  de la\tPeña "); campo.eventos.blur(); verificar(campo.value === 'MARÍA DE LA PEÑA');
escribir("Jose\u0301 Mun\u0303oz"); verificar(campo.value === 'JOSÉ MUÑOZ');
escribir("O'Connor Jean-Luc"); verificar(campo.value === "O'CONNOR JEAN-LUC");
escribir('ß'); verificar(campo.value === 'SS' && campo.selectionStart === 2);
campo.eventos.compositionstart(); escribir('iñ'); verificar(campo.value === 'iñ');
campo.eventos.compositionend(); verificar(campo.value === 'IÑ');
campo.value = '  maría  josé '; eventosFormulario[0].accion(); verificar(campo.value === 'MARÍA JOSÉ' && eventosFormulario[0].captura);
vm.runInNewContext(codigo, { document: { querySelectorAll: () => [] } }); verificar(true);
console.log(`Normalización progresiva: ${checks} comprobaciones correctas; escritura, pegado, composición y envío.`);
