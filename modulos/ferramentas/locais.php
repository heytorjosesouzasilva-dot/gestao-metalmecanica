<?php
/** LOCAIS - cadastro simples usado por ferramentas e instrumentos */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao(['ferramentas.gerenciar', 'metrologia.gerenciar', 'permissoes.gerenciar']);

$editar = req_int('editar');
$registro = $editar ? db_one('SELECT * FROM locais WHERE id_local = ?', [$editar]) : null;
$dados = $registro ?: ['nome' => '', 'descricao' => '', 'ativo' => 1];
$erros = [];

if (is_post()) {
    exigir_post_valido();
    $idPost = req_int('id_local', 'POST');
    $dados = ['nome' => post_str('nome', 100), 'descricao' => post_str('descricao', 255), 'ativo' => isset($_POST['ativo']) ? 1 : 0];
    if ($dados['nome'] === '') { $erros[] = 'Informe o nome do local.'; }
    if (db_value('SELECT COUNT(*) FROM locais WHERE nome = ? AND id_local <> ?', [$dados['nome'], $idPost])) { $erros[] = 'Já existe um local com esse nome.'; }
    if (!$erros) {
        try {
            if ($idPost) {
                db_exec('UPDATE locais SET nome = ?, descricao = ?, ativo = ? WHERE id_local = ?', [$dados['nome'], $dados['descricao'] ?: null, $dados['ativo'], $idPost]);
                auditar('ALTERAR', 'locais', (string) $idPost, null, $dados);
            } else {
                db_exec('INSERT INTO locais (nome, descricao, ativo) VALUES (?, ?, ?)', [$dados['nome'], $dados['descricao'] ?: null, $dados['ativo']]);
                auditar('INCLUIR', 'locais', (string) db()->lastInsertId(), null, $dados);
            }
            flash('success', 'Local salvo.');
            redirect('modulos/ferramentas/locais.php');
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
    $editar = $idPost;
}
$locais = db_all('SELECT l.*, (SELECT COUNT(*) FROM ferramentas f WHERE f.id_local = l.id_local) AS ferramentas,
                         (SELECT COUNT(*) FROM instrumentos_metrologia i WHERE i.id_local = l.id_local) AS instrumentos
                    FROM locais l ORDER BY l.ativo DESC, l.nome');

$pageTitle = 'Locais';
require APP_ROOT . '/layout/header.php';
?>
<div class="row g-4">
  <div class="col-lg-4">
    <div class="card"><div class="card-header"><?= $editar ? 'Editar local' : 'Novo local' ?></div>
      <div class="card-body">
        <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
        <form method="post">
          <?= csrf_campo() ?><input type="hidden" name="id_local" value="<?= (int) $editar ?>">
          <div class="mb-2"><label class="form-label required">Nome</label><input class="form-control" name="nome" value="<?= e($dados['nome']) ?>" maxlength="100" required></div>
          <div class="mb-2"><label class="form-label">Descrição</label><input class="form-control" name="descricao" value="<?= e($dados['descricao']) ?>" maxlength="255"></div>
          <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" id="ativo" name="ativo" <?= $dados['ativo'] ? 'checked' : '' ?>><label class="form-check-label" for="ativo">Ativo</label></div>
          <button class="btn btn-primary" type="submit">Salvar</button>
          <?php if ($editar): ?><a class="btn btn-outline-secondary" href="<?= e(url('modulos/ferramentas/locais.php')) ?>">Novo</a><?php endif; ?>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="card"><div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead><tr><th>Local</th><th>Descrição</th><th class="text-center">Ferramentas</th><th class="text-center">Instrumentos</th><th>Situação</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($locais as $l): ?>
          <tr><td class="fw-semibold"><?= e($l['nome']) ?></td><td><?= e($l['descricao']) ?></td>
            <td class="text-center"><?= (int) $l['ferramentas'] ?></td><td class="text-center"><?= (int) $l['instrumentos'] ?></td>
            <td><?= $l['ativo'] ? '<span class="badge text-bg-success">Ativo</span>' : '<span class="badge text-bg-secondary">Inativo</span>' ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="?editar=<?= (int) $l['id_local'] ?>"><i class="bi bi-pencil"></i></a></td></tr>
        <?php endforeach; ?>
        <?php if (!$locais): ?><tr><td colspan="6" class="text-center text-muted py-4">Nenhum local cadastrado.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div></div>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
