<?php
/**
 * DEFINIÇÃO DOS RELATÓRIOS
 * Cada relatório devolve: colunas (rótulo => tipo) e linhas (arrays).
 * Tipos de coluna: txt, num, moeda, data, datahora.
 * A mesma estrutura é usada para tela, impressão/PDF e Excel (CSV).
 */

function relatorios_disponiveis(): array
{
    return [
        'producao_diaria'    => ['Produção diária', 'producao.visualizar', 'bi-calendar3'],
        'producao_etapa'     => ['Produção por etapa', 'producao.visualizar', 'bi-diagram-3'],
        'consumo'            => ['Consumo de materiais', 'estoque.visualizar', 'bi-graph-down'],
        'estoque_atual'      => ['Estoque atual', 'estoque.visualizar', 'bi-box-seam'],
        'historico_estoque'  => ['Histórico de estoque', 'estoque.visualizar', 'bi-clock-history'],
        'demandas'           => ['Demandas', 'demandas.visualizar', 'bi-clipboard-check'],
        'custos'             => ['Custos', 'despesas.visualizar', 'bi-calculator'],
        'despesas_prestador' => ['Despesas por prestador', 'despesas.visualizar', 'bi-building'],
        'calibracao'         => ['Situação de calibração dos instrumentos', 'metrologia.visualizar', 'bi-rulers'],
    ];
}

/** Relatórios que usam filtro de período. */
function relatorio_usa_periodo(string $tipo): bool
{
    return !in_array($tipo, ['estoque_atual', 'calibracao'], true);
}

function relatorio_dados(string $tipo, string $ini, string $fim): array
{
    $periodo = [$ini, $fim];
    switch ($tipo) {
        case 'producao_diaria':
            $linhas = db_all(
                "SELECT DATE(m.data_movimentacao) AS dia,
                        SUM(CASE WHEN e.ordem = 1 AND m.tipo = 'ENTRADA' THEN m.quantidade_entrada ELSE 0 END) AS tubos,
                        SUM(CASE WHEN eo.ordem = 1 AND m.tipo = 'TRANSFERENCIA' THEN m.quantidade_saida ELSE 0 END) AS avancaram,
                        SUM(CASE WHEN e.ordem = 2 AND m.tipo = 'TRANSFERENCIA' THEN m.quantidade_entrada ELSE 0 END) AS secoes,
                        SUM(CASE WHEN e.ordem = 3 AND m.tipo = 'TRANSFERENCIA' THEN m.quantidade_entrada ELSE 0 END) AS cortados,
                        SUM(CASE WHEN e.ordem = 4 AND m.tipo = 'TRANSFERENCIA' THEN m.quantidade_entrada ELSE 0 END) AS sacados,
                        COUNT(DISTINCT m.id_apontamento) AS apontamentos
                   FROM movimentacoes_etapas m
                   LEFT JOIN etapas_producao e ON e.id_etapa = m.id_etapa_destino
                   LEFT JOIN etapas_producao eo ON eo.id_etapa = m.id_etapa_origem
                  WHERE m.tipo IN ('ENTRADA','TRANSFERENCIA') AND m.data_movimentacao >= ? AND m.data_movimentacao < DATE_ADD(?, INTERVAL 1 DAY)
                  GROUP BY DATE(m.data_movimentacao) ORDER BY dia",
                $periodo
            );
            return [
                'colunas' => ['Dia' => 'data', 'Tubos inteiros recebidos' => 'num', 'Tubos que avançaram' => 'num', 'Seções produzidas' => 'num',
                              'Cortados longitudinalmente' => 'num', 'Sacados' => 'num', 'Apontamentos' => 'int'],
                'linhas'  => array_map('array_values', $linhas),
                'totais'  => true,
            ];

        case 'producao_etapa':
            $linhas = db_all(
                "SELECT e.nome,
                   COALESCE(SUM(CASE WHEN m.id_etapa_destino = e.id_etapa AND m.tipo IN ('ENTRADA','TRANSFERENCIA') AND m.data_movimentacao >= ? THEN m.quantidade_entrada END),0) AS entradas,
                   COALESCE(SUM(CASE WHEN m.id_etapa_origem = e.id_etapa AND m.tipo = 'TRANSFERENCIA' AND m.data_movimentacao >= ? THEN m.quantidade_saida END),0) AS saidas,
                   COALESCE(SUM(CASE WHEN m.id_etapa_destino = e.id_etapa AND m.tipo = 'AJUSTE_ENTRADA' AND m.data_movimentacao >= ? THEN m.quantidade_entrada END),0)
                   - COALESCE(SUM(CASE WHEN m.id_etapa_origem = e.id_etapa AND m.tipo = 'AJUSTE_SAIDA' AND m.data_movimentacao >= ? THEN m.quantidade_saida END),0) AS ajustes,
                   COALESCE(SUM(CASE WHEN m.id_etapa_destino = e.id_etapa THEN m.quantidade_entrada ELSE 0 END),0)
                   - COALESCE(SUM(CASE WHEN m.id_etapa_origem = e.id_etapa THEN m.quantidade_saida ELSE 0 END),0) AS saldo_final
                 FROM etapas_producao e
                 LEFT JOIN movimentacoes_etapas m ON (m.id_etapa_origem = e.id_etapa OR m.id_etapa_destino = e.id_etapa)
                       AND m.data_movimentacao < DATE_ADD(?, INTERVAL 1 DAY)
                GROUP BY e.id_etapa, e.nome, e.ordem ORDER BY e.ordem",
                [$ini, $ini, $ini, $ini, $fim]
            );
            return [
                'colunas' => ['Etapa' => 'txt', 'Entradas no período' => 'num', 'Saídas para a próxima etapa' => 'num', 'Ajustes (líquido)' => 'num', 'Saldo ao final do período' => 'num'],
                'linhas'  => array_map('array_values', $linhas),
            ];

        case 'consumo':
            $linhas = db_all(
                "SELECT c.codigo, c.nome, u.codigo AS un, SUM(cp.quantidade) AS qtd, SUM(cp.quantidade * COALESCE(me.custo_unitario,0)) AS custo
                   FROM consumos_producao cp
                   JOIN apontamentos_producao ap ON ap.id_apontamento = cp.id_apontamento
                   JOIN consumiveis c ON c.id_consumivel = cp.id_consumivel
                   JOIN unidades_medida u ON u.id_unidade = c.id_unidade
                   LEFT JOIN movimentacoes_estoque me ON me.id_consumo_producao = cp.id_consumo_producao
                  WHERE ap.data_producao >= ? AND ap.data_producao < DATE_ADD(?, INTERVAL 1 DAY)
                  GROUP BY c.id_consumivel, c.codigo, c.nome, u.codigo ORDER BY c.nome",
                $periodo
            );
            return [
                'colunas' => ['Código' => 'txt', 'Consumível' => 'txt', 'Unidade' => 'txt', 'Quantidade consumida' => 'num', 'Custo' => 'moeda'],
                'linhas'  => array_map('array_values', $linhas),
                'totais'  => true,
            ];

        case 'estoque_atual':
            $linhas = db_all(
                "SELECT codigo, nome, unidade, saldo_calculado_historico, estoque_minimo, custo_medio,
                        saldo_calculado_historico * custo_medio AS valor, IF(abaixo_estoque_minimo = 1, 'ESTOQUE BAIXO', 'OK') AS situacao
                   FROM vw_saldo_estoque WHERE ativo = 1 ORDER BY nome"
            );
            return [
                'colunas' => ['Código' => 'txt', 'Consumível' => 'txt', 'Unidade' => 'txt', 'Saldo' => 'num', 'Estoque mínimo' => 'num', 'Custo médio' => 'moeda', 'Valor em estoque' => 'moeda', 'Situação' => 'txt'],
                'linhas'  => array_map('array_values', $linhas),
                'totais'  => true,
            ];

        case 'historico_estoque':
            $linhas = db_all(
                "SELECT m.data_movimentacao, c.nome, m.tipo,
                        IF(m.tipo IN ('CONSUMO_PRODUCAO','AJUSTE_SAIDA'), -m.quantidade, m.quantidade) AS qtd,
                        m.custo_unitario, u.nome AS responsavel, CONCAT_WS(' ', m.documento_referencia, m.justificativa) AS ref
                   FROM movimentacoes_estoque m
                   JOIN consumiveis c ON c.id_consumivel = m.id_consumivel
                   JOIN usuarios u ON u.id_usuario = m.id_responsavel
                  WHERE m.data_movimentacao >= ? AND m.data_movimentacao < DATE_ADD(?, INTERVAL 1 DAY)
                  ORDER BY m.data_movimentacao, m.id_movimentacao_estoque",
                $periodo
            );
            foreach ($linhas as &$l) { $l['tipo'] = rotulo($l['tipo']); }
            unset($l);
            return [
                'colunas' => ['Data' => 'datahora', 'Consumível' => 'txt', 'Tipo' => 'txt', 'Quantidade (+/-)' => 'num', 'Custo unitário' => 'moeda', 'Responsável' => 'txt', 'Referência / justificativa' => 'txt'],
                'linhas'  => array_map('array_values', $linhas),
            ];

        case 'demandas':
            $linhas = db_all(
                "SELECT d.codigo, d.descricao, d.quantidade_tubos_prevista, d.data_recebimento, d.prazo_entrega, d.status,
                        (SELECT COALESCE(SUM(m.quantidade_entrada),0) FROM apontamentos_producao a JOIN movimentacoes_etapas m ON m.id_apontamento = a.id_apontamento
                          WHERE a.id_demanda = d.id_demanda AND m.tipo = 'ENTRADA') AS tubos_recebidos
                   FROM demandas d WHERE d.data_recebimento BETWEEN ? AND ? ORDER BY d.prazo_entrega IS NULL, d.prazo_entrega, d.codigo",
                $periodo
            );
            foreach ($linhas as &$l) { $l['status'] = rotulo($l['status']); }
            unset($l);
            return [
                'colunas' => ['Código' => 'txt', 'Descrição' => 'txt', 'Qtd. prevista (tubos)' => 'num', 'Recebimento' => 'data', 'Prazo de entrega' => 'data', 'Situação' => 'txt', 'Tubos recebidos (vinculados)' => 'num'],
                'linhas'  => array_map('array_values', $linhas),
            ];

        case 'custos':
            $linhas = db_all(
                "SELECT demanda, SUM(consumo) AS consumo, SUM(despesa) AS despesa, SUM(consumo + despesa) AS total FROM (
                    SELECT COALESCE(dm.codigo, 'Sem vínculo / não atribuível') AS demanda, me.quantidade * me.custo_unitario AS consumo, 0 AS despesa
                      FROM movimentacoes_estoque me
                      JOIN consumos_producao cp ON cp.id_consumo_producao = me.id_consumo_producao
                      JOIN apontamentos_producao ap ON ap.id_apontamento = cp.id_apontamento
                      LEFT JOIN demandas dm ON dm.id_demanda = ap.id_demanda
                     WHERE me.tipo = 'CONSUMO_PRODUCAO' AND ap.data_producao >= ? AND ap.data_producao < DATE_ADD(?, INTERVAL 1 DAY)
                    UNION ALL
                    SELECT COALESCE(dm.codigo, 'Sem vínculo / não atribuível'), 0, d.valor
                      FROM despesas d LEFT JOIN demandas dm ON dm.id_demanda = d.id_demanda
                     WHERE d.data_despesa BETWEEN ? AND ?
                 ) x GROUP BY demanda ORDER BY demanda LIKE 'Sem v%', demanda",
                [$ini, $fim, $ini, $fim]
            );
            return [
                'colunas' => ['Demanda' => 'txt', 'Consumíveis' => 'moeda', 'Despesas' => 'moeda', 'Total' => 'moeda'],
                'linhas'  => array_map('array_values', $linhas),
                'totais'  => true,
            ];

        case 'despesas_prestador':
            $linhas = db_all(
                "SELECT COALESCE(p.nome, 'Sem prestador') AS prestador, p.documento, COUNT(*) AS qtd, SUM(d.valor) AS total
                   FROM despesas d LEFT JOIN prestadores p ON p.id_prestador = d.id_prestador
                  WHERE d.data_despesa BETWEEN ? AND ?
                  GROUP BY p.id_prestador, p.nome, p.documento ORDER BY total DESC",
                $periodo
            );
            return [
                'colunas' => ['Prestador' => 'txt', 'Documento' => 'txt', 'Lançamentos' => 'int', 'Total' => 'moeda'],
                'linhas'  => array_map('array_values', $linhas),
                'totais'  => true,
            ];

        case 'calibracao':
            $linhas = db_all(
                "SELECT codigo, descricao, marca, localizacao, responsavel, data_ultima_calibracao, data_proxima_calibracao,
                        laboratorio_responsavel, numero_certificado, situacao_calibracao
                   FROM vw_situacao_metrologia WHERE status_operacional <> 'INATIVO'
                  ORDER BY FIELD(situacao_calibracao,'VENCIDO','PROXIMO_DO_VENCIMENTO','EM_CALIBRACAO','VALIDO'), data_proxima_calibracao"
            );
            foreach ($linhas as &$l) { $l['situacao_calibracao'] = rotulo($l['situacao_calibracao']); }
            unset($l);
            return [
                'colunas' => ['Identificação' => 'txt', 'Descrição' => 'txt', 'Marca' => 'txt', 'Localização' => 'txt', 'Responsável' => 'txt',
                              'Última calibração' => 'data', 'Próxima calibração' => 'data', 'Laboratório' => 'txt', 'Certificado' => 'txt', 'Situação' => 'txt'],
                'linhas'  => array_map('array_values', $linhas),
            ];
    }
    return ['colunas' => [], 'linhas' => []];
}

/** Formata um valor para exibição em tela. */
function relatorio_celula($valor, string $tipo): string
{
    switch ($tipo) {
        case 'int':      return (string) (int) $valor;
        case 'num':      return fmt_num($valor);
        case 'moeda':    return fmt_moeda($valor);
        case 'data':     return fmt_data($valor);
        case 'datahora': return fmt_datahora($valor);
        default:         return (string) ($valor ?? '');
    }
}

/** Formata um valor para o Excel (números com vírgula, sem símbolo). */
function relatorio_celula_excel($valor, string $tipo): string
{
    if ($valor === null) {
        return '';
    }
    switch ($tipo) {
        case 'int':      return (string) (int) $valor;
        case 'num':      return number_format((float) $valor, 3, ',', '');
        case 'moeda':    return number_format((float) $valor, 2, ',', '');
        case 'data':     return fmt_data($valor);
        case 'datahora': return fmt_datahora($valor);
        default:
            $t = (string) $valor;
            // Evita que o Excel interprete o texto como fórmula (CSV injection).
            return preg_match('/^[=+\-@\t\r]/', $t) ? "'" . $t : $t;
    }
}

/** Soma das colunas numéricas (para a linha de totais). */
function relatorio_totais(array $rel): array
{
    $tipos = array_values($rel['colunas']);
    $tot = array_fill(0, count($tipos), null);
    foreach ($rel['linhas'] as $l) {
        foreach ($tipos as $i => $t) {
            if (in_array($t, ['num', 'moeda', 'int'], true) && $i !== 0) {
                $tot[$i] = ($tot[$i] ?? 0) + (float) $l[$i];
            }
        }
    }
    // Estoque mínimo/custo médio/qtd.prevista não fazem sentido somados.
    foreach (array_keys($rel['colunas']) as $i => $rotulo) {
        if (in_array($rotulo, ['Estoque mínimo', 'Custo médio', 'Saldo'], true)) {
            $tot[$i] = null;
        }
    }
    return $tot;
}
