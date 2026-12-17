<?php
/**
 * INSTALAÇÃO - CRIAÇÃO DO PRIMEIRO ADMINISTRADOR
 * Funciona SOMENTE enquanto a tabela "usuarios" estiver vazia.
 * Depois de criar o administrador, esta página fica bloqueada
 * automaticamente (você também pode apagar este arquivo).
 */
require __DIR__ . '/app/bootstrap.php';

if ((int) db_value('SELECT COUNT(*) FROM usuarios') > 0) {
    flash('info', 'O sistema já foi instalado. Entre com seu usuário.');
    redirect('login.php');
}

$erros = [];
$dados = ['nome' => '', 'login' => '', 'email' => ''];
if (is_post()) {
    exigir_post_valido();
    $dados = [
        'nome'  => post_str('nome', 150),
        'login' => post_str('login', 80),
        'email' => post_str('email', 190),
    ];
    $senha = (string) ($_POST['senha'] ?? '');
    $conf  = (string) ($_POST['senha_confirmacao'] ?? '');

    if ($dados['nome'] === '') { $erros[] = 'Informe o nome.'; }
    if (!preg_match('/^[a-zA-Z0-9._-]{3,80}$/', $dados['login'])) { $erros[] = 'Login deve ter 3 a 80 caracteres (letras, números, ponto, hífen ou sublinhado).'; }
    if (!filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) { $erros[] = 'E-mail inválido.'; }
    if (mb_strlen($senha) < 8) { $erros[] = 'A senha deve ter pelo menos 8 caracteres.'; }
    if ($senha !== $conf) { $erros[] = 'A confirmação de senha não confere.'; }

    if (!$erros) {
        try {
            db_transacao(function () use ($dados, $senha) {
                // Trava para impedir duas instalações simultâneas.
                if ((int) db_value('SELECT COUNT(*) FROM usuarios FOR UPDATE') > 0) {
                    throw new RuntimeException('Já existe usuário cadastrado.');
                }
                $idPerfil = db_value("SELECT id_perfil FROM perfis WHERE codigo = 'ADMINISTRADOR'");
                if (!$idPerfil) {
                    throw new RuntimeException('Perfil ADMINISTRADOR não encontrado. Importe o SQL do banco completo.');
                }
                db_exec(
                    'INSERT INTO usuarios (id_perfil, nome, login, email, senha_hash) VALUES (?, ?, ?, ?, ?)',
                    [$idPerfil, $dados['nome'], $dados['login'], $dados['email'], password_hash($senha, PASSWORD_DEFAULT)]
                );
            });
            flash('success', 'Administrador criado com sucesso! Faça login. Recomendação: apague o arquivo instalar.php.');
            redirect('login.php');
        } catch (RuntimeException $e) {
            $erros[] = $e->getMessage();
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$pageTitle = 'Instalação';
require __DIR__ . '/layout/header.php';
?>
<div class="login-page">
  <div class="card login-card shadow-lg" style="max-width:480px">
    <div class="card-body p-4">
      <div class="text-center mb-3">
        <div class="login-logo mb-3"><i class="bi bi-person-plus"></i></div>
        <h1 class="h4">Primeiro acesso</h1>
        <p class="text-muted small">Crie o usuário <strong>Administrador</strong> do sistema.</p>
      </div>
      <?php foreach ($erros as $er): ?>
        <div class="alert alert-danger py-2 mb-2"><?= e($er) ?></div>
      <?php endforeach; ?>
      <form method="post" novalidate>
        <?= csrf_campo() ?>
        <div class="mb-2"><label class="form-label required">Nome completo</label>
          <input class="form-control" name="nome" value="<?= e($dados['nome']) ?>" maxlength="150" required></div>
        <div class="mb-2"><label class="form-label required">Login</label>
          <input class="form-control" name="login" value="<?= e($dados['login']) ?>" maxlength="80" required></div>
        <div class="mb-2"><label class="form-label required">E-mail</label>
          <input type="email" class="form-control" name="email" value="<?= e($dados['email']) ?>" maxlength="190" required></div>
        <div class="row g-2 mb-3">
          <div class="col"><label class="form-label required">Senha</label>
            <input type="password" class="form-control" name="senha" minlength="8" required></div>
          <div class="col"><label class="form-label required">Confirmar senha</label>
            <input type="password" class="form-control" name="senha_confirmacao" minlength="8" required></div>
        </div>
        <button class="btn btn-primary w-100" type="submit">Criar administrador</button>
      </form>
    </div>
  </div>
</div>
<?php require __DIR__ . '/layout/footer.php'; ?>
