<?php
/**
 * AUTENTICAÇÃO
 * Login com password_verify(), carga do usuário logado a cada requisição
 * (se o usuário for desativado, perde o acesso imediatamente) e logout.
 */

/** Tenta autenticar. Devolve mensagem de erro ou null em caso de sucesso. */
function autenticar(string $login, string $senha): ?string
{
    // Proteção simples contra tentativas repetidas (por sessão).
    $t = $_SESSION['login_tentativas'] ?? ['n' => 0, 'ate' => 0];
    if ($t['ate'] > time()) {
        $seg = $t['ate'] - time();
        return "Muitas tentativas. Aguarde {$seg} segundos.";
    }

    $u = db_one(
        'SELECT u.id_usuario, u.senha_hash, u.ativo, p.ativo AS perfil_ativo
           FROM usuarios u JOIN perfis p ON p.id_perfil = u.id_perfil
          WHERE u.login = ? OR u.email = ?
          LIMIT 1',
        [$login, $login]
    );

    if (!$u || !password_verify($senha, $u['senha_hash'])) {
        $t['n']++;
        if ($t['n'] >= 5) {
            $t = ['n' => 0, 'ate' => time() + 60];
        }
        $_SESSION['login_tentativas'] = $t;
        usleep(300000);
        auditar('LOGIN_FALHOU', 'usuarios', null, null, null, 'Login informado: ' . mb_substr($login, 0, 80));
        return 'Usuário ou senha inválidos.';
    }
    if ((int) $u['ativo'] !== 1 || (int) $u['perfil_ativo'] !== 1) {
        return 'Usuário inativo. Procure o administrador.';
    }

    // Atualiza o hash se o PHP passar a usar um algoritmo mais forte.
    if (password_needs_rehash($u['senha_hash'], PASSWORD_DEFAULT)) {
        db_exec('UPDATE usuarios SET senha_hash = ? WHERE id_usuario = ?', [password_hash($senha, PASSWORD_DEFAULT), $u['id_usuario']]);
    }

    session_regenerate_id(true); // evita fixação de sessão
    unset($_SESSION['login_tentativas']);
    $_SESSION['id_usuario'] = (int) $u['id_usuario'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    db_exec('UPDATE usuarios SET ultimo_acesso = NOW() WHERE id_usuario = ?', [$u['id_usuario']]);
    auditar('LOGIN', 'usuarios', (string) $u['id_usuario']);
    return null;
}

/** Usuário logado (com perfil e permissões) ou null. */
function usuario_atual(): ?array
{
    static $usuario = false;
    if ($usuario !== false) {
        return $usuario;
    }
    $usuario = null;
    $id = $_SESSION['id_usuario'] ?? null;
    if (!$id) {
        return null;
    }
    $u = db_one(
        'SELECT u.id_usuario, u.nome, u.login, u.email, u.id_perfil, u.ativo,
                p.codigo AS perfil_codigo, p.nome AS perfil_nome, p.ativo AS perfil_ativo
           FROM usuarios u JOIN perfis p ON p.id_perfil = u.id_perfil
          WHERE u.id_usuario = ?',
        [$id]
    );
    if (!$u || (int) $u['ativo'] !== 1 || (int) $u['perfil_ativo'] !== 1) {
        unset($_SESSION['id_usuario']);
        return null;
    }
    $u['permissoes'] = array_column(db_all(
        'SELECT pe.codigo FROM perfis_permissoes pp
           JOIN permissoes pe ON pe.id_permissao = pp.id_permissao
          WHERE pp.id_perfil = ?',
        [$u['id_perfil']]
    ), 'codigo');
    $usuario = $u;
    return $usuario;
}

function id_usuario(): int
{
    $u = usuario_atual();
    return $u ? (int) $u['id_usuario'] : 0;
}

/** Bloqueia páginas para quem não está logado. */
function exigir_login(): array
{
    $u = usuario_atual();
    if (!$u) {
        $_SESSION['voltar_para'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('login.php');
    }
    return $u;
}

function sair(): void
{
    if (!empty($_SESSION['id_usuario'])) {
        auditar('LOGOUT', 'usuarios', (string) $_SESSION['id_usuario']);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
