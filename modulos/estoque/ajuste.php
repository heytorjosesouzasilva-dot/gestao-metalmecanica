<?php
/**
 * ESTOQUE - AJUSTE JUSTIFICADO (entrada ou saída)
 * Não existe devolução de consumíveis: correções são feitas somente por ajuste.
 */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('estoque.movimentar');

$consumiveis = consumiveis_com_saldo();
$lista = [];
foreach ($consumiveis as $c) { $lista[$c['id_consumivel']] = $c['nome'] . ' (' . fmt_num($c['saldo']) . ' ' . $c['unidade'] . ')'; }
$dados = ['id_consumivel' => req_int('consumivel'), 'tipo' => 'AJUSTE_SAIDA', 'quantidade' => '', 'justificativa' => '', 'observacoes' => ''];
$erros = [];

if (is_post()) {
    exigir_post_valido();
    if (!nonce_consumir('ajuste_estoque')) {
        flash('warning', 'Este ajuste já foi registrado (envio duplicado bloqueado).');
        redirect('modulos/estoque/historico.php');
    }
    $dados = [
        'id_consumivel' => req_int('id_consumivel', 'POST'),
        'tipo'          => post_str('tipo', 20),
        'quantidade'    => post_str('quantidade', 30),
        'justificativa' => post_str('justificativa', 500),
        'observacoes'   => post_str('observacoes', 5000),
    ];
    $q = parse_decimal($dados['quantidade']);
    if (!isset($consumiveis[$dados['id_consumivel']])) { $erros[] = 'Selecione um consumível ativo.'; }
    if (!em_lista($dados['tipo'], ['AJUSTE_ENTRADA', 'AJUSTE_SAIDA'])) { $erros[] = 'Tipo de ajuste inválido.'; }
    if ($q === null || $q <= 0) { $erros[] = 'Quantidade deve ser maior que zero.'; }
    if (mb_strlen($dados['justificativa']) < 10) { $erros[] = 'A justificativa é obrigatória (mínimo 10 caracteres).'; }

    if (!$erros) {
        try {
            // O trigger do banco bloqueia saída maior que o saldo.
            db_exec(
                'INSERT INTO movimentacoes_estoque (id_consumivel, tipo, quantidade, id_responsavel, justificativa, observacoes) VALUES (?, ?, ?, ?, ?, ?)',
                [$dados['id_consumivel'], $dados['tipo'], round($q, 3), id_usuario(), $dados['justificativa'], $dados['observacoes'] ?: null]
            );
            auditar('AJUSTE', 'movimentacoes_estoque', (string) db()->lastInsertId(), null, $dados);
            flash('success', 'Ajuste registrado.');
            redirect('modulos/estoque/index.php');
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$pageTitle = 'Ajuste justificado de estoque';
require APP_ROOT . '/layout/header.php';
?>
<div class="card" style="max-width:820px">
  <div class="card-header"><i class="bi bi-sliders me-1"></i> Ajuste de estoque</div>
  <div class="card-body">
    <div class="alert alert-info small"><i class="bi bi-info-circle"></i> Para divergências encontradas em inventário, prefira usar a <a href="<?= e(url('modulos/estoque/contagens.php')) ?>">Contagem de estoque</a>, que registra o saldo do sistema, a quantidade física e a diferença.</div>
    <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" novalidate>
      <?= csrf_campo() ?><?= nonce_campo('ajuste_estoque') ?>
      <div class="row g-3">
        <div class="col-md-7"><label class="form-label required">Consumível</label><select class="form-select" name="id_consumivel"><?= opcoes($lista, $dados['id_consumivel'], 'Selecione...') ?></select></div>
        <div class="col-md-3"><label class="form-label required">Tipo</label><select class="form-select" name="tipo"><?= opcoes(['AJUSTE_SAIDA' => 'Saída (reduz)', 'AJUSTE_ENTRADA' => 'Entrada (aumenta)'], $dados['tipo']) ?></select></div>
        <div class="col-md-2"><label class="form-label required">Quantidade</label><input class="form-control" name="quantidade" value="<?= e($dados['quantidade']) ?>" inputmode="decimal"></div>
        <div class="col-12"><label class="form-label required">Justificativa</label><textarea class="form-control" name="justificativa" rows="2" maxlength="500"><?= e($dados['justificativa']) ?></textarea></div>
        <div class="col-12"><label class="form-label">Observações</label><textarea class="form-control" name="observacoes" rows="2"><?= e($dados['observacoes']) ?></textarea></div>
      </div>
      <div class="mt-4 d-flex gap-2">
        <button class="btn btn-warning" type="submit" data-confirmar="Confirma o ajuste de estoque?">Registrar ajuste</button>
        <a class="btn btn-outline-secondary" href="<?= e(url('modulos/estoque/index.php')) ?>">Voltar</a>
      </div>
    </form>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
