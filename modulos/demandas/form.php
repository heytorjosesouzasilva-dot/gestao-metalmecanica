<?php
/** DEMANDAS - cadastro e edição */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('demandas.gerenciar');

$id = req_int('id');
$registro = $id ? db_one('SELECT * FROM demandas WHERE id_demanda = ?', [$id]) : null;
if ($id && !$registro) {
    flash('danger', 'Demanda não encontrada.');
    redirect('modulos/demandas/index.php');
}
$dados = $registro ?: [
    'codigo' => '', 'descricao' => '', 'quantidade_tubos_prevista' => '',
    'data_recebimento' => date('Y-m-d'), 'prazo_entrega' => '', 'status' => 'RECEBIDA', 'observacoes' => '',
];
$erros = [];

if (is_post()) {
    exigir_post_valido();
    $qtd = parse_decimal(post_str('quantidade_tubos_prevista'));
    $dados = [
        'codigo'                    => post_str('codigo', 60),
        'descricao'                 => post_str('descricao', 5000),
        'quantidade_tubos_prevista' => $qtd,
        'data_recebimento'          => post_str('data_recebimento', 10),
        'prazo_entrega'             => post_str('prazo_entrega', 10),
        'status'                    => post_str('status', 20),
        'observacoes'               => post_str('observacoes', 5000),
    ];
    if ($dados['codigo'] === '') { $erros[] = 'Informe o código/identificador da demanda.'; }
    if ($dados['descricao'] === '') { $erros[] = 'Informe a descrição.'; }
    if ($qtd === null || $qtd < 0) { $erros[] = 'Quantidade prevista inválida.'; }
    if (!data_valida($dados['data_recebimento'])) { $erros[] = 'Data de recebimento inválida.'; }
    if ($dados['prazo_entrega'] !== '' && !data_valida($dados['prazo_entrega'])) { $erros[] = 'Prazo de entrega inválido.'; }
    if (!$erros && $dados['prazo_entrega'] !== '' && $dados['prazo_entrega'] < $dados['data_recebimento']) { $erros[] = 'O prazo de entrega não pode ser anterior ao recebimento.'; }
    if (!em_lista($dados['status'], STATUS_DEMANDA)) { $erros[] = 'Situação inválida.'; }
    if (db_value('SELECT COUNT(*) FROM demandas WHERE codigo = ? AND id_demanda <> ?', [$dados['codigo'], $id])) { $erros[] = 'Já existe uma demanda com este código.'; }

    if (!$erros) {
        $p = [
            $dados['codigo'], $dados['descricao'], $qtd, $dados['data_recebimento'],
            $dados['prazo_entrega'] ?: null, $dados['status'], $dados['observacoes'] ?: null,
        ];
        try {
            if ($id) {
                $p[] = $id;
                db_exec('UPDATE demandas SET codigo=?, descricao=?, quantidade_tubos_prevista=?, data_recebimento=?, prazo_entrega=?, status=?, observacoes=? WHERE id_demanda=?', $p);
                auditar('ALTERAR', 'demandas', (string) $id, $registro, $dados);
            } else {
                $p[] = id_usuario();
                db_exec('INSERT INTO demandas (codigo, descricao, quantidade_tubos_prevista, data_recebimento, prazo_entrega, status, observacoes, criado_por) VALUES (?,?,?,?,?,?,?,?)', $p);
                $id = (int) db()->lastInsertId();
                auditar('INCLUIR', 'demandas', (string) $id, null, $dados);
            }
            flash('success', 'Demanda salva.');
            redirect('modulos/demandas/ver.php?id=' . $id);
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$pageTitle = $registro ? 'Editar demanda ' . $registro['codigo'] : 'Nova demanda';
require APP_ROOT . '/layout/header.php';
?>
<div class="card" style="max-width:900px">
  <div class="card-header"><?= e($pageTitle) ?></div>
  <div class="card-body">
    <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" novalidate>
      <?= csrf_campo() ?>
      <div class="row g-3">
        <div class="col-md-4"><label class="form-label required">Código / identificador</label>
          <input class="form-control" name="codigo" value="<?= e($dados['codigo']) ?>" maxlength="60" required></div>
        <div class="col-md-4"><label class="form-label required">Quantidade prevista de tubos</label>
          <input class="form-control" name="quantidade_tubos_prevista" value="<?= e(is_numeric($dados['quantidade_tubos_prevista']) ? fmt_num($dados['quantidade_tubos_prevista']) : $dados['quantidade_tubos_prevista']) ?>" inputmode="decimal" required></div>
        <div class="col-md-4"><label class="form-label required">Situação</label>
          <select class="form-select" name="status"><?= opcoes(opcoes_enum(STATUS_DEMANDA), $dados['status']) ?></select></div>
        <div class="col-12"><label class="form-label required">Descrição</label>
          <textarea class="form-control" name="descricao" rows="3" required><?= e($dados['descricao']) ?></textarea></div>
        <div class="col-md-4"><label class="form-label required">Data de recebimento</label>
          <input type="date" class="form-control" name="data_recebimento" value="<?= e($dados['data_recebimento']) ?>" required></div>
        <div class="col-md-4"><label class="form-label">Prazo de entrega</label>
          <input type="date" class="form-control" name="prazo_entrega" value="<?= e($dados['prazo_entrega']) ?>"></div>
        <div class="col-12"><label class="form-label">Observações</label>
          <textarea class="form-control" name="observacoes" rows="2"><?= e($dados['observacoes']) ?></textarea></div>
      </div>
      <div class="mt-4 d-flex gap-2">
        <button class="btn btn-primary" type="submit"><i class="bi bi-check-lg"></i> Salvar</button>
        <a class="btn btn-outline-secondary" href="<?= e(url('modulos/demandas/index.php')) ?>">Cancelar</a>
      </div>
    </form>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
