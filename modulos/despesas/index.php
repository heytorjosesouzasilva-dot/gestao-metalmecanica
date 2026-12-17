<?php
/** DESPESAS - consulta por período, prestador e demanda */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('despesas.visualizar');

[$ini, $fim] = filtro_periodo();
$prestador = req_int('prestador');
$demanda = get_str('demanda', 20); // '' | 'sem' | id
$where = 'WHERE d.data_despesa BETWEEN ? AND ?';
$params = [$ini, $fim];
if ($prestador) { $where .= ' AND d.id_prestador = ?'; $params[] = $prestador; }
if ($demanda === 'sem') { $where .= ' AND d.id_demanda IS NULL'; }
elseif (ctype_digit($demanda)) { $where .= ' AND d.id_demanda = ?'; $params[] = (int) $demanda; }

$from = "FROM despesas d LEFT JOIN prestadores p ON p.id_prestador = d.id_prestador LEFT JOIN demandas dm ON dm.id_demanda = d.id_demanda
         JOIN usuarios u ON u.id_usuario = d.id_registrado_por $where";
[$despesas, $total, $pagina, $totalPaginas] = paginar('d.*, p.nome AS prestador, dm.codigo AS demanda, u.nome AS registrado_por', $from, $params, 'd.data_despesa DESC, d.id_despesa DESC', 50);
$soma = (float) db_value("SELECT COALESCE(SUM(d.valor),0) $from", $params);
$porPrestador = db_all("SELECT COALESCE(p.nome, 'Sem prestador') AS nome, SUM(d.valor) AS total $from GROUP BY p.id_prestador, p.nome ORDER BY total DESC", $params);
$listaP = array_column(db_all('SELECT id_prestador, nome FROM prestadores ORDER BY nome'), 'nome', 'id_prestador');
$listaD = array_column(db_all('SELECT id_demanda, codigo FROM demandas ORDER BY codigo'), 'codigo', 'id_demanda');

$pageTitle = 'Despesas e custos';
require APP_ROOT . '/layout/header.php';
?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?php if (pode('despesas.gerenciar')): ?><a class="btn btn-primary" href="<?= e(url('modulos/despesas/form.php')) ?>"><i class="bi bi-plus-lg"></i> Nova despesa</a><?php endif; ?>
  <a class="btn btn-outline-secondary" href="<?= e(url('modulos/despesas/custos.php')) ?>"><i class="bi bi-calculator"></i> Custos da produção</a>
</div>
<div class="card mb-4"><div class="card-body">
  <form class="row g-2 filtros" method="get">
    <div class="col-md-2"><label class="form-label">De</label><input type="date" class="form-control" name="inicio" value="<?= e($ini) ?>"></div>
    <div class="col-md-2"><label class="form-label">Até</label><input type="date" class="form-control" name="fim" value="<?= e($fim) ?>"></div>
    <div class="col-md-3"><label class="form-label">Prestador</label><select class="form-select" name="prestador"><?= opcoes($listaP, $prestador, 'Todos') ?></select></div>
    <div class="col-md-3"><label class="form-label">Demanda</label><select class="form-select" name="demanda"><?= opcoes(['sem' => 'Sem vínculo com demanda'] + $listaD, $demanda, 'Todas') ?></select></div>
    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-secondary w-100">Filtrar</button></div>
  </form>
</div></div>
<div class="row g-4">
  <div class="col-lg-8">
    <div class="card"><div class="card-header d-flex"><span class="me-auto">Despesas (<?= $total ?>)</span><strong><?= e(fmt_moeda($soma)) ?></strong></div>
      <div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Data</th><th>Descrição</th><th>Prestador</th><th>Demanda</th><th class="text-end">Valor</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($despesas as $d): ?>
          <tr>
            <td class="text-nowrap"><?= e(fmt_data($d['data_despesa'])) ?></td>
            <td><?= e($d['descricao']) ?><?php if ($d['observacoes']): ?><div class="small text-muted"><?= e($d['observacoes']) ?></div><?php endif; ?></td>
            <td><?= e($d['prestador'] ?? '-') ?></td>
            <td><?= $d['demanda'] ? e($d['demanda']) : '<span class="text-muted small">sem vínculo</span>' ?></td>
            <td class="text-end text-nowrap"><?= e(fmt_moeda($d['valor'])) ?></td>
            <td class="text-end"><?php if (pode('despesas.gerenciar')): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('modulos/despesas/form.php', ['id' => $d['id_despesa']])) ?>"><i class="bi bi-pencil"></i></a><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$despesas): ?><tr><td colspan="6" class="text-center text-muted py-4">Nenhuma despesa no período.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
      <div class="card-body"><?= links_paginacao($pagina, $totalPaginas) ?></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card"><div class="card-header">Total por prestador</div>
      <ul class="list-group list-group-flush">
        <?php foreach ($porPrestador as $pp): ?><li class="list-group-item d-flex justify-content-between"><span><?= e($pp['nome']) ?></span><strong><?= e(fmt_moeda($pp['total'])) ?></strong></li><?php endforeach; ?>
        <?php if (!$porPrestador): ?><li class="list-group-item text-muted">Sem dados.</li><?php endif; ?>
      </ul>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
