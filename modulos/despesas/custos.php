<?php
/**
 * CUSTOS RELACIONADOS À PRODUÇÃO
 * - Consumíveis: quantidade consumida x custo unitário gravado na saída.
 * - Despesas: lançamentos do período.
 * Custos só são atribuídos a uma demanda quando existe vínculo registrado
 * (apontamento ou despesa ligados à demanda). O restante aparece como
 * "Sem vínculo / não atribuível".
 */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('despesas.visualizar');

[$ini, $fim] = filtro_periodo();
$consumo = db_all(
    "SELECT COALESCE(dm.codigo, '') AS demanda, dm.id_demanda, SUM(me.quantidade * me.custo_unitario) AS custo
       FROM movimentacoes_estoque me
       JOIN consumos_producao cp ON cp.id_consumo_producao = me.id_consumo_producao
       JOIN apontamentos_producao ap ON ap.id_apontamento = cp.id_apontamento
       LEFT JOIN demandas dm ON dm.id_demanda = ap.id_demanda
      WHERE me.tipo = 'CONSUMO_PRODUCAO' AND ap.data_producao >= ? AND ap.data_producao < DATE_ADD(?, INTERVAL 1 DAY)
      GROUP BY dm.id_demanda, dm.codigo",
    [$ini, $fim]
);
$despesas = db_all(
    "SELECT COALESCE(dm.codigo, '') AS demanda, dm.id_demanda, SUM(d.valor) AS custo
       FROM despesas d LEFT JOIN demandas dm ON dm.id_demanda = d.id_demanda
      WHERE d.data_despesa BETWEEN ? AND ?
      GROUP BY dm.id_demanda, dm.codigo",
    [$ini, $fim]
);
$tabela = [];
foreach ([['consumo', $consumo], ['despesa', $despesas]] as [$tipo, $linhas]) {
    foreach ($linhas as $l) {
        $chave = $l['id_demanda'] ?? 0;
        $tabela[$chave]['demanda'] = $l['demanda'];
        $tabela[$chave]['id'] = $l['id_demanda'];
        $tabela[$chave][$tipo] = ($tabela[$chave][$tipo] ?? 0) + (float) $l['custo'];
    }
}
uasort($tabela, static function ($a, $b) { return ($a['id'] === null) <=> ($b['id'] === null) ?: strcmp((string) $a['demanda'], (string) $b['demanda']); });
$totC = array_sum(array_column($tabela, 'consumo'));
$totD = array_sum(array_column($tabela, 'despesa'));
$producao = db_all(
    "SELECT e.nome, e.ordem, SUM(m.quantidade_entrada) AS qtd FROM movimentacoes_etapas m JOIN etapas_producao e ON e.id_etapa = m.id_etapa_destino
      WHERE m.tipo IN ('ENTRADA','TRANSFERENCIA') AND m.data_movimentacao >= ? AND m.data_movimentacao < DATE_ADD(?, INTERVAL 1 DAY)
      GROUP BY e.id_etapa, e.nome, e.ordem ORDER BY e.ordem",
    [$ini, $fim]
);

$pageTitle = 'Custos relacionados à produção';
require APP_ROOT . '/layout/header.php';
?>
<div class="card mb-4"><div class="card-body">
  <form class="row g-2 filtros" method="get">
    <div class="col-md-3"><label class="form-label">De</label><input type="date" class="form-control" name="inicio" value="<?= e($ini) ?>"></div>
    <div class="col-md-3"><label class="form-label">Até</label><input type="date" class="form-control" name="fim" value="<?= e($fim) ?>"></div>
    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-secondary w-100">Filtrar</button></div>
  </form>
</div></div>
<div class="row g-3 mb-4">
  <div class="col-md-4"><div class="card"><div class="card-body kpi"><div class="kpi-icon bg-soft-orange"><i class="bi bi-box-seam"></i></div><div><div class="kpi-valor"><?= e(fmt_moeda($totC)) ?></div><div class="kpi-rotulo">Consumíveis usados na produção</div></div></div></div></div>
  <div class="col-md-4"><div class="card"><div class="card-body kpi"><div class="kpi-icon bg-soft-primary"><i class="bi bi-receipt"></i></div><div><div class="kpi-valor"><?= e(fmt_moeda($totD)) ?></div><div class="kpi-rotulo">Despesas lançadas</div></div></div></div></div>
  <div class="col-md-4"><div class="card"><div class="card-body kpi"><div class="kpi-icon bg-soft-danger"><i class="bi bi-cash-stack"></i></div><div><div class="kpi-valor"><?= e(fmt_moeda($totC + $totD)) ?></div><div class="kpi-rotulo">Custo total do período</div></div></div></div></div>
</div>
<div class="row g-4">
  <div class="col-lg-8">
    <div class="card"><div class="card-header">Custos por demanda</div>
      <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Demanda</th><th class="text-end">Consumíveis</th><th class="text-end">Despesas</th><th class="text-end">Total</th></tr></thead>
        <tbody>
        <?php foreach ($tabela as $t): ?>
          <tr class="<?= $t['id'] === null ? 'table-light' : '' ?>">
            <td><?= $t['id'] === null ? '<em>Sem vínculo / não atribuível a uma demanda</em>' : '<a href="' . e(url('modulos/demandas/ver.php', ['id' => $t['id']])) . '">' . e($t['demanda']) . '</a>' ?></td>
            <td class="text-end"><?= e(fmt_moeda($t['consumo'] ?? 0)) ?></td>
            <td class="text-end"><?= e(fmt_moeda($t['despesa'] ?? 0)) ?></td>
            <td class="text-end fw-semibold"><?= e(fmt_moeda(($t['consumo'] ?? 0) + ($t['despesa'] ?? 0))) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$tabela): ?><tr><td colspan="4" class="text-center text-muted py-4">Sem custos no período.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
      <div class="card-footer bg-white small text-muted">O sistema não rateia custos sem vínculo: eles permanecem separados até que exista informação suficiente.</div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card"><div class="card-header">Produção do período (entradas por etapa)</div>
      <ul class="list-group list-group-flush">
        <?php foreach ($producao as $p): ?><li class="list-group-item d-flex justify-content-between"><span><?= e($p['nome']) ?></span><strong><?= e(fmt_num($p['qtd'])) ?></strong></li><?php endforeach; ?>
        <?php if (!$producao): ?><li class="list-group-item text-muted">Sem produção.</li><?php endif; ?>
      </ul>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
