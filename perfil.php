<?php
/** MEU PERFIL - qualquer usuário logado pode trocar a própria senha. */
require __DIR__ . '/app/bootstrap.php';
$u = exigir_login();

$erros = [];
if (is_post()) {
    exigir_post_valido();
    $atual = (string) ($_POST['senha_atual'] ?? '');
    $nova  = (string) ($_POST['nova_senha'] ?? '');
    $conf  = (string) ($_POST['confirmacao'] ?? '');
    $hash = db_value('SELECT senha_hash FROM usuarios WHERE id_usuario = ?', [$u['id_usuario']]);
    if (!$hash || !password_verify($atual, $hash)) { $erros[] = 'Senha atual incorreta.'; }
    if (mb_strlen($nova) < 8) { $erros[] = 'A nova senha deve ter pelo menos 8 caracteres.'; }
    if ($nova !== $conf) { $erros[] = 'A confirmação não confere.'; }
    if (!$erros) {
        db_exec('UPDATE usuarios SET senha_hash = ? WHERE id_usuario = ?', [password_hash($nova, PASSWORD_DEFAULT), $u['id_usuario']]);
        session_regenerate_id(true);
        auditar('ALTERAR_SENHA', 'usuarios', (string) $u['id_usuario']);
        flash('success', 'Senha alterada com sucesso.');
        redirect('perfil.php');
    }
}

$pageTitle = 'Meu perfil';
require __DIR__ . '/layout/header.php';
?>
<div class="row g-4">
  <div class="col-lg-5">
    <div class="card"><div class="card-header">Meus dados</div>
      <div class="card-body">
        <dl class="row mb-0">
          <dt class="col-4">Nome</dt><dd class="col-8"><?= e($u['nome']) ?></dd>
          <dt class="col-4">Login</dt><dd class="col-8"><?= e($u['login']) ?></dd>
          <dt class="col-4">E-mail</dt><dd class="col-8"><?= e($u['email']) ?></dd>
          <dt class="col-4">Perfil</dt><dd class="col-8"><?= e($u['perfil_nome']) ?></dd>
        </dl>
      </div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card"><div class="card-header">Alterar senha</div>
      <div class="card-body">
        <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
        <form method="post">
          <?= csrf_campo() ?>
          <div class="mb-3"><label class="form-label required">Senha atual</label>
            <input type="password" name="senha_atual" class="form-control" required></div>
          <div class="row g-3 mb-3">
            <div class="col-md-6"><label class="form-label required">Nova senha</label>
              <input type="password" name="nova_senha" class="form-control" minlength="8" required></div>
            <div class="col-md-6"><label class="form-label required">Confirmar nova senha</label>
              <input type="password" name="confirmacao" class="form-control" minlength="8" required></div>
          </div>
          <button class="btn btn-primary" type="submit"><i class="bi bi-key me-1"></i>Salvar nova senha</button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/layout/footer.php'; ?>
