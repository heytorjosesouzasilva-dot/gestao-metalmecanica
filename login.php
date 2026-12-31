<?php
/** TELA DE LOGIN */
require __DIR__ . '/app/bootstrap.php';

if (usuario_atual()) {
    redirect('index.php');
}

// Se ainda não existe nenhum usuário, direciona para a instalação.
if ((int) db_value('SELECT COUNT(*) FROM usuarios') === 0) {
    redirect('instalar.php');
}

$erro = null;
$login = '';
if (is_post()) {
    exigir_post_valido();
    $login = post_str('login', 190);
    $senha = (string) ($_POST['senha'] ?? '');
    if ($login === '' || $senha === '') {
        $erro = 'Informe usuário e senha.';
    } else {
        $erro = autenticar($login, $senha);
        if ($erro === null) {
            $voltar = $_SESSION['voltar_para'] ?? '';
            unset($_SESSION['voltar_para']);
            // Só aceita retorno para páginas do próprio sistema.
            if (is_string($voltar) && $voltar !== '' && strpos($voltar, base_url() . '/') === 0 && strpos($voltar, '//') !== 0) {
                redirect($voltar, true);
            }
            redirect('index.php');
        }
    }
}

$pageTitle = 'Entrar';
require __DIR__ . '/layout/header.php';
?>
<div class="login-page">
  <div class="login-marca">
    <img src="<?= e(asset('assets/img/logo-its.svg')) ?>" alt="ITS">
    <div class="slogan">Inovações Tecnológicas Sustentáveis</div>
    <div class="linha"></div>
  </div>
  <div class="card login-card shadow-lg">
    <div class="card-body p-4 p-md-5">
      <div class="text-center mb-4">
        <h1 class="h4 mb-1"><?= e($GLOBALS['CONFIG']['app']['nome']) ?></h1>
        <p class="text-muted small mb-0">Acesse com seu usuário e senha</p>
      </div>
      <?php if ($erro): ?>
        <div class="alert alert-danger py-2"><?= e($erro) ?></div>
      <?php endif; ?>
      <form method="post" autocomplete="on" novalidate>
        <?= csrf_campo() ?>
        <div class="mb-3">
          <label class="form-label" for="login">Usuário ou e-mail</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-person"></i></span>
            <input type="text" class="form-control" id="login" name="login" value="<?= e($login) ?>" required autofocus maxlength="190">
          </div>
        </div>
        <div class="mb-4">
          <label class="form-label" for="senha">Senha</label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-lock"></i></span>
            <input type="password" class="form-control" id="senha" name="senha" required>
          </div>
        </div>
        <button type="submit" class="btn btn-dourado w-100 py-2"><i class="bi bi-box-arrow-in-right me-1"></i> Entrar</button>
      </form>
    </div>
  </div>
</div>
<?php require __DIR__ . '/layout/footer.php'; ?>
