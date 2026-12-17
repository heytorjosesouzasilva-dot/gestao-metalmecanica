/* ==========================================================================
   APONTAMENTO DE PRODUÇÃO - prévia de saldos e linhas de consumo
   (A validação definitiva é feita no PHP e no banco; isto é só ajuda visual.)
   ========================================================================== */
(function () {
  var form = document.getElementById('form-apontamento');
  if (!form) return;
  var dados = JSON.parse(document.getElementById('dados-producao').textContent);
  var saldos = dados.saldos || {};

  function valor(nome) {
    var el = form.querySelector('[name="' + nome + '"]');
    return el ? lerNumero(el.value) : 0;
  }

  function atualizarPrevia() {
    var s = {};
    [1, 2, 3, 4].forEach(function (o) { s[o] = Number(saldos[o] || 0); });
    var erro = false;
    s[1] += valor('entrada_tubos');
    [[1, 2, 't12'], [2, 3, 't23'], [3, 4, 't34']].forEach(function (t) {
      var saida = valor(t[2] + '_saida');
      var entrada = valor(t[2] + '_entrada');
      var campo = form.querySelector('[name="' + t[2] + '_saida"]');
      if (saida - s[t[0]] > 0.0005) { erro = true; campo.classList.add('is-invalid'); }
      else { campo.classList.remove('is-invalid'); }
      s[t[0]] -= saida;
      s[t[1]] += entrada;
    });
    [1, 2, 3, 4].forEach(function (o) {
      var td = document.querySelector('[data-saldo-final="' + o + '"]');
      if (td) {
        td.textContent = formatarNumero(s[o]);
        td.classList.toggle('text-danger', s[o] < 0);
      }
    });
    document.getElementById('alerta-saldo').classList.toggle('d-none', !erro);
  }

  form.querySelectorAll('.qtd').forEach(function (el) { el.addEventListener('input', atualizarPrevia); });
  atualizarPrevia();

  // Linhas de consumo dinâmicas
  var tbody = document.querySelector('#tabela-consumos tbody');
  document.getElementById('btn-add-consumo').addEventListener('click', function () {
    var modelo = tbody.querySelector('tr');
    var nova = modelo.cloneNode(true);
    nova.querySelectorAll('input').forEach(function (i) { i.value = ''; });
    nova.querySelectorAll('select').forEach(function (s) { s.selectedIndex = 0; });
    tbody.appendChild(nova);
  });
  tbody.addEventListener('click', function (ev) {
    var btn = ev.target.closest('.btn-remover-linha');
    if (!btn) return;
    var linhas = tbody.querySelectorAll('tr');
    var tr = btn.closest('tr');
    if (linhas.length > 1) { tr.remove(); }
    else {
      tr.querySelectorAll('input').forEach(function (i) { i.value = ''; });
      tr.querySelectorAll('select').forEach(function (s) { s.selectedIndex = 0; });
    }
  });
})();
