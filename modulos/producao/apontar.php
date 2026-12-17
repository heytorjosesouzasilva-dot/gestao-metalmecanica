<?php
/**
 * PRODUÇÃO - NOVO APONTAMENTO DIÁRIO
 *
 * Tudo é gravado em UMA ÚNICA TRANSAÇÃO PDO:
 *   1. apontamentos_producao (cabeçalho)
 *   2. movimentacoes_etapas (entrada de tubos + transferências entre etapas)
 *   3. consumos_producao (consumíveis usados)
 *      -> o trigger trg_consumos_producao_ai gera automaticamente UMA saída
 *         em movimentacoes_estoque. O PHP NÃO grava a saída manualmente,
 *         evitando baixa em duplicidade.
 * Se qualquer passo falhar (ex.: saldo insuficiente), nada é gravado (ROLLBACK).
 *
 * Quantidades de origem e destino são independentes (sem proporção fixa):
 * ex.: 10 tubos podem gerar 18 seções.
 */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
$eu = exigir_permissao('producao.apontar');

$etapas = etapas_producao();
$porOrdem = [];
foreach ($etapas as $idEtapa => $et) {
    $porOrdem[(int) $et['ordem']] = $et;
}
if (count($porOrdem) < 4) {
    exit('As 4 etapas de produção não estão cadastradas no banco.');
}
// Transferências possíveis: [ordem origem, ordem destino, prefixo do campo]
$transferencias = [[1, 2, 't12'], [2, 3, 't23'], [3, 4, 't34']];

$ehSupervisor = perfil_atual() === 'SUPERVISOR';
$supervisores = $ehSupervisor ? [$eu['id_usuario'] => $eu['nome']] : usuarios_apontadores();
$consumiveis = consumiveis_com_saldo();

$campos = ['entrada_tubos', 't12_saida', 't12_entrada', 't23_saida', 't23_entrada', 't34_saida', 't34_entrada'];
$dados = [
    'data_producao' => valor_datetime_local(),
    'id_supervisor' => $eu['id_usuario'],
    'id_demanda'    => '',
    'observacoes'   => '',
] + array_fill_keys($campos, '');
$linhasConsumo = [['id' => '', 'qtd' => '', 'obs' => '']];
$erros = [];

if (is_post()) {
    exigir_post_valido();
    if (!nonce_consumir('apontamento')) {
        flash('warning', 'Este apontamento já foi enviado (envio duplicado bloqueado). Confira a lista abaixo.');
        redirect('modulos/producao/index.php');
    }

    // ---------- 1. Leitura e validação dos dados ----------
    $dados['data_producao'] = post_str('data_producao', 20);
    $dados['id_supervisor'] = $ehSupervisor ? (int) $eu['id_usuario'] : req_int('id_supervisor', 'POST');
    $dados['id_demanda']    = post_id_opcional('id_demanda');
    $dados['observacoes']   = post_str('observacoes', 5000);

    $dataSql = datahora_valida($dados['data_producao']);
    if ($dataSql === null) {
        $erros[] = 'Data do apontamento inválida.';
    } elseif (strtotime($dataSql) > strtotime('tomorrow') - 1) {
        $erros[] = 'A data do apontamento não pode ser futura.';
    }
    if (!isset($supervisores[$dados['id_supervisor']])) {
        $erros[] = 'Selecione um supervisor responsável válido.';
    }
    if ($dados['id_demanda'] !== null && !db_value("SELECT COUNT(*) FROM demandas WHERE id_demanda = ? AND status <> 'CONCLUIDA'", [$dados['id_demanda']])) {
        $erros[] = 'Demanda inválida ou já concluída.';
    }

    $qtd = [];
    foreach ($campos as $c) {
        $dados[$c] = post_str($c, 30);
        if ($dados[$c] === '') {
            $qtd[$c] = 0.0;
            continue;
        }
        $v = parse_decimal($dados[$c]);
        if ($v === null || $v < 0) {
            $erros[] = 'Quantidade inválida no campo "' . str_replace('_', ' ', $c) . '". Use apenas números positivos.';
            $qtd[$c] = 0.0;
        } else {
            $qtd[$c] = round($v, 3);
        }
    }
    foreach ($transferencias as [$o, $d, $pre]) {
        $s = $qtd[$pre . '_saida'];
        $en = $qtd[$pre . '_entrada'];
        if (($s > 0) !== ($en > 0)) {
            $erros[] = 'Na passagem "' . $porOrdem[$o]['nome'] . ' → ' . $porOrdem[$d]['nome'] . '" informe as DUAS quantidades: quanto saiu da origem e quanto foi produzido no destino.';
        }
    }

    // Consumíveis
    $ids = $_POST['consumo_id'] ?? [];
    $qts = $_POST['consumo_qtd'] ?? [];
    $obs = $_POST['consumo_obs'] ?? [];
    $consumos = [];
    $linhasConsumo = [];
    if (is_array($ids)) {
        foreach ($ids as $i => $idC) {
            $idC = is_string($idC) ? trim($idC) : '';
            $qC = isset($qts[$i]) && is_string($qts[$i]) ? trim($qts[$i]) : '';
            $oC = isset($obs[$i]) && is_string($obs[$i]) ? mb_substr(trim($obs[$i]), 0, 500) : '';
            if ($idC === '' && $qC === '') {
                continue;
            }
            $linhasConsumo[] = ['id' => $idC, 'qtd' => $qC, 'obs' => $oC];
            $q = parse_decimal($qC);
            if (!ctype_digit($idC) || !isset($consumiveis[(int) $idC])) {
                $erros[] = 'Selecione um consumível válido em todas as linhas de consumo.';
                continue;
            }
            if ($q === null || $q <= 0) {
                $erros[] = 'Informe uma quantidade maior que zero para ' . $consumiveis[(int) $idC]['nome'] . '.';
                continue;
            }
            if (isset($consumos[(int) $idC])) {
                $erros[] = 'O consumível ' . $consumiveis[(int) $idC]['nome'] . ' foi informado mais de uma vez. Some as quantidades em uma única linha.';
                continue;
            }
            $consumos[(int) $idC] = ['qtd' => round($q, 3), 'obs' => $oC];
        }
    }
    if (!$linhasConsumo) {
        $linhasConsumo = [['id' => '', 'qtd' => '', 'obs' => '']];
    }
    if (!$erros && array_sum($qtd) <= 0 && !$consumos) {
        $erros[] = 'Informe pelo menos uma quantidade de produção ou um consumível utilizado.';
    }

    // ---------- 2. Gravação em uma única transação ----------
    if (!$erros) {
        try {
            $idApontamento = db_transacao(function (PDO $pdo) use ($dados, $dataSql, $qtd, $consumos, $porOrdem, $transferencias, $consumiveis) {
                // Trava os saldos das etapas para evitar que dois apontamentos
                // simultâneos usem o mesmo material.
                $saldo = [];
                foreach (db_all('SELECT s.id_etapa, s.saldo, e.ordem FROM saldos_etapas s JOIN etapas_producao e ON e.id_etapa = s.id_etapa FOR UPDATE') as $r) {
                    $saldo[(int) $r['ordem']] = (float) $r['saldo'];
                }
                // Simula as movimentações na ordem em que serão gravadas.
                $saldo[1] = ($saldo[1] ?? 0) + $qtd['entrada_tubos'];
                foreach ($transferencias as [$o, $d, $pre]) {
                    $s = $qtd[$pre . '_saida'];
                    if ($s > 0 && $s - ($saldo[$o] ?? 0) > 0.0005) {
                        throw new DomainException(sprintf(
                            'Saldo insuficiente em "%s": disponível %s, informado %s.',
                            $porOrdem[$o]['nome'], fmt_num($saldo[$o] ?? 0), fmt_num($s)
                        ));
                    }
                    $saldo[$o] = ($saldo[$o] ?? 0) - $s;
                    $saldo[$d] = ($saldo[$d] ?? 0) + $qtd[$pre . '_entrada'];
                }
                // Trava e confere o estoque dos consumíveis.
                foreach ($consumos as $idC => $c) {
                    $disp = (float) db_value('SELECT saldo FROM saldos_estoque WHERE id_consumivel = ? FOR UPDATE', [$idC]);
                    if ($c['qtd'] - $disp > 0.0005) {
                        throw new DomainException(sprintf(
                            'Estoque insuficiente de "%s": disponível %s %s, informado %s.',
                            $consumiveis[$idC]['nome'], fmt_num($disp), $consumiveis[$idC]['unidade'], fmt_num($c['qtd'])
                        ));
                    }
                }

                db_exec(
                    'INSERT INTO apontamentos_producao (data_producao, id_supervisor, id_demanda, observacoes) VALUES (?, ?, ?, ?)',
                    [$dataSql, $dados['id_supervisor'], $dados['id_demanda'], $dados['observacoes'] ?: null]
                );
                $idAp = (int) $pdo->lastInsertId();

                if ($qtd['entrada_tubos'] > 0) {
                    db_exec(
                        "INSERT INTO movimentacoes_etapas (id_apontamento, tipo, id_etapa_destino, quantidade_entrada, data_movimentacao, observacoes)
                         VALUES (?, 'ENTRADA', ?, ?, ?, 'Tubos inteiros recebidos')",
                        [$idAp, $porOrdem[1]['id_etapa'], $qtd['entrada_tubos'], $dataSql]
                    );
                }
                foreach ($transferencias as [$o, $d, $pre]) {
                    if ($qtd[$pre . '_saida'] > 0) {
                        db_exec(
                            "INSERT INTO movimentacoes_etapas
                               (id_apontamento, tipo, id_etapa_origem, id_etapa_destino, quantidade_saida, quantidade_entrada, data_movimentacao)
                             VALUES (?, 'TRANSFERENCIA', ?, ?, ?, ?, ?)",
                            [$idAp, $porOrdem[$o]['id_etapa'], $porOrdem[$d]['id_etapa'], $qtd[$pre . '_saida'], $qtd[$pre . '_entrada'], $dataSql]
                        );
                    }
                }
                // A saída de estoque é gerada pelo trigger (uma única vez por consumo).
                foreach ($consumos as $idC => $c) {
                    db_exec(
                        'INSERT INTO consumos_producao (id_apontamento, id_consumivel, quantidade, observacoes) VALUES (?, ?, ?, ?)',
                        [$idAp, $idC, $c['qtd'], $c['obs'] ?: null]
                    );
                }
                return $idAp;
            });

            auditar('INCLUIR', 'apontamentos_producao', (string) $idApontamento, null, [
                'data' => $dataSql, 'supervisor' => $dados['id_supervisor'], 'demanda' => $dados['id_demanda'],
                'quantidades' => $qtd, 'consumos' => $consumos,
            ]);
            flash('success', 'Apontamento nº ' . $idApontamento . ' registrado com sucesso.');
            redirect('modulos/producao/ver.php?id=' . $idApontamento);
        } catch (DomainException $e) {
            $erros[] = $e->getMessage();
        } catch (Throwable $e) {
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$saldos = saldos_etapas();
$saldosJs = [];
foreach ($saldos as $s) {
    $saldosJs[(int) $s['ordem']] = (float) $s['saldo_operacional'];
}
$pageTitle = 'Novo apontamento de produção';
$scriptPagina = 'assets/js/producao.js';
require APP_ROOT . '/layout/header.php';
?>
<script type="application/json" id="dados-producao"><?= json_encode(['saldos' => $saldosJs], JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><i class="bi bi-x-circle me-1"></i><?= e($er) ?></div><?php endforeach; ?>

<form method="post" novalidate id="form-apontamento">
  <?= csrf_campo() ?>
  <?= nonce_campo('apontamento') ?>
  <div class="card mb-4">
    <div class="card-header"><i class="bi bi-1-circle me-1"></i> Dados do apontamento</div>
    <div class="card-body row g-3">
      <div class="col-md-3"><label class="form-label required">Data e hora</label>
        <input type="datetime-local" class="form-control" name="data_producao" value="<?= e($dados['data_producao']) ?>" required></div>
      <div class="col-md-4"><label class="form-label required">Supervisor responsável</label>
        <select class="form-select" name="id_supervisor" <?= $ehSupervisor ? 'disabled' : '' ?>><?= opcoes($supervisores, $dados['id_supervisor']) ?></select></div>
      <div class="col-md-5"><label class="form-label">Demanda <small class="text-muted">(opcional)</small></label>
        <select class="form-select" name="id_demanda"><?= opcoes(demandas_abertas(), $dados['id_demanda'], 'Sem vínculo — material misturado / não identificado') ?></select></div>
      <div class="col-12"><label class="form-label">Observações</label>
        <textarea class="form-control" name="observacoes" rows="2"><?= e($dados['observacoes']) ?></textarea></div>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex"><span class="me-auto"><i class="bi bi-2-circle me-1"></i> Movimentação entre etapas</span>
      <small class="text-muted fw-normal">As quantidades de origem e destino podem ser diferentes.</small></div>
    <div class="card-body">
      <div class="row g-3 align-items-end mb-3 pb-3 border-bottom">
        <div class="col-md-4">
          <label class="form-label">Tubos inteiros recebidos</label>
          <div class="input-group"><span class="input-group-text"><i class="bi bi-box-arrow-in-down"></i></span>
            <input class="form-control qtd" name="entrada_tubos" value="<?= e($dados['entrada_tubos']) ?>" inputmode="decimal" placeholder="0"></div>
        </div>
        <div class="col-md-8 small text-muted">Entrada de material novo na etapa 1 (Tubos inteiros).</div>
      </div>
      <?php foreach ($transferencias as [$o, $d, $pre]): ?>
        <div class="row g-3 align-items-end mb-3">
          <div class="col-md-4">
            <label class="form-label">Saem de <strong><?= e($porOrdem[$o]['nome']) ?></strong>
              <?= $o === 1 ? '<small class="text-muted">(tubos que avançaram)</small>' : '' ?></label>
            <input class="form-control qtd" name="<?= $pre ?>_saida" value="<?= e($dados[$pre . '_saida']) ?>" inputmode="decimal" placeholder="0">
          </div>
          <div class="col-md-1 text-center d-none d-md-block pb-2"><i class="bi bi-arrow-right fs-4 text-muted"></i></div>
          <div class="col-md-4">
            <label class="form-label">Entram em <strong><?= e($porOrdem[$d]['nome']) ?></strong> <small class="text-muted">(produzidos)</small></label>
            <input class="form-control qtd" name="<?= $pre ?>_entrada" value="<?= e($dados[$pre . '_entrada']) ?>" inputmode="decimal" placeholder="0">
          </div>
        </div>
      <?php endforeach; ?>

      <div class="table-responsive mt-4">
        <table class="table table-sm table-bordered text-center mb-0" id="previa-saldos">
          <thead><tr><th class="text-start">Prévia</th><?php foreach ($porOrdem as $ord => $et): ?><th><?= e($et['nome']) ?></th><?php endforeach; ?></tr></thead>
          <tbody>
            <tr><td class="text-start">Saldo atual</td><?php foreach ($porOrdem as $ord => $et): ?><td><?= e(fmt_num($saldosJs[$ord] ?? 0)) ?></td><?php endforeach; ?></tr>
            <tr class="fw-semibold"><td class="text-start">Saldo após o apontamento</td><?php foreach ($porOrdem as $ord => $et): ?><td data-saldo-final="<?= $ord ?>">-</td><?php endforeach; ?></tr>
          </tbody>
        </table>
      </div>
      <div class="alert alert-danger mt-2 mb-0 d-none py-2" id="alerta-saldo"><i class="bi bi-exclamation-triangle"></i> A quantidade que sai de uma etapa não pode ser maior que o saldo disponível.</div>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex"><span class="me-auto"><i class="bi bi-3-circle me-1"></i> Consumíveis utilizados</span>
      <small class="text-muted fw-normal">A baixa no estoque é gerada automaticamente.</small></div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-sm align-middle" id="tabela-consumos">
          <thead><tr><th style="min-width:260px">Consumível (saldo disponível)</th><th style="width:160px">Quantidade</th><th>Observação</th><th style="width:50px"></th></tr></thead>
          <tbody>
          <?php foreach ($linhasConsumo as $lc): ?>
            <tr>
              <td><select class="form-select form-select-sm" name="consumo_id[]">
                <option value="">Selecione...</option>
                <?php foreach ($consumiveis as $c): ?>
                  <option value="<?= (int) $c['id_consumivel'] ?>" <?= (string) $lc['id'] === (string) $c['id_consumivel'] ? 'selected' : '' ?>>
                    <?= e($c['nome']) ?> (<?= e(fmt_num($c['saldo'])) ?> <?= e($c['unidade']) ?>)</option>
                <?php endforeach; ?>
              </select></td>
              <td><input class="form-control form-control-sm" name="consumo_qtd[]" value="<?= e($lc['qtd']) ?>" inputmode="decimal"></td>
              <td><input class="form-control form-control-sm" name="consumo_obs[]" value="<?= e($lc['obs']) ?>" maxlength="500"></td>
              <td><button type="button" class="btn btn-sm btn-outline-danger btn-remover-linha" title="Remover"><i class="bi bi-trash"></i></button></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <button type="button" class="btn btn-sm btn-outline-primary" id="btn-add-consumo"><i class="bi bi-plus"></i> Adicionar consumível</button>
      <?php if (!$consumiveis): ?><p class="small text-muted mt-2 mb-0">Nenhum consumível ativo cadastrado.</p><?php endif; ?>
    </div>
  </div>

  <div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary btn-lg" data-confirmar="Confirma o registro deste apontamento? Movimentações gravadas não podem ser alteradas."><i class="bi bi-check2-circle"></i> Registrar apontamento</button>
    <a href="<?= e(url('modulos/producao/index.php')) ?>" class="btn btn-outline-secondary btn-lg">Cancelar</a>
  </div>
</form>
<?php require APP_ROOT . '/layout/footer.php'; ?>
