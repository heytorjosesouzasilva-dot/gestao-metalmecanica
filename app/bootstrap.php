<?php
/**
 * BOOTSTRAP - carregado no topo de TODAS as páginas.
 * Carrega configuração, funções auxiliares, conexão, sessão, CSRF,
 * autenticação e permissões.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$configFile = APP_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Arquivo config/config.php não encontrado. Copie config/config.exemplo.php para config/config.php e preencha os dados do banco.');
}
$GLOBALS['CONFIG'] = require $configFile;

date_default_timezone_set($GLOBALS['CONFIG']['app']['timezone'] ?? 'America/Sao_Paulo');

if (!empty($GLOBALS['CONFIG']['app']['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

require_once APP_ROOT . '/app/helpers.php';
require_once APP_ROOT . '/app/constantes.php';
require_once APP_ROOT . '/app/database.php';
require_once APP_ROOT . '/app/session.php';
require_once APP_ROOT . '/app/csrf.php';
require_once APP_ROOT . '/app/auth.php';
require_once APP_ROOT . '/app/permissions.php';
require_once APP_ROOT . '/app/audit.php';
require_once APP_ROOT . '/app/producao.php';
require_once APP_ROOT . '/app/relatorios.php';

// Cabeçalhos básicos de segurança.
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

session_iniciar();
