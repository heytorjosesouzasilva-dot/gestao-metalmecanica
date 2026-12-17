<?php
/** AUDITORIA - consulta da trilha de operações */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('auditoria.visualizar');

[$ini, $fim] = filtro_periodo(date('Y-m-d', strtotime('-7 days')));
$usuario = req_int('usuario');
$operacao = get_str('operacao', 40);
$where = 'WHERE a.data_hora >= ? AND a.data_hora < DATE_ADD(?, INTERVAL 1 DAY)';
$params = [$ini, $fim];
if ($usuario) { $where .= ' AND a.id_usuario = ?'; $params[] = $usuario; }
if ($operacao !== '') { $where .= ' AND a.tipo_operacao = ?'; $params[] = $operacao; }

[$linhas, $total, $pagina, $totalPaginas] = paginar(
    'a.*, u.nome AS usuario',
    "FROM auditoria a LEFT JOIN usuarios u ON u.id_usuario = a.id_usuario $where",
    $params,
    'a.id_auditoria DESC',
    50
);
$usuarios = array_column(db_all('SELECT id_usuario, nome FROM usuarios ORDER BY nome'), 'nome', 'id_usuario');
$operacoes = array_column(db_all('SELECT DISTINCT tipo_operacao FROM auditoria ORDER BY tipo_operacao'), 'tipo_operacao', 'tipo_operacao');

$pageTitle = 'Auditoria';
require APP_ROOT . '/layout/header.php';
?>
<div class="card">
  <div class="card-body">
    <form class="row g-2 mb-3 filtros" method="get">
      <div class="col-md-2"><label class="form-label">De</label><input type="date" class="form-control" name="inicio" value="<?= e($ini) ?>"></div>
      <div class="col-md-2"><label class="form-label">Até</label><input type="date" class="form-control" name="fim" value="<?= e($fim) ?>"></div>
      <div class="col-md-3"><label class="form-label">Usuário</label><select class="form-select" name="usuario"><?= opcoes($usuarios, $usuario, 'Todos') ?></select></div>
      <div class="col-md-3"><label class="form-label">Operação</label><select class="form-select" name="operacao"><?= opcoes($operacoes, $operacao, 'Todas') ?></select></div>
      <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-secondary w-100">Filtrar</button></div>
    </form>
    <div class="table-responsive">
      <table class="table table-sm table-hover">
        <thead><tr><th>Data/hora</th><th>Usuário</th><th>Operação</th><th>Tabela</th><th>Registro</th><th>IP</th><th>Detalhes</th></tr></thead>
        <tbody>
        <?php foreach ($linhas as $l): ?>
          <tr>
            <td class="text-nowrap"><?= e(fmt_datahora($l['data_hora'])) ?></td>
            <td><?= e($l['usuario'] ?? '-') ?></td>
            <td><span class="badge text-bg-light border"><?= e($l['tipo_operacao']) ?></span></td>
            <td><?= e($l['nome_tabela']) ?></td>
            <td><?= e($l['id_registro']) ?></td>
            <td><?= e($l['endereco_ip']) ?></td>
            <td class="small">
              <?= e($l['observacoes']) ?>
              <?php if ($l['dados_anteriores'] || $l['dados_novos']): ?>
                <details><summary class="text-primary">ver dados</summary>
                  <?php if ($l['dados_anteriores']): ?><div><strong>Antes:</strong> <code class="text-break"><?= e($l['dados_anteriores']) ?></code></div><?php endif; ?>
                  <?php if ($l['dados_novos']): ?><div><strong>Depois:</strong> <code class="text-break"><?= e($l['dados_novos']) ?></code></div><?php endif; ?>
                </details>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$linhas): ?><tr><td colspan="7" class="text-center text-muted py-4">Nenhum registro no período.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?= links_paginacao($pagina, $totalPaginas) ?>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
