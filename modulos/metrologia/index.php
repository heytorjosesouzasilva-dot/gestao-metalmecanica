<?php
/** METROLOGIA - instrumentos e situação de calibração com alertas visuais */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('metrologia.visualizar');

$busca = get_str('busca', 100);
$situacao = get_str('situacao', 30);
$where = 'WHERE 1=1';
$params = [];
if ($busca !== '') { $where .= ' AND (v.codigo LIKE ? OR v.descricao LIKE ? OR v.marca LIKE ?)'; array_push($params, "%$busca%", "%$busca%", "%$busca%"); }
if (em_lista($situacao, ['VENCIDO', 'PROXIMO_DO_VENCIMENTO', 'VALIDO', 'EM_CALIBRACAO'])) { $where .= ' AND v.situacao_calibracao = ?'; $params[] = $situacao; }
if (get_str('inativos', 1) !== '1') { $where .= " AND v.status_operacional <> 'INATIVO'"; }

$instrumentos = db_all("SELECT v.*, DATEDIFF(v.data_proxima_calibracao, CURDATE()) AS dias FROM vw_situacao_metrologia v $where
                        ORDER BY FIELD(v.situacao_calibracao,'VENCIDO','PROXIMO_DO_VENCIMENTO','EM_CALIBRACAO','VALIDO'), v.data_proxima_calibracao, v.codigo", $params);
$contagem = array_column(db_all("SELECT situacao_calibracao, COUNT(*) n FROM vw_situacao_metrologia WHERE status_operacional <> 'INATIVO' GROUP BY situacao_calibracao"), 'n', 'situacao_calibracao');
$diasAlerta = db_value("SELECT valor FROM parametros_sistema WHERE chave = 'dias_alerta_calibracao'");

$pageTitle = 'Metrologia';
require APP_ROOT . '/layout/header.php';
?>
<div class="row g-3 mb-3">
  <?php foreach (['VENCIDO' => ['bi-x-octagon', 'danger'], 'PROXIMO_DO_VENCIMENTO' => ['bi-hourglass-split', 'warning'], 'EM_CALIBRACAO' => ['bi-arrow-repeat', 'info'], 'VALIDO' => ['bi-check-circle', 'success']] as $sit => [$ic, $cor]): ?>
    <div class="col-6 col-lg-3"><a class="text-decoration-none text-reset" href="?situacao=<?= $sit ?>"><div class="card"><div class="card-body kpi">
      <div class="kpi-icon bg-soft-<?= $cor ?>"><i class="bi <?= $ic ?>"></i></div>
      <div><div class="kpi-valor"><?= (int) ($contagem[$sit] ?? 0) ?></div><div class="kpi-rotulo"><?= e(rotulo($sit)) ?></div></div>
    </div></div></a></div>
  <?php endforeach; ?>
</div>
<?php if ($diasAlerta === null): ?>
  <div class="alert alert-secondary small"><i class="bi bi-info-circle"></i> O prazo de alerta "próximo do vencimento" ainda não foi definido.
    <?php if (pode('permissoes.gerenciar')): ?><a href="<?= e(url('modulos/configuracoes/index.php')) ?>">Definir agora</a>.<?php else: ?>Solicite ao administrador.<?php endif; ?></div>
<?php endif; ?>

<div class="card">
  <div class="card-header d-flex align-items-center"><span class="me-auto">Instrumentos de medição</span>
    <?php if (pode('metrologia.gerenciar')): ?><a class="btn btn-primary btn-sm" href="<?= e(url('modulos/metrologia/form.php')) ?>"><i class="bi bi-plus-lg"></i> Novo instrumento</a><?php endif; ?></div>
  <div class="card-body">
    <form class="row g-2 mb-3 filtros" method="get">
      <div class="col-md-5"><input class="form-control" name="busca" value="<?= e($busca) ?>" placeholder="Código, descrição ou marca"></div>
      <div class="col-md-3"><select class="form-select" name="situacao"><?= opcoes(opcoes_enum(['VENCIDO', 'PROXIMO_DO_VENCIMENTO', 'EM_CALIBRACAO', 'VALIDO']), $situacao, 'Todas as situações') ?></select></div>
      <div class="col-md-2"><div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="inativos" value="1" id="inat" <?= get_str('inativos', 1) === '1' ? 'checked' : '' ?>><label class="form-check-label" for="inat">Incluir inativos</label></div></div>
      <div class="col-md-2"><button class="btn btn-outline-secondary w-100"><i class="bi bi-search"></i> Filtrar</button></div>
    </form>
    <div class="table-responsive">
      <table class="table table-hover">
        <thead><tr><th>Identificação</th><th>Descrição</th><th>Marca</th><th>Localização</th><th>Responsável</th><th>Última calibração</th><th>Próxima calibração</th><th>Laboratório</th><th>Certificado</th><th>Situação</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($instrumentos as $i):
          $linha = $i['situacao_calibracao'] === 'VENCIDO' ? 'table-danger' : ($i['situacao_calibracao'] === 'PROXIMO_DO_VENCIMENTO' ? 'table-warning' : ''); ?>
          <tr class="<?= $linha ?>">
            <td class="fw-semibold"><?= e($i['codigo']) ?></td>
            <td><?= e($i['descricao']) ?></td>
            <td><?= e($i['marca'] ?? '-') ?></td>
            <td><?= e($i['localizacao'] ?? '-') ?></td>
            <td><?= e($i['responsavel'] ?? '-') ?></td>
            <td><?= e(fmt_data($i['data_ultima_calibracao'])) ?></td>
            <td class="text-nowrap"><?= e(fmt_data($i['data_proxima_calibracao'])) ?>
              <?php if ($i['dias'] !== null): ?><div class="small <?= (int) $i['dias'] < 0 ? 'text-danger' : 'text-muted' ?>"><?= (int) $i['dias'] < 0 ? 'vencido há ' . abs((int) $i['dias']) . ' dia(s)' : 'em ' . (int) $i['dias'] . ' dia(s)' ?></div><?php endif; ?></td>
            <td><?= e($i['laboratorio_responsavel'] ?? '-') ?></td>
            <td><?= e($i['numero_certificado'] ?? '-') ?></td>
            <td><?= badge($i['situacao_calibracao']) ?><?= $i['status_operacional'] === 'INATIVO' ? ' <span class="badge text-bg-secondary">Inativo</span>' : '' ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('modulos/metrologia/ver.php', ['id' => $i['id_instrumento']])) ?>"><i class="bi bi-eye"></i></a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$instrumentos): ?><tr><td colspan="11" class="text-center text-muted py-4">Nenhum instrumento encontrado.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <p class="small text-muted mb-0">Instrumentos sem nenhuma calibração registrada aparecem como <strong>Vencido</strong>.</p>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
