<?php
/**
 * AUDITORIA
 * Grava na tabela "auditoria" quem fez o quê e quando.
 * Falhas na auditoria nunca interrompem a operação principal.
 */
function auditar(string $operacao, string $tabela, ?string $idRegistro = null, $antes = null, $depois = null, ?string $obs = null): void
{
    try {
        $idUsuario = $_SESSION['id_usuario'] ?? null;
        $json = static function ($v) {
            return $v === null ? null : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        };
        db_exec(
            'INSERT INTO auditoria (id_usuario, tipo_operacao, nome_tabela, id_registro, dados_anteriores, dados_novos, endereco_ip, observacoes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $idUsuario ?: null,
                mb_substr($operacao, 0, 40),
                mb_substr($tabela, 0, 100),
                $idRegistro,
                $json($antes),
                $json($depois),
                mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                $obs !== null ? mb_substr($obs, 0, 500) : null,
            ]
        );
    } catch (Throwable $e) {
        error_log('Falha na auditoria: ' . $e->getMessage());
    }
}
