<?php
/** FERRAMENTAS - cadastro e edição */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('ferramentas.gerenciar');

$id = req_int('id');
$registro = $id ? db_one('SELECT f.*, s.quantidade_disponivel FROM ferramentas f LEFT JOIN saldos_ferramentas s ON s.id_ferramenta = f.id_ferramenta WHERE f.id_ferramenta = ?', [$id]) : null;
if ($id && !$registro) { flash('danger', 'Ferramenta não encontrada.'); redirect('modulos/ferramentas/index.php'); }
$locais = array_column(db_all('SELECT id_local, nome FROM locais WHERE ativo = 1 OR id_local = ? ORDER BY nome', [$registro['id_local'] ?? 0]), 'nome', 'id_local');
$dados = $registro ?: ['codigo' => '', 'nome' => '', 'descricao' => '', 'quantidade_total' => 1, 'id_local' => '', 'estado_conservacao' => 'BOM', 'ativo' => 1, 'observacoes' => ''];
$erros = [];

if (is_post()) {
    exigir_post_valido();
    $qt = post_str('quantidade_total', 9);
    $dados = [
        'codigo'             => post_str('codigo', 60),
        'nome'               => post_str('nome', 150),
        'descricao'          => post_str('descricao', 5000),
        'quantidade_total'   => $qt,
        'id_local'           => post_id_opcional('id_local'),
        'estado_conservacao' => post_str('estado_conservacao', 20),
        'ativo'              => isset($_POST['ativo']) ? 1 : 0,
        'observacoes'        => post_str('observacoes', 5000),
    ];
    if ($dados['codigo'] === '') { $erros[] = 'Informe o código.'; }
    if ($dados['nome'] === '') { $erros[] = 'Informe o nome.'; }
    if (!ctype_digit($qt) || (int) $qt < 0 || (int) $qt > 1000000) { $erros[] = 'Quantidade total deve ser um número inteiro.'; }
    if ($dados['id_local'] !== null && !isset($locais[$dados['id_local']])) { $erros[] = 'Local inválido.'; }
    if (!em_lista($dados['estado_conservacao'], ESTADOS_CONSERVACAO)) { $erros[] = 'Estado de conservação inválido.'; }
    if (db_value('SELECT COUNT(*) FROM ferramentas WHERE codigo = ? AND id_ferramenta <> ?', [$dados['codigo'], $id])) { $erros[] = 'Já existe uma ferramenta com este código.'; }

    if (!$erros) {
        $p = [$dados['codigo'], $dados['nome'], $dados['descricao'] ?: null, (int) $qt, $dados['id_local'], $dados['estado_conservacao'], $dados['ativo'], $dados['observacoes'] ?: null];
        try {
            if ($id) {
                // O trigger impede reduzir o total abaixo da quantidade em posse
                // e ajusta automaticamente a quantidade disponível.
                $p[] = $id;
                db_exec('UPDATE ferramentas SET codigo=?, nome=?, descricao=?, quantidade_total=?, id_local=?, estado_conservacao=?, ativo=?, observacoes=? WHERE id_ferramenta=?', $p);
                auditar('ALTERAR', 'ferramentas', (string) $id, $registro, $dados);
            } else {
                db_exec('INSERT INTO ferramentas (codigo, nome, descricao, quantidade_total, id_local, estado_conservacao, ativo, observacoes) VALUES (?,?,?,?,?,?,?,?)', $p);
                $id = (int) db()->lastInsertId();
                auditar('INCLUIR', 'ferramentas', (string) $id, null, $dados);
            }
            flash('success', 'Ferramenta salva.');
            redirect('modulos/ferramentas/index.php');
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$pageTitle = $registro ? 'Editar ferramenta' : 'Nova ferramenta';
require APP_ROOT . '/layout/header.php';
?>
<div class="card" style="max-width:900px">
  <div class="card-header"><?= e($pageTitle) ?></div>
  <div class="card-body">
    <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" novalidate>
      <?= csrf_campo() ?>
      <div class="row g-3">
        <div class="col-md-3"><label class="form-label required">Código</label><input class="form-control" name="codigo" value="<?= e($dados['codigo']) ?>" maxlength="60"></div>
        <div class="col-md-6"><label class="form-label required">Nome</label><input class="form-control" name="nome" value="<?= e($dados['nome']) ?>" maxlength="150"></div>
        <div class="col-md-3"><label class="form-label required">Quantidade total</label><input type="number" min="0" step="1" class="form-control" name="quantidade_total" value="<?= e($dados['quantidade_total']) ?>">
          <?php if ($registro): ?><div class="form-text">Em posse agora: <?= (int) $registro['quantidade_total'] - (int) $registro['quantidade_disponivel'] ?></div><?php endif; ?></div>
        <div class="col-md-6"><label class="form-label">Localização</label><select class="form-select" name="id_local"><?= opcoes($locais, $dados['id_local'], 'Não informado') ?></select>
          <div class="form-text"><a href="<?= e(url('modulos/ferramentas/locais.php')) ?>">Cadastrar locais</a></div></div>
        <div class="col-md-3"><label class="form-label required">Estado de conservação</label><select class="form-select" name="estado_conservacao"><?= opcoes(opcoes_enum(ESTADOS_CONSERVACAO), $dados['estado_conservacao']) ?></select></div>
        <div class="col-md-3 d-flex align-items-end"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="ativo" name="ativo" <?= $dados['ativo'] ? 'checked' : '' ?>><label class="form-check-label" for="ativo">Ativa</label></div></div>
        <div class="col-12"><label class="form-label">Descrição</label><textarea class="form-control" name="descricao" rows="2"><?= e($dados['descricao']) ?></textarea></div>
        <div class="col-12"><label class="form-label">Observações</label><textarea class="form-control" name="observacoes" rows="2"><?= e($dados['observacoes']) ?></textarea></div>
      </div>
      <div class="mt-4 d-flex gap-2"><button class="btn btn-primary" type="submit">Salvar</button><a class="btn btn-outline-secondary" href="<?= e(url('modulos/ferramentas/index.php')) ?>">Cancelar</a></div>
    </form>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
