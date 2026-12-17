<?php
/**
 * DASHBOARD / INÍCIO
 * Cada bloco só aparece se o perfil tiver a permissão de visualização
 * correspondente. Botões de ação só aparecem para quem pode agir
 * (o Dono vê apenas indicadores, sem botões de alteração).
 */
require __DIR__ . '/app/bootstrap.php';
$u = exigir_login();

[$ini, $fim] = filtro_periodo();
$verProducao = pode_algum(['producao.visualizar', 'producao.apontar']);
$verEstoque  = pode('estoque.visualizar');
$verDemandas = pode('demandas.visualizar');
$verCustos   = pode('despesas.visualizar');
$verMetro    = pode('metrologia.visualizar');
$graficos = [];

if ($verProducao) {
    $saldos = saldos_etapas();
    $prodDia = db_all(
        "SELECT DATE(m.data_movimentacao) AS dia,
                SUM(CASE WHEN e.ordem = 1 AND m.tipo = 'ENTRADA' THEN m.quantidade_entrada ELSE 0 END) AS t1,
                SUM(CASE WHEN e.ordem = 2 AND m.tipo = 'TRANSFERENCIA' THEN m.quantidade_entrada ELSE 0 END) AS t2,
                SUM(CASE WHEN e.ordem = 3 AND m.tipo = 'TRANSFERENCIA' THEN m.quantidade_entrada ELSE 0 END) AS t3,
                SUM(CASE WHEN e.ordem = 4 AND m.tipo = 'TRANSFERENCIA' THEN m.quantidade_entrada ELSE 0 END) AS t4
           FROM movimentacoes_etapas m JOIN etapas_producao e ON e.id_etapa = m.id_etapa_destino
          WHERE m.tipo IN ('ENTRADA','TRANSFERENCIA') AND m.data_movimentacao >= ? AND m.data_movimentacao < DATE_ADD(?, INTERVAL 1 DAY)
          GROUP BY DATE(m.data_movimentacao) ORDER BY dia",
        [$ini, $fim]
    );
    $hoje = db_one(
        "SELECT SUM(CASE WHEN e.ordem = 1 AND m.tipo = 'ENTRADA' THEN m.quantidade_entrada ELSE 0 END) AS t1,
                SUM(CASE WHEN e.ordem = 2 AND m.tipo = 'TRANSFERENCIA' THEN m.quantidade_entrada ELSE 0 END) AS t2,
                SUM(CASE WHEN e.ordem = 3 AND m.tipo = 'TRANSFERENCIA' THEN m.quantidade_entrada ELSE 0 END) AS t3,
                SUM(CASE WHEN e.ordem = 4 AND m.tipo = 'TRANSFERENCIA' THEN m.quantidade_entrada ELSE 0 END) AS t4
           FROM movimentacoes_etapas m JOIN etapas_producao e ON e.id_etapa = m.id_etapa_destino
          WHERE m.data_movimentacao >= CURDATE() AND m.data_movimentacao < CURDATE() + INTERVAL 1 DAY"
    );
    $nomesEtapas = array_values(array_column($saldos, 'nome'));
    $graficos['producao'] = [
        'rotulos' => array_map('fmt_data', array_column($prodDia, 'dia')),
        'series'  => [
            ['nome' => 'Tubos recebidos', 'dados' => array_map('floatval', array_column($prodDia, 't1'))],
            ['nome' => 'Seções', 'dados' => array_map('floatval', array_column($prodDia, 't2'))],
            ['nome' => 'Cortados long.', 'dados' => array_map('floatval', array_column($prodDia, 't3'))],
            ['nome' => 'Sacados', 'dados' => array_map('floatval', array_column($prodDia, 't4'))],
        ],
    ];
}

if ($verEstoque) {
    $estoqueBaixo = db_all('SELECT nome, unidade, saldo_calculado_historico AS saldo, estoque_minimo FROM vw_saldo_estoque WHERE ativo = 1 AND abaixo_estoque_minimo = 1 ORDER BY nome');
    $consumo = db_all(
        "SELECT c.nome, u.codigo AS un, SUM(cp.quantidade) AS qtd, SUM(cp.quantidade * COALESCE(me.custo_unitario,0)) AS custo
           FROM consumos_producao cp
           JOIN apontamentos_producao ap ON ap.id_apontamento = cp.id_apontamento
           JOIN consumiveis c ON c.id_consumivel = cp.id_consumivel
           JOIN unidades_medida u ON u.id_unidade = c.id_unidade
           LEFT JOIN movimentacoes_estoque me ON me.id_consumo_producao = cp.id_consumo_producao
          WHERE ap.data_producao >= ? AND ap.data_producao < DATE_ADD(?, INTERVAL 1 DAY)
          GROUP BY c.id_consumivel, c.nome, u.codigo ORDER BY qtd DESC LIMIT 8",
        [$ini, $fim]
    );
}

if ($verDemandas) {
    $demAndamento = (int) db_value("SELECT COUNT(*) FROM demandas WHERE status = 'EM_ANDAMENTO'");
    $demAbertas = (int) db_value("SELECT COUNT(*) FROM demandas WHERE status <> 'CONCLUIDA'");
    $demPrazo = db_all(
        "SELECT id_demanda, codigo, descricao, prazo_entrega, status, DATEDIFF(prazo_entrega, CURDATE()) AS dias
           FROM demandas WHERE status <> 'CONCLUIDA' AND prazo_entrega IS NOT NULL
            AND prazo_entrega <= DATE_ADD(CURDATE(), INTERVAL " . DIAS_ALERTA_PRAZO_DEMANDA . " DAY)
          ORDER BY prazo_entrega LIMIT 8"
    );
}

if ($verCustos) {
    $custoDespesas = (float) db_value('SELECT COALESCE(SUM(valor),0) FROM despesas WHERE data_despesa BETWEEN ? AND ?', [$ini, $fim]);
    $custoConsumo = (float) db_value(
        "SELECT COALESCE(SUM(me.quantidade * me.custo_unitario),0) FROM movimentacoes_estoque me
           JOIN consumos_producao cp ON cp.id_consumo_producao = me.id_consumo_producao
           JOIN apontamentos_producao ap ON ap.id_apontamento = cp.id_apontamento
          WHERE me.tipo = 'CONSUMO_PRODUCAO' AND ap.data_producao >= ? AND ap.data_producao < DATE_ADD(?, INTERVAL 1 DAY)",
        [$ini, $fim]
    );
    $meses = [];
    for ($i = 5; $i >= 0; $i--) {
        $m = date('Y-m', strtotime(date('Y-m-01') . " -$i months"));
        $meses[$m] = ['consumo' => 0.0, 'despesa' => 0.0];
    }
    $inicioMeses = array_key_first($meses) . '-01';
    foreach (db_all("SELECT DATE_FORMAT(data_despesa, '%Y-%m') AS m, SUM(valor) AS v FROM despesas WHERE data_despesa >= ? GROUP BY m", [$inicioMeses]) as $r) {
        if (isset($meses[$r['m']])) { $meses[$r['m']]['despesa'] = (float) $r['v']; }
    }
    foreach (db_all(
        "SELECT DATE_FORMAT(ap.data_producao, '%Y-%m') AS m, SUM(me.quantidade * me.custo_unitario) AS v
           FROM movimentacoes_estoque me JOIN consumos_producao cp ON cp.id_consumo_producao = me.id_consumo_producao
           JOIN apontamentos_producao ap ON ap.id_apontamento = cp.id_apontamento
          WHERE me.tipo = 'CONSUMO_PRODUCAO' AND ap.data_producao >= ? GROUP BY m",
        [$inicioMeses]
    ) as $r) {
        if (isset($meses[$r['m']])) { $meses[$r['m']]['consumo'] = (float) $r['v']; }
    }
    $graficos['custos'] = [
        'rotulos' => array_map(static function ($m) { return date('m/Y', strtotime($m . '-01')); }, array_keys($meses)),
        'series'  => [
            ['nome' => 'Consumíveis', 'dados' => array_column($meses, 'consumo')],
            ['nome' => 'Despesas', 'dados' => array_column($meses, 'despesa')],
        ],
    ];
}

if ($verMetro) {
    $metro = array_column(db_all("SELECT situacao_calibracao, COUNT(*) n FROM vw_situacao_metrologia WHERE status_operacional <> 'INATIVO' GROUP BY situacao_calibracao"), 'n', 'situacao_calibracao');
}
if ($verEstoque && !empty($consumo)) {
    $graficos['consumo'] = [
        'rotulos' => array_column($consumo, 'nome'),
        'unidades' => array_column($consumo, 'un'),
        'series' => [['nome' => 'Quantidade consumida', 'dados' => array_map('floatval', array_column($consumo, 'qtd'))]],
    ];
}

$pageTitle = 'Início';
$usarGraficos = true;
$scriptPagina = 'assets/js/dashboard.js';
require __DIR__ . '/layout/header.php';

function kpi(string $icone, string $cor, string $valor, string $rotulo, string $link = ''): string
{
    $h = '<div class="card h-100"><div class="card-body kpi"><div class="kpi-icon bg-soft-' . e($cor) . '"><i class="bi ' . e($icone) . '"></i></div>'
       . '<div><div class="kpi-valor">' . e($valor) . '</div><div class="kpi-rotulo">' . e($rotulo) . '</div></div></div></div>';
    return $link !== '' ? '<a class="text-decoration-none text-reset" href="' . e($link) . '">' . $h . '</a>' : $h;
}
?>
<script type="application/json" id="dados-dashboard"><?= json_encode($graficos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>

<div class="d-flex flex-wrap align-items-end gap-3 mb-4">
  <div class="me-auto">
    <h2 class="h4 mb-0">Olá, <?= e(explode(' ', $u['nome'])[0]) ?>!</h2>
    <div class="text-muted small"><?= e($u['perfil_nome']) ?> · <?= date('d/m/Y') ?></div>
  </div>
  <form class="d-flex flex-wrap gap-2 align-items-end filtros" method="get">
    <div><label class="form-label small mb-0">De</label><input type="date" class="form-control form-control-sm" name="inicio" value="<?= e($ini) ?>"></div>
    <div><label class="form-label small mb-0">Até</label><input type="date" class="form-control form-control-sm" name="fim" value="<?= e($fim) ?>"></div>
    <button class="btn btn-sm btn-outline-secondary">Aplicar período</button>
  </form>
</div>

<?php
// Atalhos de ação: somente para perfis que podem alterar dados.
$atalhos = [];
if (pode('producao.apontar')) { $atalhos[] = ['Novo apontamento', 'bi-plus-circle', 'modulos/producao/apontar.php', 'primary']; }
if (pode('estoque.movimentar')) { $atalhos[] = ['Entrada de material', 'bi-box-arrow-in-down', 'modulos/estoque/entrada.php', 'success']; }
if (pode('estoque.contagem')) { $atalhos[] = ['Contagem de estoque', 'bi-list-check', 'modulos/estoque/contagens.php', 'secondary']; }
if (pode('consumiveis.gerenciar')) { $atalhos[] = ['Novo consumível', 'bi-plus-square', 'modulos/estoque/consumivel_form.php', 'secondary']; }
if (pode('demandas.gerenciar')) { $atalhos[] = ['Nova demanda', 'bi-clipboard-plus', 'modulos/demandas/form.php', 'secondary']; }
if ($atalhos): ?>
  <div class="d-flex flex-wrap gap-2 mb-4">
    <?php foreach ($atalhos as [$t, $i, $l, $c]): ?><a class="btn btn-<?= $c ?>" href="<?= e(url($l)) ?>"><i class="bi <?= $i ?> me-1"></i><?= e($t) ?></a><?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($verProducao): ?>
  <h3 class="h6 text-uppercase text-muted mb-2">Saldo atual por etapa</h3>
  <div class="row g-3 mb-4">
    <?php $icones = ['bi-circle', 'bi-pie-chart', 'bi-scissors', 'bi-check2-square']; $cores = ['primary', 'orange', 'info', 'success']; $k = 0;
    foreach ($saldos as $s): ?>
      <div class="col-6 col-xl-3"><?= kpi($icones[$k % 4], $cores[$k % 4], fmt_num($s['saldo_calculado_historico']), $s['nome'], url('modulos/producao/index.php')) ?></div>
    <?php $k++; endforeach; ?>
  </div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <?php if ($verProducao): ?>
    <div class="col-12 col-xl-6"><div class="card h-100"><div class="card-body">
      <div class="d-flex align-items-center mb-2"><span class="kpi-icon bg-soft-primary me-2" style="width:36px;height:36px;font-size:1rem"><i class="bi bi-calendar-check"></i></span><span class="fw-semibold">Produção de hoje</span></div>
      <div class="row text-center g-2">
        <?php foreach (['t1' => 'Tubos recebidos', 't2' => 'Seções', 't3' => 'Cortados long.', 't4' => 'Sacados'] as $ch => $rot): ?>
          <div class="col-3"><div class="kpi-valor" style="font-size:1.25rem"><?= e(fmt_num($hoje[$ch] ?? 0)) ?></div><div class="kpi-rotulo"><?= e($rot) ?></div></div>
        <?php endforeach; ?>
      </div>
    </div></div></div>
  <?php endif; ?>
  <?php if ($verDemandas): ?>
    <div class="col-6 col-xl-3"><?= kpi('bi-clipboard-data', 'info', (string) $demAndamento, 'Demandas em andamento (' . $demAbertas . ' abertas)', url('modulos/demandas/index.php', ['status' => 'EM_ANDAMENTO'])) ?></div>
  <?php endif; ?>
  <?php if ($verEstoque): ?>
    <div class="col-6 col-xl-3"><?= kpi('bi-exclamation-triangle', count($estoqueBaixo) ? 'danger' : 'success', (string) count($estoqueBaixo), 'Consumíveis com estoque baixo', url('modulos/estoque/index.php', ['filtro' => 'baixo'])) ?></div>
  <?php endif; ?>
  <?php if ($verCustos): ?>
    <div class="col-6 col-xl-3"><?= kpi('bi-cash-stack', 'warning', fmt_moeda($custoDespesas + $custoConsumo), 'Custos do período', url('modulos/despesas/custos.php', ['inicio' => $ini, 'fim' => $fim])) ?></div>
  <?php endif; ?>
  <?php if ($verMetro): ?>
    <div class="col-6 col-xl-3"><?= kpi('bi-rulers', ($metro['VENCIDO'] ?? 0) ? 'danger' : 'success', (int) ($metro['VENCIDO'] ?? 0) . ' / ' . (int) ($metro['PROXIMO_DO_VENCIMENTO'] ?? 0), 'Calibrações vencidas / próximas', url('modulos/metrologia/index.php')) ?></div>
  <?php endif; ?>
</div>

<div class="row g-4 mb-4">
  <?php if ($verProducao): ?>
  <div class="col-xl-8">
    <div class="card h-100">
      <div class="card-header">Produção diária no período</div>
      <div class="card-body">
        <?php if ($prodDia): ?>
          <div class="chart-box"><canvas id="grafico-producao" aria-label="Gráfico de produção diária por etapa" role="img"></canvas></div>
          <details class="mt-2"><summary class="small text-primary">Ver dados em tabela</summary>
            <div class="table-responsive mt-2"><table class="table table-sm">
              <thead><tr><th>Dia</th><th class="text-end">Tubos recebidos</th><th class="text-end">Seções</th><th class="text-end">Cortados</th><th class="text-end">Sacados</th></tr></thead>
              <tbody><?php foreach ($prodDia as $p): ?><tr><td><?= e(fmt_data($p['dia'])) ?></td><td class="text-end"><?= e(fmt_num($p['t1'])) ?></td><td class="text-end"><?= e(fmt_num($p['t2'])) ?></td><td class="text-end"><?= e(fmt_num($p['t3'])) ?></td><td class="text-end"><?= e(fmt_num($p['t4'])) ?></td></tr><?php endforeach; ?></tbody>
            </table></div>
          </details>
        <?php else: ?><p class="text-muted text-center py-5 mb-0">Nenhuma produção registrada no período.</p><?php endif; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>
  <?php if ($verDemandas): ?>
  <div class="col-xl-4">
    <div class="card h-100">
      <div class="card-header">Demandas próximas do prazo (<?= DIAS_ALERTA_PRAZO_DEMANDA ?> dias)</div>
      <ul class="list-group list-group-flush">
        <?php foreach ($demPrazo as $d): ?>
          <li class="list-group-item d-flex justify-content-between align-items-start">
            <div class="me-2"><a class="fw-semibold" href="<?= e(url('modulos/demandas/ver.php', ['id' => $d['id_demanda']])) ?>"><?= e($d['codigo']) ?></a>
              <div class="small text-muted"><?= e(mb_strimwidth($d['descricao'], 0, 45, '…')) ?></div></div>
            <div class="text-end"><div class="small"><?= e(fmt_data($d['prazo_entrega'])) ?></div>
              <?= (int) $d['dias'] < 0 ? '<span class="badge text-bg-danger">Atrasada</span>' : '<span class="badge text-bg-warning">' . (int) $d['dias'] . ' dia(s)</span>' ?></div>
          </li>
        <?php endforeach; ?>
        <?php if (!$demPrazo): ?><li class="list-group-item text-muted">Nenhuma demanda próxima do prazo.</li><?php endif; ?>
      </ul>
    </div>
  </div>
  <?php endif; ?>
</div>

<div class="row g-4">
  <?php if ($verEstoque): ?>
  <div class="col-xl-6">
    <div class="card h-100">
      <div class="card-header">Consumo de consumíveis no período</div>
      <div class="card-body">
        <?php if ($consumo): ?><div class="chart-box"><canvas id="grafico-consumo" role="img" aria-label="Consumo por consumível"></canvas></div>
        <?php else: ?><p class="text-muted text-center py-5 mb-0">Nenhum consumo no período.</p><?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-xl-6">
    <div class="card h-100">
      <div class="card-header">Estoque baixo</div>
      <div class="table-responsive"><table class="table table-sm mb-0">
        <thead><tr><th>Consumível</th><th class="text-end">Saldo</th><th class="text-end">Mínimo</th></tr></thead>
        <tbody>
        <?php foreach ($estoqueBaixo as $b): ?><tr><td><i class="bi bi-exclamation-triangle-fill text-danger me-1"></i><?= e($b['nome']) ?></td><td class="text-end"><?= e(fmt_num($b['saldo'])) ?> <?= e($b['unidade']) ?></td><td class="text-end"><?= e(fmt_num($b['estoque_minimo'])) ?></td></tr><?php endforeach; ?>
        <?php if (!$estoqueBaixo): ?><tr><td colspan="3" class="text-muted text-center py-4"><i class="bi bi-check-circle text-success"></i> Nenhum item abaixo do mínimo.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>
  <?php endif; ?>
  <?php if ($verCustos): ?>
  <div class="col-xl-6">
    <div class="card h-100">
      <div class="card-header d-flex"><span class="me-auto">Custos dos últimos 6 meses</span><small class="text-muted fw-normal">Período: consumíveis <?= e(fmt_moeda($custoConsumo)) ?> · despesas <?= e(fmt_moeda($custoDespesas)) ?></small></div>
      <div class="card-body"><div class="chart-box"><canvas id="grafico-custos" role="img" aria-label="Custos mensais"></canvas></div></div>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php if (!$verProducao && !$verEstoque && !$verDemandas && !$verCustos && !$verMetro): ?>
  <div class="alert alert-info">Seu perfil ainda não possui módulos liberados. Procure o administrador.</div>
<?php endif; ?>
<?php require __DIR__ . '/layout/footer.php'; ?>
