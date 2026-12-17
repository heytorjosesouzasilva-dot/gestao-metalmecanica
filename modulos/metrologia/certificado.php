<?php
/**
 * DOWNLOAD DE CERTIFICADO
 * Os arquivos ficam em uploads/ (bloqueado por .htaccess) e só são entregues
 * por esta página, após verificar login e permissão.
 */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('metrologia.visualizar');

$id = req_int('id');
$arq = db_value('SELECT arquivo_certificado FROM calibracoes WHERE id_calibracao = ?', [$id]);
$base = realpath(APP_ROOT . '/uploads/certificados');
$caminho = $arq ? realpath(APP_ROOT . '/uploads/' . $arq) : false;
if (!$arq || !$caminho || !$base || strpos($caminho, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($caminho)) {
    http_response_code(404);
    exit('Arquivo não encontrado.');
}
$tipos = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
$ext = strtolower(pathinfo($caminho, PATHINFO_EXTENSION));
header('Content-Type: ' . ($tipos[$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($caminho));
header('Content-Disposition: inline; filename="certificado_' . $id . '.' . $ext . '"');
readfile($caminho);
