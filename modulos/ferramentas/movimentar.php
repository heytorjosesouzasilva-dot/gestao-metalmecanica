<?php
/**
 * FERRAMENTAS - RETIRADA E DEVOLUÇÃO
 * (Ferramentas são reutilizáveis, por isso têm devolução. Consumíveis NÃO têm.)
 * O banco valida: retirada <= disponível; devolução <= quantidade em posse do responsável.
 */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('ferramentas.movimentar');

$tipo = (is_post() ? post_str('tipo', 20) : get_str('tipo', 20)) === 'DEVOLUCAO' ? 'DEVOLUCAO' : 'RETIRADA';
$ferramentas = [];
foreach (db_all('SELECT * FROM vw_saldo_ferramentas WHERE ativo = 1 ORDER BY nome') as $f) {
    $ferramentas[$f['id_ferramenta']] = $f['codigo'] . ' - ' . $f['nome'] . ' (disp.: ' . $f['quantidade_disponivel'] . ')';
}
$usuarios = array_column(db_all('SELECT id_usuario, nome FROM usuarios WHERE ativo = 1 ORDER BY nome'), 'nome', 'id_usuario');
$posses = db_all('SELECT * FROM vw_ferramentas_por_responsavel ORDER BY ferramenta, responsavel');
$dados = ['id_ferramenta' => req_int('ferramenta'), 'id_responsavel' => req_int('responsavel'), 'quantidade' => '1', 'observacoes' => ''];
$erros = [];

if (is_post()) {
    exigir_post_valido();
    if (!nonce_consumir('mov_ferramenta')) {
        flash('warning', 'Movimentação já registrada (envio duplicado bloqueado).');
        redirect('modulos/ferramentas/historico.php');
    }
    $dados = [
        'id_ferramenta'  => req_int('id_ferramenta', 'POST'),
        'id_responsavel' => req_int('id_responsavel', 'POST'),
        'quantidade'     => post_str('quantidade', 9),
        'observacoes'    => post_str('observacoes', 5000),
    ];
    if (!db_value('SELECT COUNT(*) FROM ferramentas WHERE id_ferramenta = ?', [$dados['id_ferramenta']])) { $erros[] = 'Selecione a ferramenta.'; }
    if (!isset($usuarios[$dados['id_responsavel']]) && !($tipo === 'DEVOLUCAO' && db_value('SELECT COUNT(*) FROM usuarios WHERE id_usuario = ?', [$dados['id_responsavel']]))) { $erros[] = 'Selecione o responsável.'; }
    if (!ctype_digit($dados['quantidade']) || (int) $dados['quantidade'] <= 0) { $erros[] = 'Quantidade deve ser um inteiro maior que zero.'; }
    if (!$erros) {
        try {
            db_exec(
                'INSERT INTO movimentacoes_ferramentas (id_ferramenta, tipo, quantidade, id_responsavel, id_registrado_por, observacoes) VALUES (?, ?, ?, ?, ?, ?)',
                [$dados['id_ferramenta'], $tipo, (int) $dados['quantidade'], $dados['id_responsavel'], id_usuario(), $dados['observacoes'] ?: null]
            );
            auditar($tipo, 'movimentacoes_ferramentas', (string) db()->lastInsertId(), null, $dados);
            flash('success', ($tipo === 'RETIRADA' ? 'Retirada' : 'Devolução') . ' registrada.');
            redirect('modulos/ferramentas/index.php');
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$pageTitle = $tipo === 'RETIRADA' ? 'Retirada de ferramenta' : 'Devolução de ferramenta';
require APP_ROOT . '/layout/header.php';
?>
<ul class="nav nav-pills mb-3">
  <li class="nav-item"><a class="nav-link <?= $tipo === 'RETIRADA' ? 'active' : '' ?>" href="?tipo=RETIRADA">Retirada</a></li>
  <li class="nav-item"><a class="nav-link <?= $tipo === 'DEVOLUCAO' ? 'active' : '' ?>" href="?tipo=DEVOLUCAO">Devolução</a></li>
</ul>
<div class="row g-4">
  <div class="col-lg-6">
    <div class="card"><div class="card-header"><?= e($pageTitle) ?></div>
      <div class="card-body">
        <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
        <form method="post" novalidate>
          <?= csrf_campo() ?><?= nonce_campo('mov_ferramenta') ?><input type="hidden" name="tipo" value="<?= e($tipo) ?>">
          <div class="mb-3"><label class="form-label required">Ferramenta</label><select class="form-select" name="id_ferramenta"><?= opcoes($ferramentas, $dados['id_ferramenta'], 'Selecione...') ?></select></div>
          <div class="mb-3"><label class="form-label required"><?= $tipo === 'RETIRADA' ? 'Responsável que está retirando' : 'Responsável que está devolvendo' ?></label><select class="form-select" name="id_responsavel"><?= opcoes($usuarios, $dados['id_responsavel'], 'Selecione...') ?></select></div>
          <div class="mb-3"><label class="form-label required">Quantidade</label><input type="number" min="1" step="1" class="form-control" name="quantidade" value="<?= e($dados['quantidade']) ?>" style="max-width:160px"></div>
          <div class="mb-3"><label class="form-label">Observações</label><textarea class="form-control" name="observacoes" rows="2"><?= e($dados['observacoes']) ?></textarea></div>
          <button class="btn <?= $tipo === 'RETIRADA' ? 'btn-warning' : 'btn-success' ?>" type="submit">Registrar <?= $tipo === 'RETIRADA' ? 'retirada' : 'devolução' ?></button>
          <a class="btn btn-outline-secondary" href="<?= e(url('modulos/ferramentas/index.php')) ?>">Voltar</a>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card"><div class="card-header">Ferramentas em posse</div>
      <div class="table-responsive"><table class="table table-sm mb-0">
        <thead><tr><th>Ferramenta</th><th>Responsável</th><th class="text-center">Qtd.</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($posses as $p): ?>
          <tr><td><?= e($p['codigo'] . ' - ' . $p['ferramenta']) ?></td><td><?= e($p['responsavel']) ?></td><td class="text-center"><?= (int) $p['quantidade_em_posse'] ?></td>
            <td class="text-end"><a class="btn btn-sm btn-outline-success" href="?tipo=DEVOLUCAO&amp;ferramenta=<?= (int) $p['id_ferramenta'] ?>&amp;responsavel=<?= (int) $p['id_responsavel'] ?>">Devolver</a></td></tr>
        <?php endforeach; ?>
        <?php if (!$posses): ?><tr><td colspan="4" class="text-center text-muted py-3">Nenhuma ferramenta em posse.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
