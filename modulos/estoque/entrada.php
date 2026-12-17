<?php
/** ESTOQUE - ENTRADA DE MATERIAIS (compra ou recebimento) */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('estoque.movimentar');

$consumiveis = consumiveis_com_saldo();
$lista = [];
foreach ($consumiveis as $c) { $lista[$c['id_consumivel']] = $c['nome'] . ' (' . fmt_num($c['saldo']) . ' ' . $c['unidade'] . ')'; }
$dados = ['id_consumivel' => req_int('consumivel'), 'tipo' => 'ENTRADA_COMPRA', 'quantidade' => '', 'custo_unitario' => '', 'documento_referencia' => '', 'data_movimentacao' => valor_datetime_local(), 'observacoes' => ''];
$erros = [];

if (is_post()) {
    exigir_post_valido();
    if (!nonce_consumir('entrada_estoque')) {
        flash('warning', 'Esta entrada já foi registrada (envio duplicado bloqueado).');
        redirect('modulos/estoque/historico.php');
    }
    $dados = [
        'id_consumivel'        => req_int('id_consumivel', 'POST'),
        'tipo'                 => post_str('tipo', 30),
        'quantidade'           => post_str('quantidade', 30),
        'custo_unitario'       => post_str('custo_unitario', 30),
        'documento_referencia' => post_str('documento_referencia', 100),
        'data_movimentacao'    => post_str('data_movimentacao', 20),
        'observacoes'          => post_str('observacoes', 5000),
    ];
    $q = parse_decimal($dados['quantidade']);
    $custo = parse_decimal($dados['custo_unitario']);
    $data = datahora_valida($dados['data_movimentacao']);
    if (!isset($consumiveis[$dados['id_consumivel']])) { $erros[] = 'Selecione um consumível ativo.'; }
    if (!em_lista($dados['tipo'], TIPOS_ENTRADA_ESTOQUE)) { $erros[] = 'Tipo de entrada inválido.'; }
    if ($q === null || $q <= 0) { $erros[] = 'Quantidade deve ser maior que zero.'; }
    if ($custo === null || $custo < 0) { $erros[] = 'Informe o custo unitário (zero ou maior).'; }
    if ($data === null || strtotime($data) > time() + 3600) { $erros[] = 'Data da entrada inválida ou futura.'; }

    if (!$erros) {
        try {
            db_exec(
                'INSERT INTO movimentacoes_estoque (id_consumivel, tipo, quantidade, custo_unitario, id_responsavel, documento_referencia, observacoes, data_movimentacao)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$dados['id_consumivel'], $dados['tipo'], round($q, 3), round($custo, 4), id_usuario(), $dados['documento_referencia'] ?: null, $dados['observacoes'] ?: null, $data]
            );
            $idMov = db()->lastInsertId();
            auditar('INCLUIR', 'movimentacoes_estoque', (string) $idMov, null, $dados);
            flash('success', 'Entrada registrada. Saldo e custo médio atualizados.');
            redirect('modulos/estoque/entrada.php');
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$pageTitle = 'Entrada de materiais';
require APP_ROOT . '/layout/header.php';
?>
<div class="card" style="max-width:860px">
  <div class="card-header"><i class="bi bi-box-arrow-in-down me-1"></i> Registrar entrada no estoque</div>
  <div class="card-body">
    <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" novalidate>
      <?= csrf_campo() ?><?= nonce_campo('entrada_estoque') ?>
      <div class="row g-3">
        <div class="col-md-8"><label class="form-label required">Consumível</label><select class="form-select" name="id_consumivel"><?= opcoes($lista, $dados['id_consumivel'], 'Selecione...') ?></select></div>
        <div class="col-md-4"><label class="form-label required">Tipo</label><select class="form-select" name="tipo"><?= opcoes(opcoes_enum(TIPOS_ENTRADA_ESTOQUE), $dados['tipo']) ?></select></div>
        <div class="col-md-4"><label class="form-label required">Quantidade</label><input class="form-control" name="quantidade" value="<?= e($dados['quantidade']) ?>" inputmode="decimal"></div>
        <div class="col-md-4"><label class="form-label required">Custo unitário (R$)</label><input class="form-control" name="custo_unitario" value="<?= e($dados['custo_unitario']) ?>" inputmode="decimal"></div>
        <div class="col-md-4"><label class="form-label required">Data/hora</label><input type="datetime-local" class="form-control" name="data_movimentacao" value="<?= e($dados['data_movimentacao']) ?>"></div>
        <div class="col-md-6"><label class="form-label">Documento (NF, pedido...)</label><input class="form-control" name="documento_referencia" value="<?= e($dados['documento_referencia']) ?>" maxlength="100"></div>
        <div class="col-12"><label class="form-label">Observações</label><textarea class="form-control" name="observacoes" rows="2"><?= e($dados['observacoes']) ?></textarea></div>
      </div>
      <div class="mt-4 d-flex gap-2">
        <button class="btn btn-success" type="submit"><i class="bi bi-check-lg"></i> Registrar entrada</button>
        <a class="btn btn-outline-secondary" href="<?= e(url('modulos/estoque/index.php')) ?>">Voltar</a>
      </div>
    </form>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
