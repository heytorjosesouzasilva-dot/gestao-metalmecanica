<?php
/**
 * PERMISSÕES
 * As permissões vêm do banco (tabelas perfis, permissoes e perfis_permissoes).
 * pode()          -> usar para exibir/esconder menus e botões.
 * exigir_permissao() -> usar no TOPO de cada página/ação para bloquear acesso direto.
 */

function pode(string $permissao): bool
{
    $u = usuario_atual();
    return $u !== null && in_array($permissao, $u['permissoes'], true);
}

/** Verdadeiro se tiver pelo menos uma das permissões. */
function pode_algum(array $permissoes): bool
{
    foreach ($permissoes as $p) {
        if (pode($p)) {
            return true;
        }
    }
    return false;
}

function perfil_atual(): string
{
    $u = usuario_atual();
    return $u ? (string) $u['perfil_codigo'] : '';
}

/**
 * Exige login e a(s) permissão(ões). Aceita uma string ou um array
 * (neste caso basta possuir UMA delas). Sem permissão: página 403.
 */
function exigir_permissao($permissoes): array
{
    $u = exigir_login();
    $lista = (array) $permissoes;
    if (!pode_algum($lista)) {
        auditar('ACESSO_NEGADO', 'permissoes', null, null, null, ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . ($_SERVER['REQUEST_URI'] ?? ''));
        http_response_code(403);
        $pageTitle = 'Acesso negado';
        require APP_ROOT . '/layout/header.php';
        echo '<div class="card border-danger"><div class="card-body text-center py-5">'
            . '<i class="bi bi-shield-lock display-4 text-danger"></i>'
            . '<h4 class="mt-3">Acesso negado</h4>'
            . '<p class="text-muted mb-4">Seu perfil não possui permissão para acessar esta página ou realizar esta ação.</p>'
            . '<a href="' . e(url('index.php')) . '" class="btn btn-primary">Voltar ao início</a>'
            . '</div></div>';
        require APP_ROOT . '/layout/footer.php';
        exit;
    }
    return $u;
}
