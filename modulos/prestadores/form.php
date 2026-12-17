<?php
/** PRESTADORES - cadastro e edição */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('prestadores.gerenciar');

$id = req_int('id');
$registro = $id ? db_one('SELECT * FROM prestadores WHERE id_prestador = ?', [$id]) : null;
if ($id && !$registro) { flash('danger', 'Prestador não encontrado.'); redirect('modulos/prestadores/index.php'); }
$dados = $registro ?: ['nome' => '', 'documento' => '', 'telefone' => '', 'email' => '', 'observacoes' => '', 'ativo' => 1];
$erros = [];

if (is_post()) {
    exigir_post_valido();
    $dados = [
        'nome'        => post_str('nome', 180),
        'documento'   => post_str('documento', 30),
        'telefone'    => post_str('telefone', 40),
        'email'       => post_str('email', 190),
        'observacoes' => post_str('observacoes', 5000),
        'ativo'       => isset($_POST['ativo']) ? 1 : 0,
    ];
    if ($dados['nome'] === '') { $erros[] = 'Informe o nome.'; }
    if ($dados['email'] !== '' && !filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) { $erros[] = 'E-mail inválido.'; }
    if ($dados['documento'] !== '' && db_value('SELECT COUNT(*) FROM prestadores WHERE documento = ? AND id_prestador <> ?', [$dados['documento'], $id])) { $erros[] = 'Já existe um prestador com este documento.'; }
    if (!$erros) {
        $p = [$dados['nome'], $dados['documento'] ?: null, $dados['telefone'] ?: null, $dados['email'] ?: null, $dados['observacoes'] ?: null, $dados['ativo']];
        try {
            if ($id) {
                $p[] = $id;
                db_exec('UPDATE prestadores SET nome=?, documento=?, telefone=?, email=?, observacoes=?, ativo=? WHERE id_prestador=?', $p);
                auditar('ALTERAR', 'prestadores', (string) $id, $registro, $dados);
            } else {
                db_exec('INSERT INTO prestadores (nome, documento, telefone, email, observacoes, ativo) VALUES (?,?,?,?,?,?)', $p);
                auditar('INCLUIR', 'prestadores', (string) db()->lastInsertId(), null, $dados);
            }
            flash('success', 'Prestador salvo.');
            redirect('modulos/prestadores/index.php');
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$pageTitle = $registro ? 'Editar prestador' : 'Novo prestador';
require APP_ROOT . '/layout/header.php';
?>
<div class="card" style="max-width:820px">
  <div class="card-header"><?= e($pageTitle) ?></div>
  <div class="card-body">
    <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
    <form method="post" novalidate>
      <?= csrf_campo() ?>
      <div class="row g-3">
        <div class="col-md-8"><label class="form-label required">Nome / razão social</label><input class="form-control" name="nome" value="<?= e($dados['nome']) ?>" maxlength="180"></div>
        <div class="col-md-4"><label class="form-label">CPF/CNPJ</label><input class="form-control" name="documento" value="<?= e($dados['documento']) ?>" maxlength="30"></div>
        <div class="col-md-4"><label class="form-label">Telefone</label><input class="form-control" name="telefone" value="<?= e($dados['telefone']) ?>" maxlength="40"></div>
        <div class="col-md-8"><label class="form-label">E-mail</label><input type="email" class="form-control" name="email" value="<?= e($dados['email']) ?>" maxlength="190"></div>
        <div class="col-12"><label class="form-label">Observações</label><textarea class="form-control" name="observacoes" rows="2"><?= e($dados['observacoes']) ?></textarea></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="ativo" name="ativo" <?= $dados['ativo'] ? 'checked' : '' ?>><label class="form-check-label" for="ativo">Ativo</label></div></div>
      </div>
      <div class="mt-4 d-flex gap-2"><button class="btn btn-primary" type="submit">Salvar</button><a class="btn btn-outline-secondary" href="<?= e(url('modulos/prestadores/index.php')) ?>">Cancelar</a></div>
    </form>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
