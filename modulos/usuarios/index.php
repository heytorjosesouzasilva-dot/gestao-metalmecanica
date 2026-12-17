<?php
/** USUÁRIOS - listagem */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('usuarios.gerenciar');

$busca = get_str('busca', 100);
$perfil = req_int('perfil');
$where = 'WHERE 1=1';
$params = [];
if ($busca !== '') {
    $where .= ' AND (u.nome LIKE ? OR u.login LIKE ? OR u.email LIKE ?)';
    $params = array_merge($params, ["%$busca%", "%$busca%", "%$busca%"]);
}
if ($perfil > 0) {
    $where .= ' AND u.id_perfil = ?';
    $params[] = $perfil;
}
[$usuarios, $total, $pagina, $totalPaginas] = paginar(
    'u.*, p.nome AS perfil_nome',
    "FROM usuarios u JOIN perfis p ON p.id_perfil = u.id_perfil $where",
    $params,
    'u.ativo DESC, u.nome'
);
$perfis = array_column(db_all('SELECT id_perfil, nome FROM perfis ORDER BY id_perfil'), 'nome', 'id_perfil');

$pageTitle = 'Usuários';
require APP_ROOT . '/layout/header.php';
?>
<div class="card">
  <div class="card-header d-flex flex-wrap gap-2 align-items-center">
    <span class="me-auto">Usuários cadastrados (<?= $total ?>)</span>
    <a href="<?= e(url('modulos/usuarios/form.php')) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Novo usuário</a>
  </div>
  <div class="card-body">
    <form class="row g-2 mb-3 filtros" method="get">
      <div class="col-md-6"><input class="form-control" name="busca" value="<?= e($busca) ?>" placeholder="Buscar por nome, login ou e-mail"></div>
      <div class="col-md-4"><select class="form-select" name="perfil"><?= opcoes($perfis, $perfil, 'Todos os perfis') ?></select></div>
      <div class="col-md-2"><button class="btn btn-outline-secondary w-100"><i class="bi bi-search"></i> Filtrar</button></div>
    </form>
    <div class="table-responsive">
      <table class="table table-hover">
        <thead><tr><th>Nome</th><th>Login</th><th>E-mail</th><th>Perfil</th><th>Situação</th><th>Último acesso</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($usuarios as $u): ?>
          <tr>
            <td><?= e($u['nome']) ?></td>
            <td><?= e($u['login']) ?></td>
            <td><?= e($u['email']) ?></td>
            <td><?= e($u['perfil_nome']) ?></td>
            <td><?= $u['ativo'] ? '<span class="badge text-bg-success">Ativo</span>' : '<span class="badge text-bg-secondary">Inativo</span>' ?></td>
            <td><?= e(fmt_datahora($u['ultimo_acesso'])) ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('modulos/usuarios/form.php', ['id' => $u['id_usuario']])) ?>"><i class="bi bi-pencil"></i> Editar</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$usuarios): ?><tr><td colspan="7" class="text-center text-muted py-4">Nenhum usuário encontrado.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?= links_paginacao($pagina, $totalPaginas) ?>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
