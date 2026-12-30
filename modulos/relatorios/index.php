<?php
/**
 * RELATÓRIOS
 * - Tela: tabela com filtros.
 * - PDF: versão para impressão (use "Salvar como PDF" na janela de impressão).
 * - Excel: arquivo CSV (separador ;) que abre direto no Excel.
 */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('relatorios.visualizar');

$lista = array_filter(relatorios_disponiveis(), static function ($r) { return pode($r[1]); });
$tipo = get_str('tipo', 40);
if ($tipo !== '' && !isset($lista[$tipo])) {
    exigir_permissao('__relatorio_sem_permissao__'); // mostra a tela 403
}
[$ini, $fim] = filtro_periodo();
$formato = get_str('formato', 10);

$rel = $tipo !== '' ? relatorio_dados($tipo, $ini, $fim) : null;
$titulo = $tipo !== '' ? $lista[$tipo][0] : '';
$subtitulo = $tipo !== '' && relatorio_usa_periodo($tipo) ? 'Período: ' . fmt_data($ini) . ' a ' . fmt_data($fim) : 'Posição em ' . date('d/m/Y H:i');

if ($rel && $formato === 'excel') {
    auditar('EXPORTAR', 'relatorios', $tipo, null, null, 'Excel ' . $subtitulo);
    $arquivo = $tipo . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $arquivo . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM para o Excel reconhecer UTF-8
    fputcsv($out, [$titulo . ' - ' . $subtitulo], ';');
    fputcsv($out, array_keys($rel['colunas']), ';');
    $tipos = array_values($rel['colunas']);
    foreach ($rel['linhas'] as $l) {
        $linha = [];
        foreach ($l as $i => $v) { $linha[] = relatorio_celula_excel($v, $tipos[$i]); }
        fputcsv($out, $linha, ';');
    }
    if (!empty($rel['totais'])) {
        $tot = relatorio_totais($rel);
        $tot[0] = 'TOTAL';
        $linha = [];
        foreach ($tot as $i => $v) { $linha[] = $i === 0 ? $v : relatorio_celula_excel($v, $tipos[$i]); }
        fputcsv($out, $linha, ';');
    }
    fclose($out);
    exit;
}

$pageTitle = $titulo ?: 'Relatórios';
require APP_ROOT . '/layout/header.php';
?>
<?php if (!$rel): ?>
  <div class="row g-3">
    <?php foreach ($lista as $chave => [$nome, $perm, $icone]): ?>
      <div class="col-sm-6 col-lg-4">
        <a class="card h-100 text-decoration-none text-reset" href="?tipo=<?= e($chave) ?>">
          <div class="card-body kpi"><div class="kpi-icon bg-soft-orange"><i class="bi <?= e($icone) ?>"></i></div><div class="fw-semibold"><?= e($nome) ?></div></div>
        </a>
      </div>
    <?php endforeach; ?>
  </div>
<?php else: ?>
  <div class="card mb-3 no-print"><div class="card-body">
    <form class="row g-2 align-items-end filtros" method="get">
      <input type="hidden" name="tipo" value="<?= e($tipo) ?>">
      <?php if (relatorio_usa_periodo($tipo)): ?>
        <div class="col-md-3"><label class="form-label">De</label><input type="date" class="form-control" name="inicio" value="<?= e($ini) ?>"></div>
        <div class="col-md-3"><label class="form-label">Até</label><input type="date" class="form-control" name="fim" value="<?= e($fim) ?>"></div>
        <div class="col-md-2"><button class="btn btn-outline-secondary w-100"><i class="bi bi-funnel"></i> Aplicar</button></div>
      <?php endif; ?>
      <div class="col-md-4 ms-auto d-flex gap-2 justify-content-md-end">
        <a class="btn btn-outline-danger" href="?<?= e(http_build_query(['tipo' => $tipo, 'inicio' => $ini, 'fim' => $fim, 'formato' => 'imprimir'])) ?>" target="_blank"><i class="bi bi-file-earmark-pdf"></i> PDF / Imprimir</a>
        <a class="btn btn-outline-success" href="?<?= e(http_build_query(['tipo' => $tipo, 'inicio' => $ini, 'fim' => $fim, 'formato' => 'excel'])) ?>"><i class="bi bi-file-earmark-excel"></i> Excel</a>
      </div>
    </form>
  </div></div>

  <div class="card">
    <div class="card-body">
      <div class="d-flex mb-3">
        <div class="me-auto"><h2 class="h5 mb-0"><?= e($titulo) ?></h2><div class="text-muted small"><?= e($subtitulo) ?></div></div>
        <div class="text-muted small text-end d-none d-print-block"><?= e($GLOBALS['CONFIG']['app']['nome']) ?><br>Emitido por <?= e(usuario_atual()['nome']) ?> em <?= date('d/m/Y H:i') ?></div>
      </div>
      <div class="table-responsive">
        <table class="table table-sm table-striped table-bordered">
          <thead><tr><?php foreach ($rel['colunas'] as $rotulo => $t): ?><th class="<?= in_array($t, ['num', 'moeda', 'int'], true) ? 'text-end' : '' ?>"><?= e($rotulo) ?></th><?php endforeach; ?></tr></thead>
          <tbody>
          <?php $tipos = array_values($rel['colunas']); foreach ($rel['linhas'] as $l): ?>
            <tr><?php foreach ($l as $i => $v): ?><td class="<?= in_array($tipos[$i], ['num', 'moeda', 'int'], true) ? 'text-end' : '' ?>"><?= e(relatorio_celula($v, $tipos[$i])) ?></td><?php endforeach; ?></tr>
          <?php endforeach; ?>
          <?php if (!$rel['linhas']): ?><tr><td colspan="<?= count($rel['colunas']) ?>" class="text-center text-muted py-4">Nenhum dado encontrado para os filtros.</td></tr><?php endif; ?>
          </tbody>
          <?php if (!empty($rel['totais']) && $rel['linhas']): $tot = relatorio_totais($rel); ?>
            <tfoot><tr class="fw-bold"><?php foreach ($tot as $i => $v): ?><td class="<?= $i > 0 ? 'text-end' : '' ?>"><?= $i === 0 ? 'TOTAL' : ($v === null ? '' : e(relatorio_celula($v, $tipos[$i]))) ?></td><?php endforeach; ?></tr></tfoot>
          <?php endif; ?>
        </table>
      </div>
      <div class="small text-muted"><?= count($rel['linhas']) ?> linha(s).</div>
    </div>
  </div>
  <a class="btn btn-outline-secondary mt-3 no-print" href="<?= e(url('modulos/relatorios/index.php')) ?>"><i class="bi bi-arrow-left"></i> Todos os relatórios</a>
  <?php if ($formato === 'imprimir'): ?><script>window.addEventListener('load', function () { if (window.AndroidApp && window.AndroidApp.imprimir) { window.AndroidApp.imprimir(); } else { window.print(); } });</script><?php endif; ?>
<?php endif; ?>
<?php require APP_ROOT . '/layout/footer.php'; ?>
