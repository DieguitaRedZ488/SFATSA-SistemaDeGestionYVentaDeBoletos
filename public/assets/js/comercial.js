'use strict';
document.querySelectorAll('[data-comercial-confirm]').forEach(form => {
  form.addEventListener('submit', event => {
    if (form.dataset.sending) { event.preventDefault(); return; }
    form.dataset.sending = '1';
    form.querySelector('button[type="submit"]').disabled = true;
    form.querySelector('[data-comercial-status]').textContent = 'Procesando. Consulte el estado antes de repetir.';
  });
  window.addEventListener('pageshow', () => {
    delete form.dataset.sending;
    form.querySelector('button[type="submit"]').disabled = false;
    form.querySelector('[name="autorizacion_clave"]').value = '';
  });
});
document.querySelector('[data-print-reporte]')?.addEventListener('click', () => window.print());
