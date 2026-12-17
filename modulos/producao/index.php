<?php
/** PRODUÇÃO - saldos por etapa e lista de apontamentos */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao(['producao.visualizar', 'producao.apontar']);

$saldos = saldos_etapas();
[$ini, $fim] = filtro_periodo(date('Y-m-d', strtotime('-30 days')));
$supervisor = req_int('supervisor');
$demanda = get_str('demanda', 20); // '' | 'sem' | id

$where = 'WHERE a.data_producao >= ? AND a.data_producao < DATE_ADD(?, INTERVAL 1 DAY)';
$params = [$ini, $fim];
if ($supervisor) { $where .= ' AND a.id_supervisor = ?'; $params[] = $supervisor; }
if ($demanda === 'sem') { $where .= ' AND a.id_demanda IS NULL'; }
elseif (ctype_digit($demanda)) { $where .= ' AND a.id_demanda = ?'; $params[] = (int) $demanda; }

[$apontamentos, $total, $pagina, $totalPaginas] = paginar(
    "a.*, u.nome AS supervisor, d.codigo AS demanda_codigo,
     (SELECT COALESCE(SUM(m.quantidade_entrada),0) FROM movimentacoes_etapas m JOIN etapas_producao e ON e.id_etapa = m.id_etapa_destino WHERE m.id_apontamento = a.id_apontamento AND e.ordem = 1 AND m.tipo = 'ENTRADA') AS tubos,
     (SELECT COALESCE(SUM(m.quantidade_entrada),0) FROM movimentacoes_etapas m JOIN etapas_producao e ON e.id_etapa = m.id_etapa_destino WHERE m.id_apontamento = a.id_apontamento AND e.ordem = 2 AND m.tipo = 'TRANSFERENCIA') AS secoes,
     (SELECT COALESCE(SUM(m.quantidade_entrada),0) FROM movimentacoes_etapas m JOIN etapas_producao e ON e.id_etapa = m.id_etapa_destino WHERE m.id_apontamento = a.id_apontamento AND e.ordem = 3 AND m.tipo = 'TRANSFERENCIA') AS cortados,
     (SELECT COALESCE(SUM(m.quantidade_entrada),0) FROM movimentacoes_etapas m JOIN etapas_producao e ON e.id_etapa = m.id_etapa_destino WHERE m.id_apontamento = a.id_apontamento AND e.ordem = 4 AND m.tipo = 'TRANSFERENCIA') AS sacados,
     (SELECT COUNT(*) FROM movimentacoes_etapas m WHERE m.id_apontamento = a.id_apontamento AND m.tipo IN ('AJUSTE_ENTRADA','AJUSTE_SAIDA')) AS ajustes,
     (SELECT COUNT(*) FROM consumos_producao c WHERE c.id_apontamento = a.id_apontamento) AS consumos",
    "FROM apontamentos_producao a JOIN usuarios u ON u.id_usuario = a.id_supervisor LEFT JOIN demandas d ON d.id_demanda = a.id_demanda $where",
    $params,
    'a.data_producao DESC, a.id_apontamento DESC'
);
$supervisores = array_column(db_all('SELECT DISTINCT u.id_usuario, u.nome FROM apontamentos_producao a JOIN usuarios u ON u.id_usuario = a.id_supervisor ORDER BY u.nome'), 'nome', 'id_usuario');
$demandas = array_column(db_all("SELECT id_demanda, codigo FROM demandas ORDER BY codigo"), 'codigo', 'id_demanda');

$pageTitle = 'Produção diária';
require APP_ROOT . '/layout/header.php';
?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <h2 class="h6 text-muted text-uppercase mb-0 me-auto align-self-center">Saldo atual em cada etapa</h2>
  <?php if (pode('producao.apontar')): ?>
    <a class="btn btn-primary" href="<?= e(url('modulos/producao/apontar.php')) ?>"><i class="bi bi-plus-lg"></i> Novo apontamento</a>
    <a class="btn btn-outline-secondary" href="<?= e(url('modulos/producao/ajuste.php')) ?>"><i class="bi bi-sliders"></i> Ajuste de saldo</a>
  <?php endif; ?>
</div>
<div class="etapa-fluxo mb-4">
  <?php $i = 0; foreach ($saldos as $s): ?>
    <?php if ($i++ > 0): ?><div class="etapa-seta"><i class="bi bi-arrow-right"></i></div><?php endif; ?>
    <div class="etapa-box">
      <div class="small text-muted"><?= (int) $s['ordem'] ?>. <?= e($s['nome']) ?></div>
      <div class="num"><?= e(fmt_num($s['saldo_calculado_historico'])) ?></div>
      <?php if (abs((float) $s['saldo_calculado_historico'] - (float) $s['saldo_operacional']) > 0.0005): ?>
        <div class="small text-danger" title="O saldo operacional difere do histórico. Verifique com o administrador.">
          <i class="bi bi-exclamation-triangle"></i> operacional: <?= e(fmt_num($s['saldo_operacional'])) ?></div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>

<div class="card">
  <div class="card-header">Apontamentos (<?= $total ?>)</div>
  <div class="card-body">
    <form class="row g-2 mb-3 filtros" method="get">
      <div class="col-md-2"><label class="form-label">De</label><input type="date" class="form-control" name="inicio" value="<?= e($ini) ?>"></div>
      <div class="col-md-2"><label class="form-label">Até</label><input type="date" class="form-control" name="fim" value="<?= e($fim) ?>"></div>
      <div class="col-md-3"><label class="form-label">Supervisor</label><select class="form-select" name="supervisor"><?= opcoes($supervisores, $supervisor, 'Todos') ?></select></div>
      <div class="col-md-3"><label class="form-label">Demanda</label><select class="form-select" name="demanda"><?= opcoes(['sem' => 'Sem vínculo (material misturado)'] + $demandas, $demanda, 'Todas') ?></select></div>
      <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-secondary w-100">Filtrar</button></div>
    </form>
    <div class="table-responsive">
      <table class="table table-hover table-sm">
        <thead><tr><th>#</th><th>Data</th><th>Supervisor</th><th>Demanda</th>
          <th class="text-end">Tubos recebidos</th><th class="text-end">Seções</th><th class="text-end">Cortados</th><th class="text-end">Sacados</th><th class="text-center">Consumos</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($apontamentos as $a): ?>
          <tr>
            <td><?= (int) $a['id_apontamento'] ?></td>
            <td class="text-nowrap"><?= e(fmt_datahora($a['data_producao'])) ?></td>
            <td><?= e($a['supervisor']) ?></td>
            <td><?= $a['demanda_codigo'] ? e($a['demanda_codigo']) : '<span class="text-muted small">sem vínculo</span>' ?>
              <?= $a['ajustes'] ? '<span class="badge text-bg-warning">ajuste</span>' : '' ?></td>
            <td class="text-end"><?= e(fmt_num($a['tubos'])) ?></td>
            <td class="text-end"><?= e(fmt_num($a['secoes'])) ?></td>
            <td class="text-end"><?= e(fmt_num($a['cortados'])) ?></td>
            <td class="text-end"><?= e(fmt_num($a['sacados'])) ?></td>
            <td class="text-center"><?= (int) $a['consumos'] ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modulos/producao/ver.php', ['id' => $a['id_apontamento']])) ?>"><i class="bi bi-eye"></i></a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$apontamentos): ?><tr><td colspan="10" class="text-center text-muted py-4">Nenhum apontamento no período.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?= links_paginacao($pagina, $totalPaginas) ?>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
