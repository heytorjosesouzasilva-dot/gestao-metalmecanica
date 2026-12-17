<?php
/** ESTOQUE - listagem com saldo atual e alerta de estoque mínimo */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('estoque.visualizar');

$busca = get_str('busca', 100);
$filtro = get_str('filtro', 10); // '' | baixo | inativos
$where = 'WHERE 1=1';
$params = [];
if ($busca !== '') { $where .= ' AND (v.nome LIKE ? OR v.codigo LIKE ?)'; $params[] = "%$busca%"; $params[] = "%$busca%"; }
if ($filtro === 'inativos') { $where .= ' AND v.ativo = 0'; } else { $where .= ' AND v.ativo = 1'; }
if ($filtro === 'baixo') { $where .= ' AND v.abaixo_estoque_minimo = 1'; }

$itens = db_all("SELECT v.*, s.saldo AS saldo_operacional FROM vw_saldo_estoque v LEFT JOIN saldos_estoque s ON s.id_consumivel = v.id_consumivel $where ORDER BY v.abaixo_estoque_minimo DESC, v.nome", $params);
$qtdBaixo = (int) db_value('SELECT COUNT(*) FROM vw_saldo_estoque WHERE ativo = 1 AND abaixo_estoque_minimo = 1');
$valorTotal = 0;
foreach ($itens as $i) { $valorTotal += (float) $i['saldo_calculado_historico'] * (float) $i['custo_medio']; }

$pageTitle = 'Estoque de consumíveis';
require APP_ROOT . '/layout/header.php';
?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?php if (pode('consumiveis.gerenciar')): ?><a class="btn btn-primary" href="<?= e(url('modulos/estoque/consumivel_form.php')) ?>"><i class="bi bi-plus-lg"></i> Novo consumível</a><?php endif; ?>
  <?php if (pode('estoque.movimentar')): ?>
    <a class="btn btn-success" href="<?= e(url('modulos/estoque/entrada.php')) ?>"><i class="bi bi-box-arrow-in-down"></i> Entrada de material</a>
    <a class="btn btn-outline-warning" href="<?= e(url('modulos/estoque/ajuste.php')) ?>"><i class="bi bi-sliders"></i> Ajuste justificado</a>
  <?php endif; ?>
  <a class="btn btn-outline-secondary" href="<?= e(url('modulos/estoque/historico.php')) ?>"><i class="bi bi-clock-history"></i> Histórico</a>
  <a class="btn btn-outline-secondary" href="<?= e(url('modulos/estoque/consumo.php')) ?>"><i class="bi bi-graph-down"></i> Consumo por dia/período</a>
  <a class="btn btn-outline-secondary" href="<?= e(url('modulos/estoque/contagens.php')) ?>"><i class="bi bi-list-check"></i> Contagens</a>
</div>

<?php if ($qtdBaixo > 0): ?>
  <div class="alert alert-warning d-flex align-items-center"><i class="bi bi-exclamation-triangle-fill me-2"></i>
    <div><strong><?= $qtdBaixo ?></strong> consumível(is) abaixo do estoque mínimo. <a href="?filtro=baixo" class="alert-link">Ver somente estes</a></div></div>
<?php endif; ?>

<div class="card">
  <div class="card-body">
    <form class="row g-2 mb-3 filtros" method="get">
      <div class="col-md-6"><input class="form-control" name="busca" value="<?= e($busca) ?>" placeholder="Buscar por nome ou código"></div>
      <div class="col-md-4"><select class="form-select" name="filtro"><?= opcoes(['baixo' => 'Somente abaixo do mínimo', 'inativos' => 'Inativos'], $filtro, 'Todos os ativos') ?></select></div>
      <div class="col-md-2"><button class="btn btn-outline-secondary w-100"><i class="bi bi-search"></i> Filtrar</button></div>
    </form>
    <div class="table-responsive">
      <table class="table table-hover">
        <thead><tr><th>Código</th><th>Consumível</th><th>Un.</th><th class="text-end">Saldo atual</th><th class="text-end">Estoque mínimo</th><th class="text-end">Custo médio</th><th class="text-end">Valor em estoque</th><th>Situação</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($itens as $i): ?>
          <tr class="<?= $i['abaixo_estoque_minimo'] && $i['ativo'] ? 'table-warning' : '' ?>">
            <td><?= e($i['codigo'] ?? '-') ?></td>
            <td class="fw-semibold"><?= e($i['nome']) ?></td>
            <td><?= e($i['unidade']) ?></td>
            <td class="text-end"><?= e(fmt_num($i['saldo_calculado_historico'])) ?>
              <?php if (abs((float) $i['saldo_calculado_historico'] - (float) $i['saldo_operacional']) > 0.0005): ?><i class="bi bi-exclamation-triangle text-danger" title="Saldo operacional divergente: <?= e(fmt_num($i['saldo_operacional'])) ?>"></i><?php endif; ?></td>
            <td class="text-end"><?= e(fmt_num($i['estoque_minimo'])) ?></td>
            <td class="text-end"><?= e(fmt_moeda($i['custo_medio'])) ?></td>
            <td class="text-end"><?= e(fmt_moeda((float) $i['saldo_calculado_historico'] * (float) $i['custo_medio'])) ?></td>
            <td><?= !$i['ativo'] ? '<span class="badge text-bg-secondary">Inativo</span>' : ($i['abaixo_estoque_minimo'] ? '<span class="badge text-bg-danger">Estoque baixo</span>' : '<span class="badge text-bg-success">OK</span>') ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-secondary" title="Histórico" href="<?= e(url('modulos/estoque/historico.php', ['consumivel' => $i['id_consumivel'], 'inicio' => date('Y-m-d', strtotime('-90 days'))])) ?>"><i class="bi bi-clock-history"></i></a>
              <?php if (pode('consumiveis.gerenciar')): ?><a class="btn btn-sm btn-outline-primary" title="Editar" href="<?= e(url('modulos/estoque/consumivel_form.php', ['id' => $i['id_consumivel']])) ?>"><i class="bi bi-pencil"></i></a><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$itens): ?><tr><td colspan="9" class="text-center text-muted py-4">Nenhum consumível encontrado.</td></tr><?php endif; ?>
        </tbody>
        <tfoot><tr><th colspan="6">Valor total listado</th><th class="text-end"><?= e(fmt_moeda($valorTotal)) ?></th><th colspan="2"></th></tr></tfoot>
      </table>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
