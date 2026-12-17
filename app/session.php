<?php
/**
 * CONTROLE DE SESSÃO
 * Cookie protegido (HttpOnly, SameSite) e expiração por inatividade.
 */

function session_iniciar(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_name('GMSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => base_url() . '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();

    $limite = ((int) ($GLOBALS['CONFIG']['app']['sessao_minutos'] ?? 60)) * 60;
    if (isset($_SESSION['ultimo_movimento']) && (time() - $_SESSION['ultimo_movimento']) > $limite) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash'][] = ['warning', 'Sua sessão expirou por inatividade. Entre novamente.'];
    }
    $_SESSION['ultimo_movimento'] = time();
}
