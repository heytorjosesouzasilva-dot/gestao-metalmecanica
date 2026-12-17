<?php
/** FERRAMENTAS - HISTÓRICO DE RETIRADAS E DEVOLUÇÕES */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('ferramentas.visualizar');

[$ini, $fim] = filtro_periodo(date('Y-m-d', strtotime('-90 days')));
$ferramenta = req_int('ferramenta');
$responsavel = req_int('responsavel');
$where = 'WHERE m.data_movimentacao >= ? AND m.data_movimentacao < DATE_ADD(?, INTERVAL 1 DAY)';
$params = [$ini, $fim];
if ($ferramenta) { $where .= ' AND m.id_ferramenta = ?'; $params[] = $ferramenta; }
if ($responsavel) { $where .= ' AND m.id_responsavel = ?'; $params[] = $responsavel; }
[$movs, $total, $pagina, $totalPaginas] = paginar(
    'm.*, f.codigo, f.nome AS ferramenta, r.nome AS responsavel, g.nome AS registrado_por',
    "FROM movimentacoes_ferramentas m
     JOIN ferramentas f ON f.id_ferramenta = m.id_ferramenta
     JOIN usuarios r ON r.id_usuario = m.id_responsavel
     JOIN usuarios g ON g.id_usuario = m.id_registrado_por $where",
    $params,
    'm.data_movimentacao DESC, m.id_movimentacao_ferramenta DESC',
    50
);
$listaF = array_column(db_all("SELECT id_ferramenta, CONCAT(codigo,' - ',nome) n FROM ferramentas ORDER BY nome"), 'n', 'id_ferramenta');
$listaU = array_column(db_all('SELECT id_usuario, nome FROM usuarios ORDER BY nome'), 'nome', 'id_usuario');

$pageTitle = 'Histórico de ferramentas';
require APP_ROOT . '/layout/header.php';
?>
<div class="card"><div class="card-body">
  <form class="row g-2 mb-3 filtros" method="get">
    <div class="col-md-2"><label class="form-label">De</label><input type="date" class="form-control" name="inicio" value="<?= e($ini) ?>"></div>
    <div class="col-md-2"><label class="form-label">Até</label><input type="date" class="form-control" name="fim" value="<?= e($fim) ?>"></div>
    <div class="col-md-3"><label class="form-label">Ferramenta</label><select class="form-select" name="ferramenta"><?= opcoes($listaF, $ferramenta, 'Todas') ?></select></div>
    <div class="col-md-3"><label class="form-label">Responsável</label><select class="form-select" name="responsavel"><?= opcoes($listaU, $responsavel, 'Todos') ?></select></div>
    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-secondary w-100">Filtrar</button></div>
  </form>
  <div class="table-responsive"><table class="table table-sm table-hover">
    <thead><tr><th>Data</th><th>Ferramenta</th><th>Tipo</th><th class="text-center">Qtd.</th><th>Responsável</th><th>Registrado por</th><th>Observações</th></tr></thead>
    <tbody>
    <?php foreach ($movs as $m): ?>
      <tr><td class="text-nowrap"><?= e(fmt_datahora($m['data_movimentacao'])) ?></td><td><?= e($m['codigo'] . ' - ' . $m['ferramenta']) ?></td><td><?= badge($m['tipo']) ?></td>
        <td class="text-center"><?= (int) $m['quantidade'] ?></td><td><?= e($m['responsavel']) ?></td><td><?= e($m['registrado_por']) ?></td><td class="small"><?= e($m['observacoes']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$movs): ?><tr><td colspan="7" class="text-center text-muted py-4">Nenhuma movimentação no período.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
  <?= links_paginacao($pagina, $totalPaginas) ?>
</div></div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
