<?php
/** METROLOGIA - cadastro e edição de instrumentos */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('metrologia.gerenciar');

$id = req_int('id');
$registro = $id ? db_one('SELECT * FROM instrumentos_metrologia WHERE id_instrumento = ?', [$id]) : null;
if ($id && !$registro) { flash('danger', 'Instrumento não encontrado.'); redirect('modulos/metrologia/index.php'); }
$locais = array_column(db_all('SELECT id_local, nome FROM locais WHERE ativo = 1 OR id_local = ? ORDER BY nome', [$registro['id_local'] ?? 0]), 'nome', 'id_local');
$usuarios = array_column(db_all('SELECT id_usuario, nome FROM usuarios WHERE ativo = 1 OR id_usuario = ? ORDER BY nome', [$registro['id_responsavel'] ?? 0]), 'nome', 'id_usuario');
$dados = $registro ?: ['codigo' => '', 'descricao' => '', 'marca' => '', 'id_local' => '', 'id_responsavel' => '', 'estado_conservacao' => 'BOM', 'status_operacional' => 'DISPONIVEL', 'observacoes' => ''];
$erros = [];

if (is_post()) {
    exigir_post_valido();
    $dados = [
        'codigo'             => post_str('codigo', 60),
        'descricao'          => post_str('descricao', 180),
        'marca'              => post_str('marca', 100),
        'id_local'           => post_id_opcional('id_local'),
        'id_responsavel'     => post_id_opcional('id_responsavel'),
        'estado_conservacao' => post_str('estado_conservacao', 20),
        'status_operacional' => post_str('status_operacional', 20),
        'observacoes'        => post_str('observacoes', 5000),
    ];
    if ($dados['codigo'] === '') { $erros[] = 'Informe a identificação (código).'; }
    if ($dados['descricao'] === '') { $erros[] = 'Informe a descrição.'; }
    if ($dados['id_local'] !== null && !isset($locais[$dados['id_local']])) { $erros[] = 'Local inválido.'; }
    if ($dados['id_responsavel'] !== null && !isset($usuarios[$dados['id_responsavel']])) { $erros[] = 'Responsável inválido.'; }
    if (!em_lista($dados['estado_conservacao'], ESTADOS_CONSERVACAO)) { $erros[] = 'Estado de conservação inválido.'; }
    if (!em_lista($dados['status_operacional'], STATUS_INSTRUMENTO)) { $erros[] = 'Status operacional inválido.'; }
    if (db_value('SELECT COUNT(*) FROM instrumentos_metrologia WHERE codigo = ? AND id_instrumento <> ?', [$dados['codigo'], $id])) { $erros[] = 'Já existe um instrumento com esta identificação.'; }

    if (!$erros) {
        $p = [$dados['codigo'], $dados['descricao'], $dados['marca'] ?: null, $dados['id_local'], $dados['id_responsavel'], $dados['estado_conservacao'], $dados['status_operacional'], $dados['observacoes'] ?: null];
        try {
            if ($id) {
                $p[] = $id;
                db_exec('UPDATE instrumentos_metrologia SET codigo=?, descricao=?, marca=?, id_local=?, id_responsavel=?, estado_conservacao=?, status_operacional=?, observacoes=? WHERE id_instrumento=?', $p);
                auditar('ALTERAR', 'instrumentos_metrologia', (string) $id, $registro, $dados);
            } else {
                db_exec('INSERT INTO instrumentos_metrologia (codigo, descricao, marca, id_local, id_responsavel, estado_conservacao, status_operacional, observacoes) VALUES (?,?,?,?,?,?,?,?)', $p);
                $id = (int) db()->lastInsertId();
                auditar('INCLUIR', 'instrumentos_metrologia', (string) $id, null, $dados);
            }
            flash('success', 'Instrumento salvo.');
            redirect('modulos/metrologia/ver.php?id=' . $id);
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$pageTitle = $registro ? 'Editar instrumento' : 'Novo instrumento';
require APP_ROOT . '/layout/header.php';
?>
<div class="card" style="max-width:900px">
  <div class="card-header"><?= e($pageTitle) ?></div>
  <div class="card-body">
    <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" novalidate>
      <?= csrf_campo() ?>
      <div class="row g-3">
        <div class="col-md-3"><label class="form-label required">Identificação</label><input class="form-control" name="codigo" value="<?= e($dados['codigo']) ?>" maxlength="60"></div>
        <div class="col-md-6"><label class="form-label required">Descrição</label><input class="form-control" name="descricao" value="<?= e($dados['descricao']) ?>" maxlength="180" placeholder="Ex.: Paquímetro digital 0-150 mm"></div>
        <div class="col-md-3"><label class="form-label">Marca</label><input class="form-control" name="marca" value="<?= e($dados['marca']) ?>" maxlength="100"></div>
        <div class="col-md-6"><label class="form-label">Localização</label><select class="form-select" name="id_local"><?= opcoes($locais, $dados['id_local'], 'Não informado') ?></select></div>
        <div class="col-md-6"><label class="form-label">Responsável</label><select class="form-select" name="id_responsavel"><?= opcoes($usuarios, $dados['id_responsavel'], 'Não informado') ?></select></div>
        <div class="col-md-6"><label class="form-label required">Estado de conservação</label><select class="form-select" name="estado_conservacao"><?= opcoes(opcoes_enum(ESTADOS_CONSERVACAO), $dados['estado_conservacao']) ?></select></div>
        <div class="col-md-6"><label class="form-label required">Status operacional</label><select class="form-select" name="status_operacional"><?= opcoes(opcoes_enum(STATUS_INSTRUMENTO), $dados['status_operacional']) ?></select></div>
        <div class="col-12"><label class="form-label">Observações</label><textarea class="form-control" name="observacoes" rows="2"><?= e($dados['observacoes']) ?></textarea></div>
      </div>
      <div class="mt-4 d-flex gap-2"><button class="btn btn-primary" type="submit">Salvar</button><a class="btn btn-outline-secondary" href="<?= e(url('modulos/metrologia/index.php')) ?>">Cancelar</a></div>
    </form>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
