<?php
/** ESTOQUE - CONSUMO POR DIA E POR PERÍODO (baseado nos apontamentos de produção) */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('estoque.visualizar');

[$ini, $fim] = filtro_periodo();
$consumivel = req_int('consumivel');
$agrupar = get_str('agrupar', 10) === 'dia' ? 'dia' : 'periodo';
$where = 'WHERE ap.data_producao >= ? AND ap.data_producao < DATE_ADD(?, INTERVAL 1 DAY)';
$params = [$ini, $fim];
if ($consumivel) { $where .= ' AND cp.id_consumivel = ?'; $params[] = $consumivel; }

$base = "FROM consumos_producao cp
         JOIN apontamentos_producao ap ON ap.id_apontamento = cp.id_apontamento
         JOIN consumiveis c ON c.id_consumivel = cp.id_consumivel
         JOIN unidades_medida u ON u.id_unidade = c.id_unidade
         LEFT JOIN movimentacoes_estoque me ON me.id_consumo_producao = cp.id_consumo_producao
         $where";
if ($agrupar === 'dia') {
    $linhas = db_all("SELECT DATE(ap.data_producao) AS dia, c.nome, u.codigo AS unidade, SUM(cp.quantidade) AS total, SUM(cp.quantidade * COALESCE(me.custo_unitario,0)) AS custo
                      $base GROUP BY DATE(ap.data_producao), c.id_consumivel, c.nome, u.codigo ORDER BY dia DESC, c.nome", $params);
} else {
    $linhas = db_all("SELECT c.nome, u.codigo AS unidade, SUM(cp.quantidade) AS total, SUM(cp.quantidade * COALESCE(me.custo_unitario,0)) AS custo, COUNT(DISTINCT ap.id_apontamento) AS apontamentos
                      $base GROUP BY c.id_consumivel, c.nome, u.codigo ORDER BY c.nome", $params);
}
$listaConsumiveis = array_column(db_all('SELECT id_consumivel, nome FROM consumiveis ORDER BY nome'), 'nome', 'id_consumivel');
$totalCusto = array_sum(array_map('floatval', array_column($linhas, 'custo')));

$pageTitle = 'Consumo de consumíveis';
require APP_ROOT . '/layout/header.php';
?>
<div class="card">
  <div class="card-body">
    <form class="row g-2 mb-3 filtros" method="get">
      <div class="col-md-2"><label class="form-label">De</label><input type="date" class="form-control" name="inicio" value="<?= e($ini) ?>"></div>
      <div class="col-md-2"><label class="form-label">Até</label><input type="date" class="form-control" name="fim" value="<?= e($fim) ?>"></div>
      <div class="col-md-4"><label class="form-label">Consumível</label><select class="form-select" name="consumivel"><?= opcoes($listaConsumiveis, $consumivel, 'Todos') ?></select></div>
      <div class="col-md-2"><label class="form-label">Agrupar</label><select class="form-select" name="agrupar"><?= opcoes(['periodo' => 'Total do período', 'dia' => 'Por dia'], $agrupar) ?></select></div>
      <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-secondary w-100">Filtrar</button></div>
    </form>
    <div class="table-responsive">
      <table class="table table-hover">
        <thead><tr><?php if ($agrupar === 'dia'): ?><th>Dia</th><?php endif; ?><th>Consumível</th><th class="text-end">Quantidade consumida</th><th class="text-end">Custo</th><?php if ($agrupar !== 'dia'): ?><th class="text-end">Apontamentos</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($linhas as $l): ?>
          <tr>
            <?php if ($agrupar === 'dia'): ?><td><?= e(fmt_data($l['dia'])) ?></td><?php endif; ?>
            <td><?= e($l['nome']) ?></td>
            <td class="text-end"><?= e(fmt_num($l['total'])) ?> <?= e($l['unidade']) ?></td>
            <td class="text-end"><?= e(fmt_moeda($l['custo'])) ?></td>
            <?php if ($agrupar !== 'dia'): ?><td class="text-end"><?= (int) $l['apontamentos'] ?></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$linhas): ?><tr><td colspan="5" class="text-center text-muted py-4">Nenhum consumo no período.</td></tr><?php endif; ?>
        </tbody>
        <tfoot><tr><th colspan="<?= $agrupar === 'dia' ? 3 : 2 ?>">Custo total</th><th class="text-end"><?= e(fmt_moeda($totalCusto)) ?></th><?php if ($agrupar !== 'dia'): ?><th></th><?php endif; ?></tr></tfoot>
      </table>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
