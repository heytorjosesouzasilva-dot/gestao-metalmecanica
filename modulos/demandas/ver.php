<?php
/** DEMANDAS - detalhes, alteração de status, produção e despesas vinculadas */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('demandas.visualizar');

$id = req_int('id');
$d = db_one('SELECT d.*, u.nome AS criado_por_nome FROM demandas d LEFT JOIN usuarios u ON u.id_usuario = d.criado_por WHERE d.id_demanda = ?', [$id]);
if (!$d) {
    flash('danger', 'Demanda não encontrada.');
    redirect('modulos/demandas/index.php');
}

// Alteração rápida de status (somente quem gerencia demandas).
if (is_post()) {
    exigir_permissao('demandas.gerenciar');
    exigir_post_valido();
    $novo = post_str('status', 20);
    if (!em_lista($novo, STATUS_DEMANDA)) {
        flash('danger', 'Situação inválida.');
    } elseif ($novo !== $d['status']) {
        db_exec('UPDATE demandas SET status = ? WHERE id_demanda = ?', [$novo, $id]);
        auditar('ALTERAR_STATUS', 'demandas', (string) $id, ['status' => $d['status']], ['status' => $novo]);
        flash('success', 'Situação alterada para ' . rotulo($novo) . '.');
    }
    redirect('modulos/demandas/ver.php?id=' . $id);
}

// Produção vinculada (somente quantidades que ENTRARAM em cada etapa).
$producao = db_all(
    'SELECT e.nome, e.ordem, SUM(m.quantidade_entrada) AS qtd
       FROM apontamentos_producao a
       JOIN movimentacoes_etapas m ON m.id_apontamento = a.id_apontamento
       JOIN etapas_producao e ON e.id_etapa = m.id_etapa_destino
      WHERE a.id_demanda = ? AND m.tipo IN (\'ENTRADA\', \'TRANSFERENCIA\')
      GROUP BY e.id_etapa, e.nome, e.ordem ORDER BY e.ordem',
    [$id]
);
$apontamentos = db_all(
    'SELECT a.id_apontamento, a.data_producao, u.nome AS supervisor, a.observacoes
       FROM apontamentos_producao a JOIN usuarios u ON u.id_usuario = a.id_supervisor
      WHERE a.id_demanda = ? ORDER BY a.data_producao DESC LIMIT 50',
    [$id]
);
$verCustos = pode('despesas.visualizar');
$despesas = $verCustos ? db_all(
    'SELECT d.*, p.nome AS prestador FROM despesas d LEFT JOIN prestadores p ON p.id_prestador = d.id_prestador WHERE d.id_demanda = ? ORDER BY d.data_despesa DESC',
    [$id]
) : [];
$custoConsumo = $verCustos ? (float) db_value(
    "SELECT COALESCE(SUM(me.quantidade * me.custo_unitario), 0)
       FROM movimentacoes_estoque me
       JOIN consumos_producao cp ON cp.id_consumo_producao = me.id_consumo_producao
       JOIN apontamentos_producao a ON a.id_apontamento = cp.id_apontamento
      WHERE a.id_demanda = ? AND me.tipo = 'CONSUMO_PRODUCAO'",
    [$id]
) : 0;

$pageTitle = 'Demanda ' . $d['codigo'];
require APP_ROOT . '/layout/header.php';
?>
<div class="row g-4">
  <div class="col-lg-8">
    <div class="card mb-4">
      <div class="card-header d-flex align-items-center">
        <span class="me-auto"><i class="bi bi-clipboard-check me-1"></i> <?= e($d['codigo']) ?> <?= badge($d['status']) ?></span>
        <?php if (pode('demandas.gerenciar')): ?>
          <a class="btn btn-sm btn-outline-primary" href="<?= e(url('modulos/demandas/form.php', ['id' => $id])) ?>"><i class="bi bi-pencil"></i> Editar</a>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <p style="white-space:pre-line"><?= e($d['descricao']) ?></p>
        <dl class="row mb-0">
          <dt class="col-sm-4">Quantidade prevista (tubos)</dt><dd class="col-sm-8"><?= e(fmt_num($d['quantidade_tubos_prevista'])) ?></dd>
          <dt class="col-sm-4">Recebimento</dt><dd class="col-sm-8"><?= e(fmt_data($d['data_recebimento'])) ?></dd>
          <dt class="col-sm-4">Prazo de entrega</dt><dd class="col-sm-8"><?= e(fmt_data($d['prazo_entrega'])) ?></dd>
          <dt class="col-sm-4">Cadastrada por</dt><dd class="col-sm-8"><?= e($d['criado_por_nome'] ?? '-') ?> em <?= e(fmt_datahora($d['criado_em'])) ?></dd>
          <?php if ($d['observacoes']): ?><dt class="col-sm-4">Observações</dt><dd class="col-sm-8" style="white-space:pre-line"><?= e($d['observacoes']) ?></dd><?php endif; ?>
        </dl>
      </div>
    </div>

    <div class="card mb-4">
      <div class="card-header">Apontamentos vinculados</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>#</th><th>Data</th><th>Supervisor</th><th>Observações</th></tr></thead>
          <tbody>
          <?php foreach ($apontamentos as $a): ?>
            <tr>
              <td><a href="<?= e(url('modulos/producao/ver.php', ['id' => $a['id_apontamento']])) ?>"><?= (int) $a['id_apontamento'] ?></a></td>
              <td><?= e(fmt_datahora($a['data_producao'])) ?></td><td><?= e($a['supervisor']) ?></td><td><?= e($a['observacoes']) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$apontamentos): ?><tr><td colspan="4" class="text-muted text-center py-3">Nenhum apontamento vinculado a esta demanda.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
      <div class="card-footer small text-muted bg-white">Produção registrada sem vínculo (material misturado) não aparece aqui.</div>
    </div>

    <?php if ($verCustos): ?>
    <div class="card">
      <div class="card-header">Despesas vinculadas</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead><tr><th>Data</th><th>Descrição</th><th>Prestador</th><th class="text-end">Valor</th></tr></thead>
          <tbody>
          <?php $totalDesp = 0; foreach ($despesas as $x): $totalDesp += (float) $x['valor']; ?>
            <tr><td><?= e(fmt_data($x['data_despesa'])) ?></td><td><?= e($x['descricao']) ?></td><td><?= e($x['prestador'] ?? '-') ?></td><td class="text-end"><?= e(fmt_moeda($x['valor'])) ?></td></tr>
          <?php endforeach; ?>
          <?php if (!$despesas): ?><tr><td colspan="4" class="text-muted text-center py-3">Nenhuma despesa vinculada.</td></tr><?php endif; ?>
          </tbody>
          <tfoot>
            <tr><th colspan="3">Total de despesas</th><th class="text-end"><?= e(fmt_moeda($totalDesp)) ?></th></tr>
            <tr><th colspan="3">Consumíveis usados em apontamentos desta demanda</th><th class="text-end"><?= e(fmt_moeda($custoConsumo)) ?></th></tr>
          </tfoot>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <div class="col-lg-4">
    <?php if (pode('demandas.gerenciar')): ?>
    <div class="card mb-4">
      <div class="card-header">Alterar situação</div>
      <div class="card-body">
        <form method="post" class="d-flex gap-2">
          <?= csrf_campo() ?>
          <select class="form-select" name="status"><?= opcoes(opcoes_enum(STATUS_DEMANDA), $d['status']) ?></select>
          <button class="btn btn-primary" type="submit">Salvar</button>
        </form>
      </div>
    </div>
    <?php endif; ?>
    <div class="card">
      <div class="card-header">Produção vinculada por etapa</div>
      <ul class="list-group list-group-flush">
        <?php foreach ($producao as $p): ?>
          <li class="list-group-item d-flex justify-content-between"><span><?= e($p['nome']) ?></span><strong><?= e(fmt_num($p['qtd'])) ?></strong></li>
        <?php endforeach; ?>
        <?php if (!$producao): ?><li class="list-group-item text-muted">Sem produção vinculada.</li><?php endif; ?>
      </ul>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
