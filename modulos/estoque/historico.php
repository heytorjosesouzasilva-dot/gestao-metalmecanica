<?php
/** ESTOQUE - HISTÓRICO DE MOVIMENTAÇÕES */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('estoque.visualizar');

[$ini, $fim] = filtro_periodo();
$consumivel = req_int('consumivel');
$tipo = get_str('tipo', 30);
$where = 'WHERE m.data_movimentacao >= ? AND m.data_movimentacao < DATE_ADD(?, INTERVAL 1 DAY)';
$params = [$ini, $fim];
if ($consumivel) { $where .= ' AND m.id_consumivel = ?'; $params[] = $consumivel; }
if (em_lista($tipo, TIPOS_MOV_ESTOQUE)) { $where .= ' AND m.tipo = ?'; $params[] = $tipo; }

[$movs, $total, $pagina, $totalPaginas] = paginar(
    'm.*, c.nome AS consumivel, u.codigo AS unidade, us.nome AS responsavel, cp.id_apontamento',
    "FROM movimentacoes_estoque m
     JOIN consumiveis c ON c.id_consumivel = m.id_consumivel
     JOIN unidades_medida u ON u.id_unidade = c.id_unidade
     JOIN usuarios us ON us.id_usuario = m.id_responsavel
     LEFT JOIN consumos_producao cp ON cp.id_consumo_producao = m.id_consumo_producao
     $where",
    $params,
    'm.data_movimentacao DESC, m.id_movimentacao_estoque DESC',
    50
);
$listaConsumiveis = array_column(db_all('SELECT id_consumivel, nome FROM consumiveis ORDER BY nome'), 'nome', 'id_consumivel');

$pageTitle = 'Histórico de movimentações de estoque';
require APP_ROOT . '/layout/header.php';
?>
<div class="card">
  <div class="card-body">
    <form class="row g-2 mb-3 filtros" method="get">
      <div class="col-md-2"><label class="form-label">De</label><input type="date" class="form-control" name="inicio" value="<?= e($ini) ?>"></div>
      <div class="col-md-2"><label class="form-label">Até</label><input type="date" class="form-control" name="fim" value="<?= e($fim) ?>"></div>
      <div class="col-md-3"><label class="form-label">Consumível</label><select class="form-select" name="consumivel"><?= opcoes($listaConsumiveis, $consumivel, 'Todos') ?></select></div>
      <div class="col-md-3"><label class="form-label">Tipo</label><select class="form-select" name="tipo"><?= opcoes(opcoes_enum(TIPOS_MOV_ESTOQUE), $tipo, 'Todos') ?></select></div>
      <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-secondary w-100">Filtrar</button></div>
    </form>
    <div class="table-responsive">
      <table class="table table-sm table-hover">
        <thead><tr><th>Data</th><th>Consumível</th><th>Tipo</th><th class="text-end">Quantidade</th><th class="text-end">Custo unit.</th><th>Responsável</th><th>Referência / justificativa</th></tr></thead>
        <tbody>
        <?php foreach ($movs as $m): $saida = in_array($m['tipo'], ['CONSUMO_PRODUCAO', 'AJUSTE_SAIDA'], true); ?>
          <tr>
            <td class="text-nowrap"><?= e(fmt_datahora($m['data_movimentacao'])) ?></td>
            <td><?= e($m['consumivel']) ?></td>
            <td><?= badge($m['tipo']) ?></td>
            <td class="text-end <?= $saida ? 'text-danger' : 'text-success' ?>"><?= $saida ? '-' : '+' ?><?= e(fmt_num($m['quantidade'])) ?> <?= e($m['unidade']) ?></td>
            <td class="text-end"><?= $m['custo_unitario'] !== null ? e(fmt_moeda($m['custo_unitario'])) : '-' ?></td>
            <td><?= e($m['responsavel']) ?></td>
            <td class="small">
              <?php if ($m['id_apontamento']): ?><a href="<?= e(url('modulos/producao/ver.php', ['id' => $m['id_apontamento']])) ?>">Apontamento nº <?= (int) $m['id_apontamento'] ?></a><?php endif; ?>
              <?php if ($m['id_contagem_item']): ?><span class="badge text-bg-light border">Contagem</span><?php endif; ?>
              <?= e($m['documento_referencia']) ?> <?= e($m['justificativa']) ?> <span class="text-muted"><?= e($m['observacoes']) ?></span>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$movs): ?><tr><td colspan="7" class="text-center text-muted py-4">Nenhuma movimentação no período.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?= links_paginacao($pagina, $totalPaginas) ?>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
