<?php
/** USUÁRIOS - cadastro e edição */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
$eu = exigir_permissao('usuarios.gerenciar');

$id = req_int('id');
$registro = $id ? db_one('SELECT * FROM usuarios WHERE id_usuario = ?', [$id]) : null;
if ($id && !$registro) {
    flash('danger', 'Usuário não encontrado.');
    redirect('modulos/usuarios/index.php');
}
$perfis = array_column(db_all('SELECT id_perfil, nome FROM perfis WHERE ativo = 1 ORDER BY id_perfil'), 'nome', 'id_perfil');
$idPerfilAdmin = (int) db_value("SELECT id_perfil FROM perfis WHERE codigo = 'ADMINISTRADOR'");

$dados = $registro ?: ['nome' => '', 'login' => '', 'email' => '', 'id_perfil' => '', 'ativo' => 1];
$erros = [];

if (is_post()) {
    exigir_post_valido();
    $dados = [
        'nome'      => post_str('nome', 150),
        'login'     => post_str('login', 80),
        'email'     => post_str('email', 190),
        'id_perfil' => req_int('id_perfil', 'POST'),
        'ativo'     => isset($_POST['ativo']) ? 1 : 0,
    ];
    $senha = (string) ($_POST['senha'] ?? '');
    $conf  = (string) ($_POST['senha_confirmacao'] ?? '');

    if ($dados['nome'] === '') { $erros[] = 'Informe o nome.'; }
    if (!preg_match('/^[a-zA-Z0-9._-]{3,80}$/', $dados['login'])) { $erros[] = 'Login inválido (3 a 80 caracteres: letras, números, ponto, hífen, sublinhado).'; }
    if (!filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) { $erros[] = 'E-mail inválido.'; }
    if (!isset($perfis[$dados['id_perfil']])) { $erros[] = 'Selecione um perfil válido.'; }
    if (!$id || $senha !== '') {
        if (mb_strlen($senha) < 8) { $erros[] = 'A senha deve ter pelo menos 8 caracteres.'; }
        if ($senha !== $conf) { $erros[] = 'A confirmação de senha não confere.'; }
    }
    if (db_value('SELECT COUNT(*) FROM usuarios WHERE login = ? AND id_usuario <> ?', [$dados['login'], $id])) { $erros[] = 'Este login já está em uso.'; }
    if (db_value('SELECT COUNT(*) FROM usuarios WHERE email = ? AND id_usuario <> ?', [$dados['email'], $id])) { $erros[] = 'Este e-mail já está em uso.'; }

    // Proteções para não bloquear o próprio acesso ou ficar sem administrador.
    if ($id === (int) $eu['id_usuario']) {
        if (!$dados['ativo']) { $erros[] = 'Você não pode desativar o seu próprio usuário.'; }
        if ((int) $dados['id_perfil'] !== (int) $registro['id_perfil']) { $erros[] = 'Você não pode alterar o seu próprio perfil.'; }
    }
    if ($id && (int) $registro['id_perfil'] === $idPerfilAdmin && (int) $registro['ativo'] === 1
        && ((int) $dados['id_perfil'] !== $idPerfilAdmin || !$dados['ativo'])) {
        $outrosAdmins = (int) db_value('SELECT COUNT(*) FROM usuarios WHERE id_perfil = ? AND ativo = 1 AND id_usuario <> ?', [$idPerfilAdmin, $id]);
        if ($outrosAdmins === 0) { $erros[] = 'É necessário manter pelo menos um administrador ativo.'; }
    }

    if (!$erros) {
        try {
            if ($id) {
                $sql = 'UPDATE usuarios SET nome = ?, login = ?, email = ?, id_perfil = ?, ativo = ?';
                $p = [$dados['nome'], $dados['login'], $dados['email'], $dados['id_perfil'], $dados['ativo']];
                if ($senha !== '') {
                    $sql .= ', senha_hash = ?';
                    $p[] = password_hash($senha, PASSWORD_DEFAULT);
                }
                $p[] = $id;
                db_exec($sql . ' WHERE id_usuario = ?', $p);
                unset($registro['senha_hash']);
                auditar('ALTERAR', 'usuarios', (string) $id, $registro, $dados + ['senha_alterada' => $senha !== '']);
                flash('success', 'Usuário atualizado.');
            } else {
                db_exec(
                    'INSERT INTO usuarios (id_perfil, nome, login, email, senha_hash, ativo) VALUES (?, ?, ?, ?, ?, ?)',
                    [$dados['id_perfil'], $dados['nome'], $dados['login'], $dados['email'], password_hash($senha, PASSWORD_DEFAULT), $dados['ativo']]
                );
                $novoId = db()->lastInsertId();
                auditar('INCLUIR', 'usuarios', (string) $novoId, null, $dados);
                flash('success', 'Usuário cadastrado.');
            }
            redirect('modulos/usuarios/index.php');
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$pageTitle = $id ? 'Editar usuário' : 'Novo usuário';
require APP_ROOT . '/layout/header.php';
?>
<div class="card" style="max-width:820px">
  <div class="card-header"><?= e($pageTitle) ?></div>
  <div class="card-body">
    <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" novalidate>
      <?= csrf_campo() ?>
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label required">Nome</label>
          <input class="form-control" name="nome" value="<?= e($dados['nome']) ?>" maxlength="150" required></div>
        <div class="col-md-6"><label class="form-label required">Perfil</label>
          <select class="form-select" name="id_perfil" required><?= opcoes($perfis, $dados['id_perfil'], 'Selecione...') ?></select></div>
        <div class="col-md-6"><label class="form-label required">Login</label>
          <input class="form-control" name="login" value="<?= e($dados['login']) ?>" maxlength="80" required></div>
        <div class="col-md-6"><label class="form-label required">E-mail</label>
          <input type="email" class="form-control" name="email" value="<?= e($dados['email']) ?>" maxlength="190" required></div>
        <div class="col-md-6"><label class="form-label <?= $id ? '' : 'required' ?>">Senha <?= $id ? '<small class="text-muted">(deixe em branco para manter)</small>' : '' ?></label>
          <input type="password" class="form-control" name="senha" autocomplete="new-password"></div>
        <div class="col-md-6"><label class="form-label">Confirmar senha</label>
          <input type="password" class="form-control" name="senha_confirmacao" autocomplete="new-password"></div>
        <div class="col-12"><div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" name="ativo" id="ativo" <?= $dados['ativo'] ? 'checked' : '' ?>>
          <label class="form-check-label" for="ativo">Usuário ativo (pode acessar o sistema)</label></div></div>
      </div>
      <div class="mt-4 d-flex gap-2">
        <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg"></i> Salvar</button>
        <a class="btn btn-outline-secondary" href="<?= e(url('modulos/usuarios/index.php')) ?>">Cancelar</a>
      </div>
    </form>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
