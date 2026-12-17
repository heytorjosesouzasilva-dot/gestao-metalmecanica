/* ==========================================================================
   JAVASCRIPT GERAL DO SISTEMA
   ========================================================================== */
document.addEventListener('DOMContentLoaded', function () {
  // Confirmação antes de ações importantes: <button data-confirmar="Texto">
  document.querySelectorAll('[data-confirmar]').forEach(function (el) {
    el.addEventListener('click', function (ev) {
      if (!confirm(el.getAttribute('data-confirmar'))) {
        ev.preventDefault();
        ev.stopImmediatePropagation();
      }
    });
  });

  // Evita duplo envio: desabilita o botão de envio após o primeiro clique.
  document.querySelectorAll('form[method="post"]').forEach(function (form) {
    form.addEventListener('submit', function () {
      if (form.dataset.enviando === '1') {
        return false;
      }
      form.dataset.enviando = '1';
      form.querySelectorAll('button[type="submit"], button:not([type])').forEach(function (b) {
        setTimeout(function () { b.disabled = true; }, 0);
      });
    });
  });

  // Fecha alertas de sucesso automaticamente.
  document.querySelectorAll('.alert-success').forEach(function (a) {
    setTimeout(function () {
      if (window.bootstrap) { bootstrap.Alert.getOrCreateInstance(a).close(); }
    }, 5000);
  });
});

/** Converte "1.234,5" ou "1234.5" em número. */
function lerNumero(txt) {
  if (txt === null || txt === undefined) return 0;
  var v = String(txt).trim().replace(/\s/g, '');
  if (v === '') return 0;
  if (v.indexOf(',') !== -1) { v = v.replace(/\./g, '').replace(',', '.'); }
  var n = parseFloat(v);
  return isNaN(n) ? 0 : n;
}

/** Formata número no padrão brasileiro. */
function formatarNumero(n, casas) {
  casas = casas === undefined ? 3 : casas;
  return Number(n).toLocaleString('pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: casas });
}
