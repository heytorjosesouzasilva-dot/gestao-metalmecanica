<?php
/**
 * FUNÇÕES AUXILIARES
 * Escape de HTML, URLs, redirecionamento, mensagens, leitura de dados,
 * validação e formatação de números/datas no padrão brasileiro.
 */

/* ------------------------------------------------------------------ */
/* Segurança de saída (XSS)                                            */
/* ------------------------------------------------------------------ */

/** Escapa texto para exibir em HTML. Use SEMPRE ao imprimir dados. */
function e($valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ------------------------------------------------------------------ */
/* URLs e navegação                                                    */
/* ------------------------------------------------------------------ */

/** Caminho base do sistema na URL (ex.: "/gestao_metalmecanica"). */
function base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $cfg = trim((string) ($GLOBALS['CONFIG']['app']['base_url'] ?? ''));
    if ($cfg !== '') {
        return $base = rtrim($cfg, '/');
    }
    // Descobre a pasta comparando o caminho do script na URL com o caminho no disco.
    $base = '';
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $scriptFile = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) ?: '';
    $appRoot = realpath(APP_ROOT) ?: APP_ROOT;
    $scriptFile = str_replace('\\', '/', $scriptFile);
    $appRoot = rtrim(str_replace('\\', '/', $appRoot), '/');
    if ($scriptFile !== '' && stripos($scriptFile, $appRoot . '/') === 0) {
        $relativo = substr($scriptFile, strlen($appRoot)); // ex.: /modulos/demandas/index.php
        if ($relativo !== '' && substr($scriptName, -strlen($relativo)) === $relativo) {
            $base = substr($scriptName, 0, -strlen($relativo));
        }
    }
    return $base = rtrim($base, '/');
}

/** Monta a URL de uma página do sistema. */
function url(string $caminho = '', array $query = []): string
{
    $u = base_url() . '/' . ltrim($caminho, '/');
    if ($query) {
        $u .= (strpos($u, '?') === false ? '?' : '&') . http_build_query($query);
    }
    return $u;
}

/**
 * URL de arquivo estático (css/js/imagem) com a data de modificação no final
 * (?v=...). Assim o navegador/app pode guardar o arquivo em cache por muito
 * tempo e mesmo assim pega a versão nova logo que o arquivo muda.
 */
function asset(string $caminho): string
{
    $arquivo = APP_ROOT . '/' . ltrim($caminho, '/');
    $v = is_file($arquivo) ? (string) filemtime($arquivo) : '1';
    return url($caminho, ['v' => $v]);
}

/** Redireciona e encerra. */
function redirect(string $destino, bool $absoluto = false): void
{
    if (!$absoluto && strpos($destino, '/') !== 0 && !preg_match('~^https?://~', $destino)) {
        $destino = url($destino);
    }
    // Evita redirecionamento para outros sites.
    if (preg_match('~^https?://~i', $destino)) {
        $host = parse_url($destino, PHP_URL_HOST);
        if ($host !== ($_SERVER['HTTP_HOST'] ?? '') && $host !== parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) {
            $destino = url('index.php');
        }
    }
    header('Location: ' . $destino);
    exit;
}

/** Verifica se a página atual corresponde ao caminho (para marcar o menu ativo). */
function pagina_ativa(string $prefixo): bool
{
    $atual = $_SERVER['SCRIPT_NAME'] ?? '';
    return strpos($atual, base_url() . '/' . ltrim($prefixo, '/')) === 0;
}

/* ------------------------------------------------------------------ */
/* Mensagens rápidas (flash)                                           */
/* ------------------------------------------------------------------ */

function flash(string $tipo, string $mensagem): void
{
    $_SESSION['flash'][] = [$tipo, $mensagem];
}

function flashes(): array
{
    $m = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $m;
}

/* ------------------------------------------------------------------ */
/* Leitura de dados da requisição                                      */
/* ------------------------------------------------------------------ */

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Lê um campo de texto do POST (já sem espaços nas pontas). */
function post_str(string $chave, int $max = 0): string
{
    $v = $_POST[$chave] ?? '';
    $v = is_string($v) ? trim($v) : '';
    return $max > 0 ? mb_substr($v, 0, $max) : $v;
}

/** Lê um campo de texto do GET. */
function get_str(string $chave, int $max = 200): string
{
    $v = $_GET[$chave] ?? '';
    $v = is_string($v) ? trim($v) : '';
    return mb_substr($v, 0, $max);
}

/** Lê um inteiro positivo do GET/POST (0 se inválido). */
function req_int(string $chave, string $origem = 'GET'): int
{
    $arr = $origem === 'POST' ? $_POST : $_GET;
    $v = $arr[$chave] ?? '';
    return (is_string($v) && ctype_digit($v)) ? (int) $v : 0;
}

/** Lê um ID opcional (null quando vazio). */
function post_id_opcional(string $chave): ?int
{
    $v = $_POST[$chave] ?? '';
    return (is_string($v) && ctype_digit($v) && (int) $v > 0) ? (int) $v : null;
}

/* ------------------------------------------------------------------ */
/* Validação                                                           */
/* ------------------------------------------------------------------ */

/**
 * Converte número digitado (aceita "1.234,56", "1234,56" ou "1234.56").
 * Devolve null se não for um número válido.
 */
function parse_decimal($valor): ?float
{
    if (!is_string($valor) && !is_numeric($valor)) {
        return null;
    }
    $v = str_replace(' ', '', trim((string) $valor));
    if ($v === '') {
        return null;
    }
    if (strpos($v, ',') !== false) {
        $v = str_replace('.', '', $v);
        $v = str_replace(',', '.', $v);
    }
    if (!preg_match('/^-?\d+(\.\d+)?$/', $v)) {
        return null;
    }
    return (float) $v;
}

/** Valida data no formato AAAA-MM-DD (campo <input type="date">). */
function data_valida(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

/** Valida data e hora no formato do <input type="datetime-local">. */
function datahora_valida(string $d): ?string
{
    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $f) {
        $dt = DateTime::createFromFormat($f, $d);
        if ($dt !== false && $dt->format($f) === $d) {
            return $dt->format('Y-m-d H:i:s');
        }
    }
    return null;
}

/** Garante que um valor pertence a uma lista permitida. */
function em_lista(string $valor, array $permitidos): bool
{
    return in_array($valor, $permitidos, true);
}

/* ------------------------------------------------------------------ */
/* Formatação                                                          */
/* ------------------------------------------------------------------ */

function fmt_num($n, int $casas = 3): string
{
    if ($n === null || $n === '') {
        return '-';
    }
    $s = number_format((float) $n, $casas, ',', '.');
    // Remove zeros desnecessários: 10,000 -> 10 | 2,500 -> 2,5
    if ($casas > 0 && strpos($s, ',') !== false) {
        $s = rtrim(rtrim($s, '0'), ',');
    }
    return $s;
}

function fmt_moeda($n): string
{
    return 'R$ ' . number_format((float) ($n ?? 0), 2, ',', '.');
}

function fmt_data(?string $d): string
{
    if (!$d) {
        return '-';
    }
    $t = strtotime($d);
    return $t ? date('d/m/Y', $t) : '-';
}

function fmt_datahora(?string $d): string
{
    if (!$d) {
        return '-';
    }
    $t = strtotime($d);
    return $t ? date('d/m/Y H:i', $t) : '-';
}

/** Valor para preencher <input type="datetime-local">. */
function valor_datetime_local(?string $d = null): string
{
    $t = $d ? strtotime($d) : time();
    return date('Y-m-d\TH:i', $t ?: time());
}

/** Rótulos amigáveis para valores ENUM do banco. */
function rotulo(string $valor): string
{
    static $mapa = [
        'RECEBIDA' => 'Recebida', 'PROGRAMADA' => 'Programada', 'EM_ANDAMENTO' => 'Em andamento',
        'PAUSADA' => 'Pausada', 'CONCLUIDA' => 'Concluída',
        'ENTRADA' => 'Entrada', 'TRANSFERENCIA' => 'Transferência',
        'AJUSTE_ENTRADA' => 'Ajuste de entrada', 'AJUSTE_SAIDA' => 'Ajuste de saída',
        'ENTRADA_COMPRA' => 'Entrada (compra)', 'ENTRADA_RECEBIMENTO' => 'Entrada (recebimento)',
        'CONSUMO_PRODUCAO' => 'Consumo na produção',
        'ABERTA' => 'Aberta', 'FECHADA' => 'Fechada', 'CANCELADA' => 'Cancelada',
        'BOM' => 'Bom', 'REGULAR' => 'Regular', 'DANIFICADO' => 'Danificado',
        'EM_MANUTENCAO' => 'Em manutenção', 'BAIXADO' => 'Baixado',
        'RETIRADA' => 'Retirada', 'DEVOLUCAO' => 'Devolução',
        'DISPONIVEL' => 'Disponível', 'EM_CALIBRACAO' => 'Em calibração', 'INATIVO' => 'Inativo',
        'VENCIDO' => 'Vencido', 'PROXIMO_DO_VENCIMENTO' => 'Próximo do vencimento', 'VALIDO' => 'Válido',
    ];
    return $mapa[$valor] ?? $valor;
}

/** Classe de cor Bootstrap para cada situação. */
function cor_status(string $valor): string
{
    static $mapa = [
        'RECEBIDA' => 'secondary', 'PROGRAMADA' => 'info', 'EM_ANDAMENTO' => 'primary',
        'PAUSADA' => 'warning', 'CONCLUIDA' => 'success',
        'ABERTA' => 'primary', 'FECHADA' => 'success', 'CANCELADA' => 'secondary',
        'BOM' => 'success', 'REGULAR' => 'info', 'DANIFICADO' => 'danger',
        'EM_MANUTENCAO' => 'warning', 'BAIXADO' => 'secondary',
        'VENCIDO' => 'danger', 'PROXIMO_DO_VENCIMENTO' => 'warning', 'VALIDO' => 'success',
        'EM_CALIBRACAO' => 'info', 'DISPONIVEL' => 'success', 'INATIVO' => 'secondary',
        'RETIRADA' => 'warning', 'DEVOLUCAO' => 'success',
        'ENTRADA_COMPRA' => 'success', 'ENTRADA_RECEBIMENTO' => 'success', 'AJUSTE_ENTRADA' => 'info',
        'CONSUMO_PRODUCAO' => 'danger', 'AJUSTE_SAIDA' => 'warning',
        'ENTRADA' => 'success', 'TRANSFERENCIA' => 'primary',
    ];
    return $mapa[$valor] ?? 'secondary';
}

function badge(string $valor): string
{
    return '<span class="badge text-bg-' . cor_status($valor) . '">' . e(rotulo($valor)) . '</span>';
}

/** Gera as <option> de um <select>. */
function opcoes(array $itens, $selecionado = null, string $vazio = ''): string
{
    $h = $vazio !== '' ? '<option value="">' . e($vazio) . '</option>' : '';
    foreach ($itens as $valor => $texto) {
        $sel = ((string) $valor === (string) $selecionado) ? ' selected' : '';
        $h .= '<option value="' . e($valor) . '"' . $sel . '>' . e($texto) . '</option>';
    }
    return $h;
}

/* ------------------------------------------------------------------ */
/* Paginação simples                                                   */
/* ------------------------------------------------------------------ */

/**
 * Devolve [linhas, total, pagina, totalPaginas].
 * $sqlBase deve começar em "FROM ..." (sem SELECT) para contar os registros.
 */
function paginar(string $select, string $sqlBase, array $params, string $orderBy, int $porPagina = 25): array
{
    $pagina = max(1, req_int('pagina'));
    $total = (int) db_value('SELECT COUNT(*) ' . $sqlBase, $params);
    $totalPaginas = max(1, (int) ceil($total / $porPagina));
    $pagina = min($pagina, $totalPaginas);
    $offset = ($pagina - 1) * $porPagina;
    $linhas = db_all("SELECT $select $sqlBase ORDER BY $orderBy LIMIT $porPagina OFFSET $offset", $params);
    return [$linhas, $total, $pagina, $totalPaginas];
}

/** Links de paginação mantendo os filtros atuais. */
function links_paginacao(int $pagina, int $totalPaginas): string
{
    if ($totalPaginas <= 1) {
        return '';
    }
    $q = $_GET;
    $h = '<nav><ul class="pagination pagination-sm justify-content-end mb-0">';
    $ini = max(1, $pagina - 3);
    $fim = min($totalPaginas, $pagina + 3);
    for ($i = $ini; $i <= $fim; $i++) {
        $q['pagina'] = $i;
        $ativo = $i === $pagina ? ' active' : '';
        $h .= '<li class="page-item' . $ativo . '"><a class="page-link" href="?' . e(http_build_query($q)) . '">' . $i . '</a></li>';
    }
    return $h . '</ul></nav>';
}

/** Valor de filtro de período: devolve [inicio, fim] validados (padrão: mês atual). */
function filtro_periodo(string $padraoInicio = '', string $padraoFim = ''): array
{
    $ini = get_str('inicio', 10);
    $fim = get_str('fim', 10);
    if (!data_valida($ini)) {
        $ini = $padraoInicio !== '' ? $padraoInicio : date('Y-m-01');
    }
    if (!data_valida($fim)) {
        $fim = $padraoFim !== '' ? $padraoFim : date('Y-m-d');
    }
    if ($fim < $ini) {
        [$ini, $fim] = [$fim, $ini];
    }
    return [$ini, $fim];
}
