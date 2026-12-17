<?php
/**
 * CONSUMÍVEIS - cadastro e edição
 * O custo médio NÃO é digitado: ele é recalculado pelo banco a cada entrada.
 * O saldo também não é digitado: só muda por movimentações (entrada, consumo, ajuste).
 */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('consumiveis.gerenciar');

$id = req_int('id');
$registro = $id ? db_one('SELECT * FROM consumiveis WHERE id_consumivel = ?', [$id]) : null;
if ($id && !$registro) { flash('danger', 'Consumível não encontrado.'); redirect('modulos/estoque/index.php'); }
$unidades = array_column(db_all("SELECT id_unidade, CONCAT(codigo, ' - ', nome) AS n FROM unidades_medida ORDER BY codigo"), 'n', 'id_unidade');
$dados = $registro ?: ['codigo' => '', 'nome' => '', 'id_unidade' => '', 'estoque_minimo' => '0', 'ativo' => 1, 'observacoes' => ''];
$erros = [];

if (is_post()) {
    exigir_post_valido();
    $min = parse_decimal(post_str('estoque_minimo'));
    $dados = [
        'codigo'         => post_str('codigo', 60),
        'nome'           => post_str('nome', 150),
        'id_unidade'     => req_int('id_unidade', 'POST'),
        'estoque_minimo' => $min,
        'ativo'          => isset($_POST['ativo']) ? 1 : 0,
        'observacoes'    => post_str('observacoes', 5000),
    ];
    if ($dados['nome'] === '') { $erros[] = 'Informe o nome.'; }
    if (!isset($unidades[$dados['id_unidade']])) { $erros[] = 'Selecione a unidade de medida.'; }
    if ($min === null || $min < 0) { $erros[] = 'Estoque mínimo inválido.'; }
    if ($dados['codigo'] !== '' && db_value('SELECT COUNT(*) FROM consumiveis WHERE codigo = ? AND id_consumivel <> ?', [$dados['codigo'], $id])) { $erros[] = 'Já existe um consumível com este código.'; }

    if (!$erros) {
        $p = [$dados['codigo'] ?: null, $dados['nome'], $dados['id_unidade'], $min, $dados['ativo'], $dados['observacoes'] ?: null];
        try {
            if ($id) {
                $p[] = $id;
                db_exec('UPDATE consumiveis SET codigo=?, nome=?, id_unidade=?, estoque_minimo=?, ativo=?, observacoes=? WHERE id_consumivel=?', $p);
                auditar('ALTERAR', 'consumiveis', (string) $id, $registro, $dados);
            } else {
                // O trigger trg_consumiveis_ai cria o registro de saldo (zero).
                db_exec('INSERT INTO consumiveis (codigo, nome, id_unidade, estoque_minimo, ativo, observacoes) VALUES (?,?,?,?,?,?)', $p);
                $id = (int) db()->lastInsertId();
                auditar('INCLUIR', 'consumiveis', (string) $id, null, $dados);
            }
            flash('success', 'Consumível salvo.');
            redirect('modulos/estoque/index.php');
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$pageTitle = $registro ? 'Editar consumível' : 'Novo consumível';
require APP_ROOT . '/layout/header.php';
?>
<div class="card" style="max-width:820px">
  <div class="card-header"><?= e($pageTitle) ?></div>
  <div class="card-body">
    <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" novalidate>
      <?= csrf_campo() ?>
      <div class="row g-3">
        <div class="col-md-4"><label class="form-label">Código</label><input class="form-control" name="codigo" value="<?= e($dados['codigo']) ?>" maxlength="60"></div>
        <div class="col-md-8"><label class="form-label required">Nome</label><input class="form-control" name="nome" value="<?= e($dados['nome']) ?>" maxlength="150" required></div>
        <div class="col-md-4"><label class="form-label required">Unidade</label><select class="form-select" name="id_unidade"><?= opcoes($unidades, $dados['id_unidade'], 'Selecione...') ?></select></div>
        <div class="col-md-4"><label class="form-label required">Estoque mínimo</label><input class="form-control" name="estoque_minimo" value="<?= e(is_numeric($dados['estoque_minimo']) ? fmt_num($dados['estoque_minimo']) : $dados['estoque_minimo']) ?>" inputmode="decimal"></div>
        <?php if ($registro): ?>
          <div class="col-md-4"><label class="form-label">Custo médio (calculado)</label><input class="form-control" value="<?= e(fmt_moeda($registro['custo_medio'])) ?>" disabled></div>
        <?php endif; ?>
        <div class="col-12"><label class="form-label">Observações</label><textarea class="form-control" name="observacoes" rows="2"><?= e($dados['observacoes']) ?></textarea></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="ativo" name="ativo" <?= $dados['ativo'] ? 'checked' : '' ?>><label class="form-check-label" for="ativo">Ativo</label></div></div>
      </div>
      <div class="mt-4 d-flex gap-2">
        <button class="btn btn-primary" type="submit">Salvar</button>
        <a class="btn btn-outline-secondary" href="<?= e(url('modulos/estoque/index.php')) ?>">Cancelar</a>
      </div>
    </form>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
