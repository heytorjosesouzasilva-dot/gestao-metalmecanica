<?php
/**
 * PROTEÇÃO CSRF e TOKEN DE ENVIO ÚNICO
 *
 * - csrf_campo(): coloque dentro de todo <form method="post">.
 * - csrf_verificar(): chamado automaticamente em toda requisição POST
 *   pelas páginas (via exigir_post_valido()).
 * - nonce_*: impede que o mesmo formulário seja gravado duas vezes
 *   (duplo clique, F5 após enviar). Usado em lançamentos de estoque e produção.
 */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verificar(): bool
{
    $enviado = $_POST['_csrf'] ?? '';
    return is_string($enviado) && $enviado !== '' && hash_equals(csrf_token(), $enviado);
}

/** Bloqueia a requisição se o token CSRF for inválido. */
function exigir_post_valido(): void
{
    if (!csrf_verificar()) {
        http_response_code(400);
        flash('danger', 'Formulário expirado ou inválido. Recarregue a página e tente novamente.');
        redirect($_SERVER['HTTP_REFERER'] ?? url('index.php'), true);
    }
}

/** Gera um token de uso único para o formulário. */
function nonce_campo(string $form): string
{
    $token = bin2hex(random_bytes(16));
    $_SESSION['nonces'][$form][$token] = time();
    // Mantém no máximo 20 tokens por formulário.
    if (count($_SESSION['nonces'][$form]) > 20) {
        $_SESSION['nonces'][$form] = array_slice($_SESSION['nonces'][$form], -20, null, true);
    }
    return '<input type="hidden" name="_nonce" value="' . e($token) . '">';
}

/** Consome o token. Devolve false se já foi usado (envio duplicado). */
function nonce_consumir(string $form): bool
{
    $token = $_POST['_nonce'] ?? '';
    if (!is_string($token) || !isset($_SESSION['nonces'][$form][$token])) {
        return false;
    }
    unset($_SESSION['nonces'][$form][$token]);
    return true;
}

/** Devolve o token ao formulário (quando a gravação falhou e o usuário precisa corrigir). */
function nonce_devolver(string $form): void
{
    $token = $_POST['_nonce'] ?? '';
    if (is_string($token) && $token !== '') {
        $_SESSION['nonces'][$form][$token] = time();
    }
}
