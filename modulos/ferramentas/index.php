<?php
/** FERRAMENTAS - consulta com quantidade, localização, responsáveis e estado */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('ferramentas.visualizar');

$busca = get_str('busca', 100);
$estado = get_str('estado', 20);
$where = 'WHERE v.ativo = 1';
$params = [];
if ($busca !== '') { $where .= ' AND (v.nome LIKE ? OR v.codigo LIKE ?)'; $params[] = "%$busca%"; $params[] = "%$busca%"; }
if (em_lista($estado, ESTADOS_CONSERVACAO)) { $where .= ' AND v.estado_conservacao = ?'; $params[] = $estado; }
if (get_str('inativas', 1) === '1') { $where = str_replace('v.ativo = 1', 'v.ativo = 0', $where); }

$ferramentas = db_all("SELECT v.* FROM vw_saldo_ferramentas v $where ORDER BY v.nome", $params);
$posse = [];
foreach (db_all('SELECT * FROM vw_ferramentas_por_responsavel ORDER BY responsavel') as $r) {
    $posse[$r['id_ferramenta']][] = $r;
}

$pageTitle = 'Ferramentas';
require APP_ROOT . '/layout/header.php';
?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <?php if (pode('ferramentas.gerenciar')): ?>
    <a class="btn btn-primary" href="<?= e(url('modulos/ferramentas/form.php')) ?>"><i class="bi bi-plus-lg"></i> Nova ferramenta</a>
    <a class="btn btn-outline-secondary" href="<?= e(url('modulos/ferramentas/locais.php')) ?>"><i class="bi bi-geo-alt"></i> Locais</a>
  <?php endif; ?>
  <?php if (pode('ferramentas.movimentar')): ?>
    <a class="btn btn-warning" href="<?= e(url('modulos/ferramentas/movimentar.php', ['tipo' => 'RETIRADA'])) ?>"><i class="bi bi-box-arrow-up-right"></i> Retirada</a>
    <a class="btn btn-success" href="<?= e(url('modulos/ferramentas/movimentar.php', ['tipo' => 'DEVOLUCAO'])) ?>"><i class="bi bi-box-arrow-in-down-left"></i> Devolução</a>
  <?php endif; ?>
  <a class="btn btn-outline-secondary" href="<?= e(url('modulos/ferramentas/historico.php')) ?>"><i class="bi bi-clock-history"></i> Histórico</a>
</div>
<div class="card">
  <div class="card-body">
    <form class="row g-2 mb-3 filtros" method="get">
      <div class="col-md-5"><input class="form-control" name="busca" value="<?= e($busca) ?>" placeholder="Buscar por nome ou código"></div>
      <div class="col-md-3"><select class="form-select" name="estado"><?= opcoes(opcoes_enum(ESTADOS_CONSERVACAO), $estado, 'Todos os estados') ?></select></div>
      <div class="col-md-2"><div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="inativas" value="1" id="inat" <?= get_str('inativas', 1) === '1' ? 'checked' : '' ?>><label class="form-check-label" for="inat">Inativas</label></div></div>
      <div class="col-md-2"><button class="btn btn-outline-secondary w-100"><i class="bi bi-search"></i> Filtrar</button></div>
    </form>
    <div class="table-responsive">
      <table class="table table-hover">
        <thead><tr><th>Código</th><th>Ferramenta</th><th>Localização</th><th class="text-center">Total</th><th class="text-center">Disponível</th><th class="text-center">Em posse</th><th>Responsáveis</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($ferramentas as $f): ?>
          <tr>
            <td><?= e($f['codigo']) ?></td>
            <td class="fw-semibold"><?= e($f['nome']) ?></td>
            <td><?= e($f['localizacao'] ?? '-') ?></td>
            <td class="text-center"><?= (int) $f['quantidade_total'] ?></td>
            <td class="text-center"><span class="badge <?= (int) $f['quantidade_disponivel'] > 0 ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= (int) $f['quantidade_disponivel'] ?></span></td>
            <td class="text-center"><?= (int) $f['quantidade_em_posse'] ?></td>
            <td class="small"><?php foreach ($posse[$f['id_ferramenta']] ?? [] as $p): ?><div><?= e($p['responsavel']) ?>: <strong><?= (int) $p['quantidade_em_posse'] ?></strong></div><?php endforeach; ?><?= empty($posse[$f['id_ferramenta']]) ? '-' : '' ?></td>
            <td><?= badge($f['estado_conservacao']) ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-secondary" title="Histórico" href="<?= e(url('modulos/ferramentas/historico.php', ['ferramenta' => $f['id_ferramenta']])) ?>"><i class="bi bi-clock-history"></i></a>
              <?php if (pode('ferramentas.gerenciar')): ?><a class="btn btn-sm btn-outline-primary" title="Editar" href="<?= e(url('modulos/ferramentas/form.php', ['id' => $f['id_ferramenta']])) ?>"><i class="bi bi-pencil"></i></a><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$ferramentas): ?><tr><td colspan="9" class="text-center text-muted py-4">Nenhuma ferramenta encontrada.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
