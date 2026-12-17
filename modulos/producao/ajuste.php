<?php
/**
 * PRODUÇÃO - AJUSTE DE SALDO DE ETAPA (com justificativa obrigatória)
 * Como o histórico é imutável, correções são feitas por um novo lançamento
 * AJUSTE_ENTRADA ou AJUSTE_SAIDA, ligado a um apontamento próprio.
 */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
$eu = exigir_permissao('producao.apontar');

$etapas = etapas_producao();
$listaEtapas = array_column($etapas, 'nome', 'id_etapa');
$dados = ['id_etapa' => '', 'tipo' => 'AJUSTE_SAIDA', 'quantidade' => '', 'justificativa' => ''];
$erros = [];

if (is_post()) {
    exigir_post_valido();
    if (!nonce_consumir('ajuste_etapa')) {
        flash('warning', 'Este ajuste já foi enviado (envio duplicado bloqueado).');
        redirect('modulos/producao/index.php');
    }
    $dados = [
        'id_etapa'      => req_int('id_etapa', 'POST'),
        'tipo'          => post_str('tipo', 20),
        'quantidade'    => post_str('quantidade', 30),
        'justificativa' => post_str('justificativa', 500),
    ];
    $q = parse_decimal($dados['quantidade']);
    if (!isset($etapas[$dados['id_etapa']])) { $erros[] = 'Selecione a etapa.'; }
    if (!em_lista($dados['tipo'], ['AJUSTE_ENTRADA', 'AJUSTE_SAIDA'])) { $erros[] = 'Tipo de ajuste inválido.'; }
    if ($q === null || $q <= 0) { $erros[] = 'Informe uma quantidade maior que zero.'; }
    if (mb_strlen($dados['justificativa']) < 10) { $erros[] = 'Descreva a justificativa (mínimo 10 caracteres).'; }

    if (!$erros) {
        try {
            $idAp = db_transacao(function (PDO $pdo) use ($dados, $q, $eu, $etapas) {
                $saldo = (float) db_value('SELECT saldo FROM saldos_etapas WHERE id_etapa = ? FOR UPDATE', [$dados['id_etapa']]);
                if ($dados['tipo'] === 'AJUSTE_SAIDA' && $q - $saldo > 0.0005) {
                    throw new DomainException('Saldo insuficiente na etapa ' . $etapas[$dados['id_etapa']]['nome'] . ' (disponível ' . fmt_num($saldo) . ').');
                }
                db_exec(
                    'INSERT INTO apontamentos_producao (data_producao, id_supervisor, id_demanda, observacoes) VALUES (NOW(), ?, NULL, ?)',
                    [$eu['id_usuario'], 'Ajuste de saldo: ' . $dados['justificativa']]
                );
                $idAp = (int) $pdo->lastInsertId();
                if ($dados['tipo'] === 'AJUSTE_ENTRADA') {
                    db_exec("INSERT INTO movimentacoes_etapas (id_apontamento, tipo, id_etapa_destino, quantidade_entrada, justificativa) VALUES (?, 'AJUSTE_ENTRADA', ?, ?, ?)",
                        [$idAp, $dados['id_etapa'], $q, $dados['justificativa']]);
                } else {
                    db_exec("INSERT INTO movimentacoes_etapas (id_apontamento, tipo, id_etapa_origem, quantidade_saida, justificativa) VALUES (?, 'AJUSTE_SAIDA', ?, ?, ?)",
                        [$idAp, $dados['id_etapa'], $q, $dados['justificativa']]);
                }
                return $idAp;
            });
            auditar('AJUSTE', 'movimentacoes_etapas', (string) $idAp, null, $dados);
            flash('success', 'Ajuste registrado.');
            redirect('modulos/producao/ver.php?id=' . $idAp);
        } catch (DomainException $e) {
            $erros[] = $e->getMessage();
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$saldos = saldos_etapas();
$pageTitle = 'Ajuste de saldo de etapa';
require APP_ROOT . '/layout/header.php';
?>
<div class="row g-4">
  <div class="col-lg-7">
    <div class="card">
      <div class="card-header">Registrar ajuste</div>
      <div class="card-body">
        <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle"></i> Use somente para corrigir diferenças (ex.: perdas, refugo, erro de apontamento). O ajuste fica registrado na auditoria.</div>
        <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
        <form method="post" novalidate>
          <?= csrf_campo() ?><?= nonce_campo('ajuste_etapa') ?>
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label required">Etapa</label>
              <select class="form-select" name="id_etapa"><?= opcoes($listaEtapas, $dados['id_etapa'], 'Selecione...') ?></select></div>
            <div class="col-md-3"><label class="form-label required">Tipo</label>
              <select class="form-select" name="tipo"><?= opcoes(['AJUSTE_SAIDA' => 'Saída (reduz)', 'AJUSTE_ENTRADA' => 'Entrada (aumenta)'], $dados['tipo']) ?></select></div>
            <div class="col-md-3"><label class="form-label required">Quantidade</label>
              <input class="form-control" name="quantidade" value="<?= e($dados['quantidade']) ?>" inputmode="decimal"></div>
            <div class="col-12"><label class="form-label required">Justificativa</label>
              <textarea class="form-control" name="justificativa" rows="3" maxlength="500"><?= e($dados['justificativa']) ?></textarea></div>
          </div>
          <button class="btn btn-primary mt-3" type="submit" data-confirmar="Confirma o ajuste de saldo?">Registrar ajuste</button>
          <a class="btn btn-outline-secondary mt-3" href="<?= e(url('modulos/producao/index.php')) ?>">Cancelar</a>
        </form>
      </div>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card"><div class="card-header">Saldos atuais</div>
      <ul class="list-group list-group-flush">
        <?php foreach ($saldos as $s): ?><li class="list-group-item d-flex justify-content-between"><span><?= e($s['nome']) ?></span><strong><?= e(fmt_num($s['saldo_operacional'])) ?></strong></li><?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
<?php require APP_ROOT . '/layout/footer.php'; ?>
