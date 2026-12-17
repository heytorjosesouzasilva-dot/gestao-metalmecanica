<?php
/**
 * CONFIGURAÇÕES DO SISTEMA (tabela parametros_sistema)
 * - dias_alerta_calibracao: quantos dias antes do vencimento o instrumento
 *   aparece como "Próximo do vencimento".
 * Também permite cadastrar os LOCAIS usados em ferramentas e metrologia.
 */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('permissoes.gerenciar');

$erros = [];
if (is_post()) {
    exigir_post_valido();
    $acao = post_str('acao');
    if ($acao === 'parametros') {
        $dias = post_str('dias_alerta_calibracao', 5);
        if ($dias !== '' && (!ctype_digit($dias) || (int) $dias > 3650)) {
            $erros[] = 'Informe um número inteiro de dias entre 0 e 3650, ou deixe vazio.';
        } else {
            $antes = db_value("SELECT valor FROM parametros_sistema WHERE chave = 'dias_alerta_calibracao'");
            db_exec(
                "INSERT INTO parametros_sistema (chave, valor, descricao) VALUES ('dias_alerta_calibracao', ?, 'Quantidade de dias antes do vencimento para sinalizar PROXIMO_DO_VENCIMENTO.')
                 ON DUPLICATE KEY UPDATE valor = VALUES(valor)",
                [$dias === '' ? null : (string) (int) $dias]
            );
            auditar('ALTERAR', 'parametros_sistema', 'dias_alerta_calibracao', $antes, $dias);
            flash('success', 'Parâmetros salvos.');
            redirect('modulos/configuracoes/index.php');
        }
    }
}
$dias = db_value("SELECT valor FROM parametros_sistema WHERE chave = 'dias_alerta_calibracao'");

$pageTitle = 'Configurações';
require APP_ROOT . '/layout/header.php';
?>
<div class="row g-4">
  <div class="col-lg-6">
    <div class="card">
      <div class="card-header"><i class="bi bi-rulers me-1"></i> Metrologia</div>
      <div class="card-body">
        <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
        <form method="post">
          <?= csrf_campo() ?>
          <input type="hidden" name="acao" value="parametros">
          <label class="form-label">Dias de antecedência para alerta de calibração</label>
          <div class="input-group mb-2" style="max-width:260px">
            <input type="number" min="0" max="3650" class="form-control" name="dias_alerta_calibracao" value="<?= e($dias) ?>">
            <span class="input-group-text">dias</span>
          </div>
          <p class="small text-muted">Enquanto este valor estiver vazio, o sistema mostra apenas instrumentos <strong>vencidos</strong> (não há alerta de "próximo do vencimento").</p>
          <button class="btn btn-primary" type="submit">Salvar</button>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card">
      <div class="card-header"><i class="bi bi-geo-alt me-1"></i> Locais</div>
      <div class="card-body">
        <p class="mb-3">Os locais (almoxarifado, bancada, armário etc.) são usados nos cadastros de ferramentas e instrumentos.</p>
        <a class="btn btn-outline-primary" href="<?= e(url('modulos/ferramentas/locais.php')) ?>">Gerenciar locais</a>
      </div>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
