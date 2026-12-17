<?php
/** CONTAGEM FÍSICA DE ESTOQUE - lista de contagens e abertura de nova contagem */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao(['estoque.contagem', 'estoque.visualizar']);

if (is_post()) {
    exigir_permissao('estoque.contagem');
    exigir_post_valido();
    if (!nonce_consumir('nova_contagem')) {
        redirect('modulos/estoque/contagens.php');
    }
    $obs = post_str('observacoes', 2000);
    $todos = isset($_POST['incluir_todos']);
    try {
        $id = db_transacao(function (PDO $pdo) use ($obs, $todos) {
            db_exec("INSERT INTO contagens_estoque (data_inicio, id_responsavel, status, observacoes) VALUES (NOW(), ?, 'ABERTA', ?)", [id_usuario(), $obs ?: null]);
            $id = (int) $pdo->lastInsertId();
            if ($todos) {
                // Itens sem quantidade: serão preenchidos durante a contagem.
                db_exec('INSERT INTO contagens_estoque_itens (id_contagem, id_consumivel) SELECT ?, id_consumivel FROM consumiveis WHERE ativo = 1', [$id]);
            }
            return $id;
        });
        auditar('INCLUIR', 'contagens_estoque', (string) $id, null, ['observacoes' => $obs, 'todos' => $todos]);
        flash('success', 'Contagem nº ' . $id . ' aberta.');
        redirect('modulos/estoque/contagem.php?id=' . $id);
    } catch (Throwable $e) {
        flash('danger', db_erro_amigavel($e));
        redirect('modulos/estoque/contagens.php');
    }
}

[$contagens, $total, $pagina, $totalPaginas] = paginar(
    "c.*, u.nome AS responsavel,
     (SELECT COUNT(*) FROM contagens_estoque_itens i WHERE i.id_contagem = c.id_contagem) AS itens,
     (SELECT COUNT(*) FROM contagens_estoque_itens i WHERE i.id_contagem = c.id_contagem AND i.quantidade_fisica_final IS NOT NULL) AS contados,
     (SELECT COUNT(*) FROM movimentacoes_estoque m JOIN contagens_estoque_itens i ON i.id_contagem_item = m.id_contagem_item WHERE i.id_contagem = c.id_contagem) AS ajustes",
    'FROM contagens_estoque c JOIN usuarios u ON u.id_usuario = c.id_responsavel',
    [],
    'c.id_contagem DESC'
);

$pageTitle = 'Contagens de estoque';
require APP_ROOT . '/layout/header.php';
?>
<div class="row g-4">
  <?php if (pode('estoque.contagem')): ?>
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header"><i class="bi bi-plus-circle me-1"></i> Nova contagem física</div>
      <div class="card-body">
        <form method="post">
          <?= csrf_campo() ?><?= nonce_campo('nova_contagem') ?>
          <div class="mb-3"><label class="form-label">Observações</label><textarea class="form-control" name="observacoes" rows="2" placeholder="Ex.: inventário mensal"></textarea></div>
          <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="incluir_todos" id="todos" checked><label class="form-check-label" for="todos">Incluir todos os consumíveis ativos</label></div>
          <button class="btn btn-primary w-100" type="submit">Abrir contagem</button>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>
  <div class="<?= pode('estoque.contagem') ? 'col-lg-8' : 'col-12' ?>">
    <div class="card">
      <div class="card-header">Contagens realizadas</div>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead><tr><th>#</th><th>Início</th><th>Fim</th><th>Responsável</th><th class="text-center">Contados</th><th class="text-center">Ajustes</th><th>Situação</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($contagens as $c): ?>
            <tr>
              <td><?= (int) $c['id_contagem'] ?></td>
              <td><?= e(fmt_datahora($c['data_inicio'])) ?></td>
              <td><?= e(fmt_datahora($c['data_fim'])) ?></td>
              <td><?= e($c['responsavel']) ?></td>
              <td class="text-center"><?= (int) $c['contados'] ?>/<?= (int) $c['itens'] ?></td>
              <td class="text-center"><?= (int) $c['ajustes'] ?></td>
              <td><?= badge($c['status']) ?></td>
              <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= e(url('modulos/estoque/contagem.php', ['id' => $c['id_contagem']])) ?>">Abrir</a></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$contagens): ?><tr><td colspan="8" class="text-center text-muted py-4">Nenhuma contagem registrada.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
      <div class="card-body"><?= links_paginacao($pagina, $totalPaginas) ?></div>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
