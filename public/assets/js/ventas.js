'use strict';
(() => {
  const form = document.querySelector('[data-sale-form]');
  const money = cents => `${Math.floor(cents / 100)}.${String(cents % 100).padStart(2, '0')}`;
  if (form) {
    const method = form.querySelector('[data-payment-method]');
    const cash = form.querySelector('[data-cash]');
    const refresh = () => {
      const selected = [...form.querySelectorAll('[name="asientos[]"]:checked')].map(e => e.value);
      const total = Number(form.dataset.unitCents) * selected.length;
      const effective = method.selectedOptions[0]?.dataset.method === 'EFECTIVO';
      cash.disabled = !effective;
      cash.required = effective;
      if (!effective) cash.value = '';
      form.querySelector('[data-sale-summary]').textContent = `Asientos: ${selected.join(', ') || 'ninguno'} · Total: $${money(total)} MXN. La selección no reserva lugares.`;
      const valid = /^(0|[1-9][0-9]{0,9})(\.[0-9]{1,2})?$/.test(cash.value);
      const parts = cash.value.split('.');
      const received = valid ? Number(parts[0]) * 100 + Number((parts[1] || '').padEnd(2, '0')) : 0;
      form.querySelector('[data-change]').textContent = effective && valid ? (received >= total ? `Cambio: $${money(received - total)} MXN` : 'El efectivo es insuficiente.') : '';
    };
    form.addEventListener('change', refresh);
    form.addEventListener('input', refresh);
    form.addEventListener('submit', event => {
      if (!form.querySelector('[name="asientos[]"]:checked')) { event.preventDefault(); form.querySelector('[data-sale-summary]').textContent = 'Seleccione al menos un asiento disponible.'; }
    });
    refresh();
  }
  const confirmation = document.querySelector('[data-sale-confirm]');
  if (confirmation) confirmation.addEventListener('submit', event => {
    if (confirmation.dataset.sending) { event.preventDefault(); return; }
    confirmation.dataset.sending = '1';
    confirmation.querySelector('button[type="submit"]').disabled = true;
    confirmation.querySelector('[data-confirm-status]').textContent = 'Confirmando la venta. Espere el resultado.';
  });
  window.addEventListener('pageshow', () => {
    if (confirmation) { delete confirmation.dataset.sending; confirmation.querySelector('button[type="submit"]').disabled = false; }
  });
  document.querySelector('[data-print]')?.addEventListener('click', () => window.print());
})();
