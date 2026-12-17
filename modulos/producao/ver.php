<?php
/** PRODUÇÃO - detalhes de um apontamento (somente leitura: o histórico é imutável) */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao(['producao.visualizar', 'producao.apontar']);

$id = req_int('id');
$a = db_one(
    'SELECT a.*, u.nome AS supervisor, d.codigo AS demanda_codigo, d.descricao AS demanda_desc
       FROM apontamentos_producao a
       JOIN usuarios u ON u.id_usuario = a.id_supervisor
       LEFT JOIN demandas d ON d.id_demanda = a.id_demanda
      WHERE a.id_apontamento = ?',
    [$id]
);
if (!$a) {
    flash('danger', 'Apontamento não encontrado.');
    redirect('modulos/producao/index.php');
}
$movs = db_all(
    'SELECT m.*, eo.nome AS origem, ed.nome AS destino
       FROM movimentacoes_etapas m
       LEFT JOIN etapas_producao eo ON eo.id_etapa = m.id_etapa_origem
       LEFT JOIN etapas_producao ed ON ed.id_etapa = m.id_etapa_destino
      WHERE m.id_apontamento = ? ORDER BY m.id_movimentacao_etapa',
    [$id]
);
$verCusto = pode('despesas.visualizar');
$consumos = db_all(
    "SELECT cp.*, c.nome, u.codigo AS unidade, me.id_movimentacao_estoque, me.custo_unitario
       FROM consumos_producao cp
       JOIN consumiveis c ON c.id_consumivel = cp.id_consumivel
       JOIN unidades_medida u ON u.id_unidade = c.id_unidade
       LEFT JOIN movimentacoes_estoque me ON me.id_consumo_producao = cp.id_consumo_producao
      WHERE cp.id_apontamento = ? ORDER BY c.nome",
    [$id]
);

$pageTitle = 'Apontamento nº ' . $id;
require APP_ROOT . '/layout/header.php';
?>
<div class="row g-4">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header">Dados do apontamento</div>
      <div class="card-body">
        <dl class="mb-0">
          <dt>Data</dt><dd><?= e(fmt_datahora($a['data_producao'])) ?></dd>
          <dt>Supervisor responsável</dt><dd><?= e($a['supervisor']) ?></dd>
          <dt>Demanda</dt><dd><?= $a['demanda_codigo']
              ? '<a href="' . e(url('modulos/demandas/ver.php', ['id' => $a['id_demanda']])) . '">' . e($a['demanda_codigo']) . '</a>'
              : '<span class="text-muted">Sem vínculo (material misturado)</span>' ?></dd>
          <dt>Observações</dt><dd style="white-space:pre-line"><?= e($a['observacoes'] ?: '-') ?></dd>
          <dt>Registrado em</dt><dd><?= e(fmt_datahora($a['criado_em'])) ?></dd>
        </dl>
      </div>
      <div class="card-footer bg-white small text-muted"><i class="bi bi-lock"></i> Movimentações não podem ser alteradas. Para corrigir, registre um ajuste justificado.</div>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="card mb-4">
      <div class="card-header">Movimentações entre etapas</div>
      <div class="table-responsive">
        <table class="table mb-0">
          <thead><tr><th>Tipo</th><th>Origem</th><th class="text-end">Qtd. saída</th><th>Destino</th><th class="text-end">Qtd. entrada</th><th>Justificativa</th></tr></thead>
          <tbody>
          <?php foreach ($movs as $m): ?>
            <tr>
              <td><?= badge($m['tipo']) ?></td>
              <td><?= e($m['origem'] ?? '-') ?></td>
              <td class="text-end"><?= $m['id_etapa_origem'] ? e(fmt_num($m['quantidade_saida'])) : '-' ?></td>
              <td><?= e($m['destino'] ?? '-') ?></td>
              <td class="text-end"><?= $m['id_etapa_destino'] ? e(fmt_num($m['quantidade_entrada'])) : '-' ?></td>
              <td class="small"><?= e($m['justificativa'] ?? '') ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$movs): ?><tr><td colspan="6" class="text-muted text-center py-3">Nenhuma movimentação de etapas neste apontamento.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <div class="card">
      <div class="card-header">Consumíveis utilizados</div>
      <div class="table-responsive">
        <table class="table mb-0">
          <thead><tr><th>Consumível</th><th class="text-end">Quantidade</th><th>Observação</th><th>Baixa no estoque</th><?php if ($verCusto): ?><th class="text-end">Custo</th><?php endif; ?></tr></thead>
          <tbody>
          <?php $totalCusto = 0; foreach ($consumos as $c): $custo = (float) $c['quantidade'] * (float) $c['custo_unitario']; $totalCusto += $custo; ?>
            <tr>
              <td><?= e($c['nome']) ?></td>
              <td class="text-end"><?= e(fmt_num($c['quantidade'])) ?> <?= e($c['unidade']) ?></td>
              <td><?= e($c['observacoes']) ?></td>
              <td><?= $c['id_movimentacao_estoque'] ? '<span class="badge text-bg-success">Mov. nº ' . (int) $c['id_movimentacao_estoque'] . '</span>' : '<span class="badge text-bg-danger">Sem baixa</span>' ?></td>
              <?php if ($verCusto): ?><td class="text-end"><?= e(fmt_moeda($custo)) ?></td><?php endif; ?>
            </tr>
          <?php endforeach; ?>
          <?php if (!$consumos): ?><tr><td colspan="5" class="text-muted text-center py-3">Nenhum consumível registrado.</td></tr><?php endif; ?>
          </tbody>
          <?php if ($verCusto && $consumos): ?><tfoot><tr><th colspan="4">Total</th><th class="text-end"><?= e(fmt_moeda($totalCusto)) ?></th></tr></tfoot><?php endif; ?>
        </table>
      </div>
    </div>
  </div>
</div>
<a class="btn btn-outline-secondary mt-4" href="<?= e(url('modulos/producao/index.php')) ?>"><i class="bi bi-arrow-left"></i> Voltar</a>
<?php require APP_ROOT . '/layout/footer.php'; ?>
