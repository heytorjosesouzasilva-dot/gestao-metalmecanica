<?php
/**
 * CONEXÃO COM O BANCO (PDO)
 * db() devolve sempre a mesma conexão (padrão "singleton").
 */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c = $GLOBALS['CONFIG']['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $c['host'],
        (int) $c['port'],
        $c['name'],
        $c['charset'] ?? 'utf8mb4'
    );
    try {
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // Mesma hora do PHP para NOW()/CURDATE() no MySQL.
        $pdo->exec("SET time_zone = '" . date('P') . "'");
    } catch (PDOException $e) {
        error_log('Falha de conexão: ' . $e->getMessage());
        http_response_code(500);
        $msg = !empty($GLOBALS['CONFIG']['app']['debug'])
            ? 'Erro ao conectar no banco: ' . $e->getMessage()
            : 'Não foi possível conectar ao banco de dados. Verifique config/config.php e se o MySQL está ligado.';
        exit(htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'));
    }
    return $pdo;
}

/** Executa um SELECT e devolve todas as linhas. */
function db_all(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Executa um SELECT e devolve a primeira linha (ou null). */
function db_one(string $sql, array $params = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

/** Executa um SELECT e devolve o primeiro campo da primeira linha. */
function db_value(string $sql, array $params = [])
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}

/** Executa INSERT/UPDATE/DELETE. Devolve o número de linhas afetadas. */
function db_exec(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->rowCount();
}

/**
 * Executa uma função dentro de uma transação.
 * Se ocorrer qualquer exceção, faz ROLLBACK e repassa o erro.
 */
function db_transacao(callable $fn)
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $r = $fn($pdo);
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Converte erros do banco em mensagens amigáveis.
 * Os triggers do banco usam SIGNAL SQLSTATE '45000' com mensagens próprias.
 */
function db_erro_amigavel(Throwable $e): string
{
    if ($e instanceof PDOException) {
        $info = $e->errorInfo ?? [];
        $sqlState = $info[0] ?? (string) $e->getCode();
        $driverCode = (int) ($info[1] ?? 0);
        $texto = (string) ($info[2] ?? $e->getMessage());
        if ($sqlState === '45000' || $driverCode === 1644) {
            return $texto;
        }
        if ($driverCode === 1062) {
            return 'Já existe um registro com esse valor (campo único duplicado).';
        }
        if ($driverCode === 1451) {
            return 'Este registro está sendo utilizado em outros lançamentos e não pode ser excluído.';
        }
        if ($driverCode === 1452) {
            return 'Referência inválida: um dos itens selecionados não existe.';
        }
    }
    error_log('[ERRO] ' . $e->getMessage());
    return !empty($GLOBALS['CONFIG']['app']['debug'])
        ? 'Erro: ' . $e->getMessage()
        : 'Ocorreu um erro ao gravar os dados. Tente novamente.';
}
