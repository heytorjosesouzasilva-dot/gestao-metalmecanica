/* ==========================================================================
   GRÁFICOS DO DASHBOARD (Chart.js)
   Cores na ordem fixa da paleta categórica validada (azul, laranja, verde-água, amarelo).
   ========================================================================== */
(function () {
  if (!window.Chart) return;
  var el = document.getElementById('dados-dashboard');
  if (!el) return;
  var dados = JSON.parse(el.textContent);
  var CORES = ['#CCA43B', '#181D26', '#3E7CB1', '#8C96A6']; // cores da ITS
  var TEXTO = '#475569';
  var GRADE = '#eef2f7';

  Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
  Chart.defaults.color = TEXTO;

  function moeda(v) { return 'R$ ' + Number(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  var eixos = function (formatador) {
    return {
      x: { grid: { display: false }, border: { color: '#cbd5e1' } },
      y: { beginAtZero: true, grid: { color: GRADE }, border: { display: false }, ticks: { callback: formatador } }
    };
  };

  // Produção diária: uma linha por etapa, com tooltip de todas as séries no dia (crosshair).
  if (dados.producao && document.getElementById('grafico-producao')) {
    new Chart(document.getElementById('grafico-producao'), {
      type: 'line',
      data: {
        labels: dados.producao.rotulos,
        datasets: dados.producao.series.map(function (s, i) {
          return { label: s.nome, data: s.dados, borderColor: CORES[i], backgroundColor: CORES[i], borderWidth: 2,
                   pointRadius: 4, pointHoverRadius: 6, pointBorderColor: '#fff', pointBorderWidth: 2, tension: 0 };
        })
      },
      options: {
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { position: 'top', align: 'start', labels: { usePointStyle: true, boxWidth: 8 } },
          tooltip: { callbacks: { label: function (c) { return ' ' + c.dataset.label + ': ' + formatarNumero(c.parsed.y); } } }
        },
        scales: eixos(function (v) { return formatarNumero(v); })
      }
    });
  }

  // Consumo: barras horizontais, uma única série (uma cor).
  if (dados.consumo && document.getElementById('grafico-consumo')) {
    new Chart(document.getElementById('grafico-consumo'), {
      type: 'bar',
      data: { labels: dados.consumo.rotulos, datasets: [{ label: 'Quantidade consumida', data: dados.consumo.series[0].dados,
              backgroundColor: CORES[0], borderRadius: 4, borderSkipped: 'start', barThickness: 18 }] },
      options: {
        indexAxis: 'y', maintainAspectRatio: false,
        plugins: { legend: { display: false },
          tooltip: { callbacks: { label: function (c) { return ' ' + formatarNumero(c.parsed.x) + ' ' + (dados.consumo.unidades[c.dataIndex] || ''); } } } },
        scales: { x: { beginAtZero: true, grid: { color: GRADE }, border: { display: false } }, y: { grid: { display: false } } }
      }
    });
  }

  // Custos mensais: barras empilhadas (consumíveis + despesas) com 2px de espaço entre segmentos.
  if (dados.custos && document.getElementById('grafico-custos')) {
    new Chart(document.getElementById('grafico-custos'), {
      type: 'bar',
      data: { labels: dados.custos.rotulos, datasets: dados.custos.series.map(function (s, i) {
        return { label: s.nome, data: s.dados, backgroundColor: CORES[i], borderColor: '#fff', borderWidth: { top: 2 }, borderRadius: 4, borderSkipped: 'start', maxBarThickness: 36 };
      }) },
      options: {
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: { legend: { position: 'top', align: 'start', labels: { usePointStyle: true, boxWidth: 8 } },
          tooltip: { callbacks: { label: function (c) { return ' ' + c.dataset.label + ': ' + moeda(c.parsed.y); } } } },
        scales: { x: { stacked: true, grid: { display: false } }, y: { stacked: true, beginAtZero: true, grid: { color: GRADE }, border: { display: false }, ticks: { callback: moeda } } }
      }
    });
  }
})();
