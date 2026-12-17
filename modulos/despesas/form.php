<?php
/**
 * DESPESAS - cadastro, edição e exclusão
 * A vinculação com demanda é OPCIONAL: só vincule quando houver informação
 * suficiente para atribuir o custo àquela demanda.
 */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('despesas.gerenciar');

$id = req_int('id');
$registro = $id ? db_one('SELECT * FROM despesas WHERE id_despesa = ?', [$id]) : null;
if ($id && !$registro) { flash('danger', 'Despesa não encontrada.'); redirect('modulos/despesas/index.php'); }
$prestadores = array_column(db_all('SELECT id_prestador, nome FROM prestadores WHERE ativo = 1 OR id_prestador = ? ORDER BY nome', [$registro['id_prestador'] ?? 0]), 'nome', 'id_prestador');
$demandas = array_column(db_all("SELECT id_demanda, CONCAT(codigo, ' - ', LEFT(descricao, 50)) n FROM demandas ORDER BY codigo"), 'n', 'id_demanda');
$dados = $registro ?: ['descricao' => '', 'valor' => '', 'data_despesa' => date('Y-m-d'), 'id_prestador' => '', 'id_demanda' => '', 'observacoes' => ''];
$erros = [];

if (is_post()) {
    exigir_post_valido();
    if (post_str('acao') === 'excluir' && $id) {
        try {
            db_exec('DELETE FROM despesas WHERE id_despesa = ?', [$id]);
            auditar('EXCLUIR', 'despesas', (string) $id, $registro);
            flash('success', 'Despesa excluída.');
        } catch (Throwable $e) {
            flash('danger', db_erro_amigavel($e));
        }
        redirect('modulos/despesas/index.php');
    }
    $valor = parse_decimal(post_str('valor', 30));
    $dados = [
        'descricao'    => post_str('descricao', 255),
        'valor'        => $valor,
        'data_despesa' => post_str('data_despesa', 10),
        'id_prestador' => post_id_opcional('id_prestador'),
        'id_demanda'   => post_id_opcional('id_demanda'),
        'observacoes'  => post_str('observacoes', 5000),
    ];
    if ($dados['descricao'] === '') { $erros[] = 'Informe a descrição.'; }
    if ($valor === null || $valor < 0) { $erros[] = 'Valor inválido.'; }
    if (!data_valida($dados['data_despesa'])) { $erros[] = 'Data inválida.'; }
    if ($dados['id_prestador'] !== null && !isset($prestadores[$dados['id_prestador']])) { $erros[] = 'Prestador inválido.'; }
    if ($dados['id_demanda'] !== null && !isset($demandas[$dados['id_demanda']])) { $erros[] = 'Demanda inválida.'; }
    if (!$erros) {
        $p = [$dados['descricao'], round($valor, 2), $dados['data_despesa'], $dados['id_prestador'], $dados['id_demanda'], $dados['observacoes'] ?: null];
        try {
            if ($id) {
                $p[] = $id;
                db_exec('UPDATE despesas SET descricao=?, valor=?, data_despesa=?, id_prestador=?, id_demanda=?, observacoes=? WHERE id_despesa=?', $p);
                auditar('ALTERAR', 'despesas', (string) $id, $registro, $dados);
            } else {
                $p[] = id_usuario();
                db_exec('INSERT INTO despesas (descricao, valor, data_despesa, id_prestador, id_demanda, observacoes, id_registrado_por) VALUES (?,?,?,?,?,?,?)', $p);
                auditar('INCLUIR', 'despesas', (string) db()->lastInsertId(), null, $dados);
            }
            flash('success', 'Despesa salva.');
            redirect('modulos/despesas/index.php');
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$pageTitle = $registro ? 'Editar despesa' : 'Nova despesa';
require APP_ROOT . '/layout/header.php';
?>
<div class="card" style="max-width:860px">
  <div class="card-header"><?= e($pageTitle) ?></div>
  <div class="card-body">
    <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" novalidate>
      <?= csrf_campo() ?>
      <div class="row g-3">
        <div class="col-md-8"><label class="form-label required">Descrição</label><input class="form-control" name="descricao" value="<?= e($dados['descricao']) ?>" maxlength="255"></div>
        <div class="col-md-4"><label class="form-label required">Valor (R$)</label><input class="form-control" name="valor" value="<?= e(is_numeric($dados['valor']) ? number_format((float) $dados['valor'], 2, ',', '.') : $dados['valor']) ?>" inputmode="decimal"></div>
        <div class="col-md-4"><label class="form-label required">Data</label><input type="date" class="form-control" name="data_despesa" value="<?= e($dados['data_despesa']) ?>"></div>
        <div class="col-md-8"><label class="form-label">Prestador</label><select class="form-select" name="id_prestador"><?= opcoes($prestadores, $dados['id_prestador'], 'Sem prestador') ?></select></div>
        <div class="col-12"><label class="form-label">Demanda <small class="text-muted">(somente se o custo for comprovadamente desta demanda)</small></label>
          <select class="form-select" name="id_demanda"><?= opcoes($demandas, $dados['id_demanda'], 'Sem vínculo com demanda') ?></select></div>
        <div class="col-12"><label class="form-label">Observações</label><textarea class="form-control" name="observacoes" rows="2"><?= e($dados['observacoes']) ?></textarea></div>
      </div>
      <div class="mt-4 d-flex gap-2">
        <button class="btn btn-primary" type="submit">Salvar</button>
        <a class="btn btn-outline-secondary" href="<?= e(url('modulos/despesas/index.php')) ?>">Cancelar</a>
      </div>
    </form>
    <?php if ($registro): ?>
      <form method="post" class="mt-3 border-top pt-3">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="excluir">
        <button class="btn btn-sm btn-outline-danger" type="submit" data-confirmar="Excluir esta despesa definitivamente?"><i class="bi bi-trash"></i> Excluir despesa</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
