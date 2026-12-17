<?php
/** DEMANDAS - consulta com pesquisa por código, período e situação */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('demandas.visualizar');

$codigo = get_str('codigo', 60);
$status = get_str('status', 20);
$ini = get_str('inicio', 10);
$fim = get_str('fim', 10);
$prazo = get_str('prazo', 10); // '' | proximo | atrasado

$where = 'WHERE 1=1';
$params = [];
if ($codigo !== '') { $where .= ' AND (d.codigo LIKE ? OR d.descricao LIKE ?)'; $params[] = "%$codigo%"; $params[] = "%$codigo%"; }
if (em_lista($status, STATUS_DEMANDA)) { $where .= ' AND d.status = ?'; $params[] = $status; }
if ($status === 'ABERTAS') { $where .= " AND d.status <> 'CONCLUIDA'"; }
if (data_valida($ini)) { $where .= ' AND d.data_recebimento >= ?'; $params[] = $ini; }
if (data_valida($fim)) { $where .= ' AND d.data_recebimento <= ?'; $params[] = $fim; }
if ($prazo === 'proximo') {
    $where .= " AND d.status <> 'CONCLUIDA' AND d.prazo_entrega BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL " . DIAS_ALERTA_PRAZO_DEMANDA . ' DAY)';
} elseif ($prazo === 'atrasado') {
    $where .= " AND d.status <> 'CONCLUIDA' AND d.prazo_entrega < CURDATE()";
}

[$demandas, $total, $pagina, $totalPaginas] = paginar(
    'd.*, DATEDIFF(d.prazo_entrega, CURDATE()) AS dias_prazo,
     (SELECT COUNT(*) FROM apontamentos_producao a WHERE a.id_demanda = d.id_demanda) AS qtd_apontamentos',
    "FROM demandas d $where",
    $params,
    "FIELD(d.status,'EM_ANDAMENTO','PROGRAMADA','RECEBIDA','PAUSADA','CONCLUIDA'), d.prazo_entrega IS NULL, d.prazo_entrega, d.id_demanda DESC"
);

$pageTitle = 'Demandas';
require APP_ROOT . '/layout/header.php';
?>
<div class="card">
  <div class="card-header d-flex align-items-center">
    <span class="me-auto">Demandas (<?= $total ?>)</span>
    <?php if (pode('demandas.gerenciar')): ?>
      <a href="<?= e(url('modulos/demandas/form.php')) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Nova demanda</a>
    <?php endif; ?>
  </div>
  <div class="card-body">
    <form class="row g-2 mb-3 filtros" method="get">
      <div class="col-md-3"><label class="form-label">Código / descrição</label><input class="form-control" name="codigo" value="<?= e($codigo) ?>"></div>
      <div class="col-md-2"><label class="form-label">Situação</label>
        <select class="form-select" name="status"><?= opcoes(['ABERTAS' => 'Não concluídas'] + opcoes_enum(STATUS_DEMANDA), $status, 'Todas') ?></select></div>
      <div class="col-md-2"><label class="form-label">Recebida de</label><input type="date" class="form-control" name="inicio" value="<?= e($ini) ?>"></div>
      <div class="col-md-2"><label class="form-label">até</label><input type="date" class="form-control" name="fim" value="<?= e($fim) ?>"></div>
      <div class="col-md-2"><label class="form-label">Prazo</label>
        <select class="form-select" name="prazo"><?= opcoes(['proximo' => 'Próximo do prazo', 'atrasado' => 'Atrasadas'], $prazo, 'Qualquer') ?></select></div>
      <div class="col-md-1 d-flex align-items-end"><button class="btn btn-outline-secondary w-100" title="Filtrar"><i class="bi bi-search"></i></button></div>
    </form>
    <div class="table-responsive">
      <table class="table table-hover">
        <thead><tr><th>Código</th><th>Descrição</th><th class="text-end">Qtd. prevista (tubos)</th><th>Recebimento</th><th>Prazo de entrega</th><th>Situação</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($demandas as $d):
          $alertaPrazo = '';
          if ($d['status'] !== 'CONCLUIDA' && $d['prazo_entrega'] !== null) {
              if ((int) $d['dias_prazo'] < 0) { $alertaPrazo = '<span class="badge text-bg-danger ms-1">Atrasada ' . abs((int) $d['dias_prazo']) . 'd</span>'; }
              elseif ((int) $d['dias_prazo'] <= DIAS_ALERTA_PRAZO_DEMANDA) { $alertaPrazo = '<span class="badge text-bg-warning ms-1">' . (int) $d['dias_prazo'] . 'd</span>'; }
          } ?>
          <tr>
            <td class="fw-semibold"><?= e($d['codigo']) ?></td>
            <td><?= e(mb_strimwidth($d['descricao'], 0, 70, '…')) ?></td>
            <td class="text-end"><?= e(fmt_num($d['quantidade_tubos_prevista'])) ?></td>
            <td><?= e(fmt_data($d['data_recebimento'])) ?></td>
            <td class="text-nowrap"><?= e(fmt_data($d['prazo_entrega'])) ?><?= $alertaPrazo ?></td>
            <td><?= badge($d['status']) ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modulos/demandas/ver.php', ['id' => $d['id_demanda']])) ?>"><i class="bi bi-eye"></i></a>
              <?php if (pode('demandas.gerenciar')): ?>
                <a class="btn btn-sm btn-outline-primary" href="<?= e(url('modulos/demandas/form.php', ['id' => $d['id_demanda']])) ?>"><i class="bi bi-pencil"></i></a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$demandas): ?><tr><td colspan="7" class="text-center text-muted py-4">Nenhuma demanda encontrada.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?= links_paginacao($pagina, $totalPaginas) ?>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
