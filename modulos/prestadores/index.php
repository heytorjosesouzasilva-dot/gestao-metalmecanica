<?php
/** PRESTADORES - listagem (inclui laboratórios de calibração) */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao(['prestadores.gerenciar', 'despesas.visualizar']);

$busca = get_str('busca', 100);
$where = 'WHERE 1=1';
$params = [];
if ($busca !== '') { $where .= ' AND (p.nome LIKE ? OR p.documento LIKE ? OR p.email LIKE ?)'; array_push($params, "%$busca%", "%$busca%", "%$busca%"); }
[$prestadores, $total, $pagina, $totalPaginas] = paginar(
    'p.*, (SELECT COALESCE(SUM(d.valor),0) FROM despesas d WHERE d.id_prestador = p.id_prestador) AS total_despesas,
     (SELECT COUNT(*) FROM calibracoes c WHERE c.id_laboratorio = p.id_prestador) AS calibracoes',
    "FROM prestadores p $where",
    $params,
    'p.ativo DESC, p.nome'
);
$verValores = pode('despesas.visualizar');

$pageTitle = 'Prestadores';
require APP_ROOT . '/layout/header.php';
?>
<div class="card">
  <div class="card-header d-flex align-items-center"><span class="me-auto">Prestadores de serviço (<?= $total ?>)</span>
    <?php if (pode('prestadores.gerenciar')): ?><a class="btn btn-primary btn-sm" href="<?= e(url('modulos/prestadores/form.php')) ?>"><i class="bi bi-plus-lg"></i> Novo prestador</a><?php endif; ?></div>
  <div class="card-body">
    <form class="row g-2 mb-3 filtros" method="get">
      <div class="col-md-10"><input class="form-control" name="busca" value="<?= e($busca) ?>" placeholder="Nome, documento ou e-mail"></div>
      <div class="col-md-2"><button class="btn btn-outline-secondary w-100"><i class="bi bi-search"></i> Buscar</button></div>
    </form>
    <div class="table-responsive"><table class="table table-hover">
      <thead><tr><th>Nome</th><th>Documento</th><th>Telefone</th><th>E-mail</th><?php if ($verValores): ?><th class="text-end">Total de despesas</th><?php endif; ?><th class="text-center">Calibrações</th><th>Situação</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($prestadores as $p): ?>
        <tr>
          <td class="fw-semibold"><?= e($p['nome']) ?></td><td><?= e($p['documento'] ?? '-') ?></td><td><?= e($p['telefone'] ?? '-') ?></td><td><?= e($p['email'] ?? '-') ?></td>
          <?php if ($verValores): ?><td class="text-end"><a href="<?= e(url('modulos/despesas/index.php', ['prestador' => $p['id_prestador'], 'inicio' => '2000-01-01'])) ?>"><?= e(fmt_moeda($p['total_despesas'])) ?></a></td><?php endif; ?>
          <td class="text-center"><?= (int) $p['calibracoes'] ?></td>
          <td><?= $p['ativo'] ? '<span class="badge text-bg-success">Ativo</span>' : '<span class="badge text-bg-secondary">Inativo</span>' ?></td>
          <td class="text-end"><?php if (pode('prestadores.gerenciar')): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('modulos/prestadores/form.php', ['id' => $p['id_prestador']])) ?>"><i class="bi bi-pencil"></i></a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$prestadores): ?><tr><td colspan="8" class="text-center text-muted py-4">Nenhum prestador cadastrado.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <?= links_paginacao($pagina, $totalPaginas) ?>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
