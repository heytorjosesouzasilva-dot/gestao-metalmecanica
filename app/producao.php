<?php
/**
 * REGRAS DE NEGÓCIO DA PRODUÇÃO
 * Funções compartilhadas entre o apontamento, o dashboard e os relatórios.
 */

/** Etapas na ordem do processo: [id_etapa => linha]. */
function etapas_producao(): array
{
    $r = [];
    foreach (db_all('SELECT id_etapa, codigo, nome, ordem FROM etapas_producao WHERE ativo = 1 ORDER BY ordem') as $e) {
        $r[(int) $e['id_etapa']] = $e;
    }
    return $r;
}

/**
 * Saldos de cada etapa.
 * saldo_calculado_historico = soma das movimentações gravadas (fonte oficial);
 * saldo_operacional = tabela saldos_etapas mantida pelos triggers (usada para travar saídas).
 */
function saldos_etapas(): array
{
    $r = [];
    foreach (db_all('SELECT * FROM vw_saldos_etapas ORDER BY ordem') as $s) {
        $r[(int) $s['id_etapa']] = $s;
    }
    return $r;
}

/** Usuários que podem ser escolhidos como supervisor do apontamento. */
function usuarios_apontadores(): array
{
    return array_column(db_all(
        "SELECT DISTINCT u.id_usuario, u.nome
           FROM usuarios u
           JOIN perfis_permissoes pp ON pp.id_perfil = u.id_perfil
           JOIN permissoes pe ON pe.id_permissao = pp.id_permissao AND pe.codigo = 'producao.apontar'
          WHERE u.ativo = 1
          ORDER BY u.nome"
    ), 'nome', 'id_usuario');
}

/** Demandas que ainda podem receber produção (não concluídas). */
function demandas_abertas(?int $incluirId = null): array
{
    return array_column(db_all(
        "SELECT id_demanda, CONCAT(codigo, ' - ', LEFT(descricao, 60)) AS rotulo
           FROM demandas WHERE status <> 'CONCLUIDA' OR id_demanda = ?
          ORDER BY codigo",
        [$incluirId ?? 0]
    ), 'rotulo', 'id_demanda');
}

/** Consumíveis ativos com saldo atual: [id => linha]. */
function consumiveis_com_saldo(): array
{
    $r = [];
    foreach (db_all(
        'SELECT c.id_consumivel, c.codigo, c.nome, u.codigo AS unidade, COALESCE(s.saldo, 0) AS saldo
           FROM consumiveis c
           JOIN unidades_medida u ON u.id_unidade = c.id_unidade
           LEFT JOIN saldos_estoque s ON s.id_consumivel = c.id_consumivel
          WHERE c.ativo = 1 ORDER BY c.nome'
    ) as $c) {
        $r[(int) $c['id_consumivel']] = $c;
    }
    return $r;
}
