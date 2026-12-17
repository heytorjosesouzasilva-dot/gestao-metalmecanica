<?php
/**
 * CONTAGEM FÍSICA - registro das quantidades encontradas e ajustes
 *
 * Mostra: saldo atual do sistema, quantidade física, diferença,
 * justificativa, responsável e data.
 *
 * Ajuste: gera UMA movimentação AJUSTE_ENTRADA/AJUSTE_SAIDA vinculada ao
 * item contado (id_contagem_item), com justificativa obrigatória. O sistema
 * impede um segundo ajuste para o mesmo item.
 */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao(['estoque.contagem', 'estoque.visualizar']);

$id = req_int('id');
$contagem = db_one('SELECT c.*, u.nome AS responsavel FROM contagens_estoque c JOIN usuarios u ON u.id_usuario = c.id_responsavel WHERE c.id_contagem = ?', [$id]);
if (!$contagem) { flash('danger', 'Contagem não encontrada.'); redirect('modulos/estoque/contagens.php'); }
$aberta = $contagem['status'] === 'ABERTA';
$podeContar = pode('estoque.contagem') && $aberta;
$podeAjustar = $podeContar && pode('estoque.movimentar');
$voltar = 'modulos/estoque/contagem.php?id=' . $id;

if (is_post()) {
    exigir_permissao('estoque.contagem');
    exigir_post_valido();
    if (!$aberta) { flash('danger', 'Esta contagem não está aberta.'); redirect($voltar); }
    $acao = post_str('acao', 20);

    try {
        if ($acao === 'adicionar') {
            $idC = req_int('id_consumivel', 'POST');
            if (!db_value('SELECT COUNT(*) FROM consumiveis WHERE id_consumivel = ?', [$idC])) { throw new DomainException('Consumível inválido.'); }
            if (db_value('SELECT COUNT(*) FROM contagens_estoque_itens WHERE id_contagem = ? AND id_consumivel = ?', [$id, $idC])) { throw new DomainException('Este consumível já está na contagem.'); }
            db_exec('INSERT INTO contagens_estoque_itens (id_contagem, id_consumivel) VALUES (?, ?)', [$id, $idC]);
            flash('success', 'Consumível adicionado à contagem.');

        } elseif ($acao === 'salvar') {
            $qtds = $_POST['fisico'] ?? [];
            $obs = $_POST['obs'] ?? [];
            if (!is_array($qtds)) { $qtds = []; }
            $alterados = 0;
            db_transacao(function () use ($qtds, $obs, $id, &$alterados) {
                foreach ($qtds as $idItem => $valor) {
                    if (!is_string($valor) || trim($valor) === '' || !ctype_digit((string) $idItem)) { continue; }
                    $q = parse_decimal($valor);
                    if ($q === null || $q < 0) { throw new DomainException('Quantidade física inválida: ' . $valor); }
                    $item = db_one('SELECT i.*, (SELECT COUNT(*) FROM movimentacoes_estoque m WHERE m.id_contagem_item = i.id_contagem_item) AS ajustado
                                      FROM contagens_estoque_itens i WHERE i.id_contagem_item = ? AND i.id_contagem = ? FOR UPDATE', [(int) $idItem, $id]);
                    if (!$item || $item['ajustado']) { continue; }
                    $o = isset($obs[$idItem]) && is_string($obs[$idItem]) ? mb_substr(trim($obs[$idItem]), 0, 2000) : null;
                    if ($item['quantidade_fisica_final'] !== null && abs((float) $item['quantidade_fisica_final'] - $q) < 0.0005 && $o === $item['observacoes']) { continue; }
                    // Fotografia do saldo do sistema no momento da contagem.
                    $saldo = (float) db_value('SELECT saldo FROM saldos_estoque WHERE id_consumivel = ?', [$item['id_consumivel']]);
                    db_exec(
                        'UPDATE contagens_estoque_itens
                            SET quantidade_fisica_inicial = COALESCE(quantidade_fisica_inicial, ?),
                                quantidade_fisica_final = ?, saldo_sistema = ?, data_referencia_saldo = NOW(), observacoes = ?
                          WHERE id_contagem_item = ?',
                        [$q, $q, max(0, $saldo), $o ?: null, $item['id_contagem_item']]
                    );
                    $alterados++;
                }
            });
            auditar('CONTAGEM', 'contagens_estoque_itens', (string) $id, null, ['itens_alterados' => $alterados]);
            flash('success', $alterados . ' item(ns) de contagem gravado(s).');

        } elseif ($acao === 'ajustar') {
            if (!pode('estoque.movimentar')) { throw new DomainException('Seu perfil não pode realizar ajustes de estoque.'); }
            $idItem = req_int('id_item', 'POST');
            $just = post_str('justificativa', 500);
            if (mb_strlen($just) < 10) { throw new DomainException('Informe a justificativa do ajuste (mínimo 10 caracteres).'); }
            $resultado = db_transacao(function () use ($idItem, $id, $just) {
                $item = db_one('SELECT * FROM contagens_estoque_itens WHERE id_contagem_item = ? AND id_contagem = ? FOR UPDATE', [$idItem, $id]);
                if (!$item || $item['quantidade_fisica_final'] === null) { throw new DomainException('Registre a quantidade física antes de ajustar.'); }
                if (db_value('SELECT COUNT(*) FROM movimentacoes_estoque WHERE id_contagem_item = ?', [$idItem])) { throw new DomainException('Este item já foi ajustado.'); }
                // Saldo atual travado: o ajuste leva o sistema exatamente à quantidade física.
                $saldo = (float) db_value('SELECT saldo FROM saldos_estoque WHERE id_consumivel = ? FOR UPDATE', [$item['id_consumivel']]);
                $fisico = (float) $item['quantidade_fisica_final'];
                $dif = round($fisico - $saldo, 3);
                db_exec('UPDATE contagens_estoque_itens SET saldo_sistema = ?, data_referencia_saldo = NOW(), observacoes = ? WHERE id_contagem_item = ?',
                    [max(0, $saldo), $just, $idItem]);
                if (abs($dif) < 0.0005) {
                    return 0.0;
                }
                db_exec(
                    'INSERT INTO movimentacoes_estoque (id_consumivel, tipo, quantidade, id_contagem_item, id_responsavel, justificativa, observacoes)
                     VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$item['id_consumivel'], $dif > 0 ? 'AJUSTE_ENTRADA' : 'AJUSTE_SAIDA', abs($dif), $idItem, id_usuario(), $just, 'Ajuste da contagem nº ' . $id]
                );
                return $dif;
            });
            auditar('AJUSTE_CONTAGEM', 'contagens_estoque_itens', (string) $idItem, null, ['diferenca' => $resultado, 'justificativa' => $just]);
            flash('success', abs($resultado) < 0.0005 ? 'Sem diferença: nenhum ajuste foi necessário.' : 'Ajuste de ' . fmt_num($resultado) . ' registrado.');

        } elseif ($acao === 'fechar' || $acao === 'cancelar') {
            if ($acao === 'fechar') {
                db_exec("UPDATE contagens_estoque SET status = 'FECHADA', data_fim = NOW() WHERE id_contagem = ? AND status = 'ABERTA'", [$id]);
            } else {
                db_exec("UPDATE contagens_estoque SET status = 'CANCELADA', data_fim = NOW() WHERE id_contagem = ? AND status = 'ABERTA'", [$id]);
            }
            auditar(strtoupper($acao), 'contagens_estoque', (string) $id);
            flash('success', $acao === 'fechar' ? 'Contagem fechada.' : 'Contagem cancelada.');
        }
    } catch (DomainException $e) {
        flash('danger', $e->getMessage());
    } catch (Throwable $e) {
        flash('danger', db_erro_amigavel($e));
    }
    redirect($voltar);
}

$itens = db_all(
    "SELECT i.*, c.nome, c.codigo, u.codigo AS unidade, s.saldo AS saldo_atual,
            m.id_movimentacao_estoque, m.tipo AS tipo_ajuste, m.quantidade AS qtd_ajuste, m.data_movimentacao AS data_ajuste, us.nome AS ajustado_por
       FROM contagens_estoque_itens i
       JOIN consumiveis c ON c.id_consumivel = i.id_consumivel
       JOIN unidades_medida u ON u.id_unidade = c.id_unidade
       LEFT JOIN saldos_estoque s ON s.id_consumivel = i.id_consumivel
       LEFT JOIN movimentacoes_estoque m ON m.id_contagem_item = i.id_contagem_item
       LEFT JOIN usuarios us ON us.id_usuario = m.id_responsavel
      WHERE i.id_contagem = ? ORDER BY c.nome",
    [$id]
);
$foraDaContagem = $podeContar ? array_column(db_all(
    'SELECT id_consumivel, nome FROM consumiveis WHERE ativo = 1 AND id_consumivel NOT IN (SELECT id_consumivel FROM contagens_estoque_itens WHERE id_contagem = ?) ORDER BY nome',
    [$id]
), 'nome', 'id_consumivel') : [];

$pageTitle = 'Contagem nº ' . $id;
require APP_ROOT . '/layout/header.php';
?>
<div class="card mb-4">
  <div class="card-body d-flex flex-wrap gap-4 align-items-center">
    <div><div class="small text-muted">Situação</div><?= badge($contagem['status']) ?></div>
    <div><div class="small text-muted">Responsável</div><strong><?= e($contagem['responsavel']) ?></strong></div>
    <div><div class="small text-muted">Início</div><?= e(fmt_datahora($contagem['data_inicio'])) ?></div>
    <div><div class="small text-muted">Fim</div><?= e(fmt_datahora($contagem['data_fim'])) ?></div>
    <div class="flex-grow-1"><div class="small text-muted">Observações</div><?= e($contagem['observacoes'] ?: '-') ?></div>
    <?php if ($podeContar): ?>
      <form method="post" class="d-flex gap-2">
        <?= csrf_campo() ?>
        <button class="btn btn-success" name="acao" value="fechar" data-confirmar="Fechar a contagem? Depois de fechada ela não poderá mais ser alterada."><i class="bi bi-lock"></i> Fechar</button>
        <button class="btn btn-outline-danger" name="acao" value="cancelar" data-confirmar="Cancelar esta contagem?">Cancelar</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($podeContar && $foraDaContagem): ?>
<form method="post" class="d-flex gap-2 mb-3" style="max-width:600px">
  <?= csrf_campo() ?><input type="hidden" name="acao" value="adicionar">
  <select class="form-select" name="id_consumivel"><?= opcoes($foraDaContagem, null, 'Adicionar consumível à contagem...') ?></select>
  <button class="btn btn-outline-primary text-nowrap" type="submit"><i class="bi bi-plus"></i> Adicionar</button>
</form>
<?php endif; ?>

<form method="post">
  <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar">
  <div class="card mb-4">
    <div class="card-header d-flex align-items-center"><span class="me-auto">Itens contados</span>
      <?php if ($podeContar): ?><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-save"></i> Salvar quantidades</button><?php endif; ?></div>
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead><tr><th>Consumível</th><th class="text-end">Saldo atual do sistema</th><th class="text-end">Saldo na contagem</th><th style="width:150px">Qtd. física</th><th class="text-end">Diferença</th><th>Observação / justificativa</th><th>Ajuste</th></tr></thead>
        <tbody>
        <?php foreach ($itens as $i):
          $dif = $i['quantidade_fisica_final'] !== null && $i['saldo_sistema'] !== null ? (float) $i['quantidade_fisica_final'] - (float) $i['saldo_sistema'] : null;
          $bloqueado = !$podeContar || $i['id_movimentacao_estoque']; ?>
          <tr>
            <td><div class="fw-semibold"><?= e($i['nome']) ?></div><small class="text-muted"><?= e($i['codigo']) ?></small></td>
            <td class="text-end"><?= e(fmt_num($i['saldo_atual'])) ?> <?= e($i['unidade']) ?></td>
            <td class="text-end"><?= $i['saldo_sistema'] !== null ? e(fmt_num($i['saldo_sistema'])) . '<div class="small text-muted">' . e(fmt_datahora($i['data_referencia_saldo'])) . '</div>' : '-' ?></td>
            <td><?php if ($bloqueado): ?><?= e(fmt_num($i['quantidade_fisica_final'])) ?><?php else: ?>
              <input class="form-control form-control-sm" name="fisico[<?= (int) $i['id_contagem_item'] ?>]" value="<?= $i['quantidade_fisica_final'] !== null ? e(fmt_num($i['quantidade_fisica_final'])) : '' ?>" inputmode="decimal"><?php endif; ?></td>
            <td class="text-end fw-semibold <?= $dif === null ? '' : ($dif < 0 ? 'text-danger' : ($dif > 0 ? 'text-primary' : 'text-success')) ?>"><?= $dif === null ? '-' : ($dif > 0 ? '+' : '') . e(fmt_num($dif)) ?></td>
            <td><?php if ($bloqueado): ?><small><?= e($i['observacoes']) ?></small><?php else: ?>
              <input class="form-control form-control-sm" name="obs[<?= (int) $i['id_contagem_item'] ?>]" value="<?= e($i['observacoes']) ?>" maxlength="2000"><?php endif; ?></td>
            <td class="small"><?php if ($i['id_movimentacao_estoque']): ?><?= badge($i['tipo_ajuste']) ?> <?= e(fmt_num($i['qtd_ajuste'])) ?><div class="text-muted"><?= e($i['ajustado_por']) ?> · <?= e(fmt_datahora($i['data_ajuste'])) ?></div><?php else: ?>-<?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$itens): ?><tr><td colspan="7" class="text-center text-muted py-4">Nenhum item nesta contagem.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</form>

<?php
$pendentes = array_filter($itens, static function ($i) {
    return $i['quantidade_fisica_final'] !== null && !$i['id_movimentacao_estoque']
        && abs((float) $i['quantidade_fisica_final'] - (float) $i['saldo_atual']) > 0.0005;
});
if ($podeAjustar && $pendentes): ?>
<div class="card border-warning">
  <div class="card-header bg-warning-subtle"><i class="bi bi-exclamation-triangle me-1"></i> Diferenças para ajustar (comparadas ao saldo atual)</div>
  <div class="card-body">
    <?php foreach ($pendentes as $i): $difAtual = (float) $i['quantidade_fisica_final'] - (float) $i['saldo_atual']; ?>
      <form method="post" class="row g-2 align-items-center mb-2 pb-2 border-bottom">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="ajustar"><input type="hidden" name="id_item" value="<?= (int) $i['id_contagem_item'] ?>">
        <div class="col-md-3 fw-semibold"><?= e($i['nome']) ?></div>
        <div class="col-md-2">Sistema <?= e(fmt_num($i['saldo_atual'])) ?> → Físico <?= e(fmt_num($i['quantidade_fisica_final'])) ?></div>
        <div class="col-md-1 fw-bold <?= $difAtual < 0 ? 'text-danger' : 'text-primary' ?>"><?= $difAtual > 0 ? '+' : '' ?><?= e(fmt_num($difAtual)) ?></div>
        <div class="col-md-4"><input class="form-control form-control-sm" name="justificativa" placeholder="Justificativa obrigatória" maxlength="500" required minlength="10"></div>
        <div class="col-md-2"><button class="btn btn-sm btn-warning w-100" type="submit" data-confirmar="Confirmar o ajuste de estoque deste item?">Ajustar</button></div>
      </form>
    <?php endforeach; ?>
  </div>
</div>
<?php elseif ($aberta && $pendentes && !pode('estoque.movimentar')): ?>
  <div class="alert alert-info">Existem diferenças, mas seu perfil não possui permissão para realizar ajustes de estoque.</div>
<?php endif; ?>
<a class="btn btn-outline-secondary mt-3" href="<?= e(url('modulos/estoque/contagens.php')) ?>"><i class="bi bi-arrow-left"></i> Voltar</a>
<?php require APP_ROOT . '/layout/footer.php'; ?>
