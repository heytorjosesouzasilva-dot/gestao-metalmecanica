<?php
/** METROLOGIA - detalhes do instrumento, histórico e registro de calibração (com certificado) */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('metrologia.visualizar');

$id = req_int('id');
$inst = db_one('SELECT v.*, i.observacoes, i.id_local, i.id_responsavel FROM vw_situacao_metrologia v JOIN instrumentos_metrologia i ON i.id_instrumento = v.id_instrumento WHERE v.id_instrumento = ?', [$id]);
if (!$inst) { flash('danger', 'Instrumento não encontrado.'); redirect('modulos/metrologia/index.php'); }
$laboratorios = array_column(db_all('SELECT id_prestador, nome FROM prestadores WHERE ativo = 1 ORDER BY nome'), 'nome', 'id_prestador');
$dados = ['data_calibracao' => date('Y-m-d'), 'data_proxima_calibracao' => date('Y-m-d', strtotime('+1 year')), 'id_laboratorio' => '', 'numero_certificado' => '', 'observacoes' => ''];
$erros = [];

if (is_post()) {
    exigir_permissao('metrologia.gerenciar');
    exigir_post_valido();
    if (!nonce_consumir('calibracao')) {
        flash('warning', 'Calibração já registrada (envio duplicado bloqueado).');
        redirect('modulos/metrologia/ver.php?id=' . $id);
    }
    $dados = [
        'data_calibracao'         => post_str('data_calibracao', 10),
        'data_proxima_calibracao' => post_str('data_proxima_calibracao', 10),
        'id_laboratorio'          => post_id_opcional('id_laboratorio'),
        'numero_certificado'      => post_str('numero_certificado', 100),
        'observacoes'             => post_str('observacoes', 5000),
    ];
    if (!data_valida($dados['data_calibracao'])) { $erros[] = 'Data da calibração inválida.'; }
    elseif ($dados['data_calibracao'] > date('Y-m-d')) { $erros[] = 'A data da calibração não pode ser futura.'; }
    if (!data_valida($dados['data_proxima_calibracao'])) { $erros[] = 'Data da próxima calibração inválida.'; }
    if (!$erros && $dados['data_proxima_calibracao'] < $dados['data_calibracao']) { $erros[] = 'A próxima calibração não pode ser anterior à calibração atual.'; }
    if ($dados['id_laboratorio'] !== null && !isset($laboratorios[$dados['id_laboratorio']])) { $erros[] = 'Laboratório inválido.'; }

    // Upload opcional do certificado (PDF, JPG ou PNG até 10 MB).
    $arquivo = null;
    if (!$erros && isset($_FILES['arquivo']) && $_FILES['arquivo']['error'] !== UPLOAD_ERR_NO_FILE) {
        $f = $_FILES['arquivo'];
        $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
        $permitidos = ['pdf' => '%PDF', 'jpg' => "\xFF\xD8\xFF", 'jpeg' => "\xFF\xD8\xFF", 'png' => "\x89PNG"];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $erros[] = 'Falha no envio do arquivo (código ' . (int) $f['error'] . ').';
        } elseif ($f['size'] > 10 * 1024 * 1024) {
            $erros[] = 'O certificado deve ter no máximo 10 MB.';
        } elseif (!isset($permitidos[$ext])) {
            $erros[] = 'Formato não permitido. Envie PDF, JPG ou PNG.';
        } else {
            $inicio = (string) file_get_contents($f['tmp_name'], false, null, 0, 8);
            if (strpos($inicio, $permitidos[$ext]) !== 0) {
                $erros[] = 'O conteúdo do arquivo não corresponde à extensão informada.';
            } else {
                $nome = date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                $destino = APP_ROOT . '/uploads/certificados/' . $nome;
                if (!move_uploaded_file($f['tmp_name'], $destino)) {
                    $erros[] = 'Não foi possível salvar o arquivo. Verifique as permissões da pasta uploads/certificados.';
                } else {
                    $arquivo = 'certificados/' . $nome;
                }
            }
        }
    }

    if (!$erros) {
        try {
            db_transacao(function () use ($id, $dados, $arquivo) {
                db_exec(
                    'INSERT INTO calibracoes (id_instrumento, id_laboratorio, data_calibracao, data_proxima_calibracao, numero_certificado, arquivo_certificado, observacoes) VALUES (?,?,?,?,?,?,?)',
                    [$id, $dados['id_laboratorio'], $dados['data_calibracao'], $dados['data_proxima_calibracao'], $dados['numero_certificado'] ?: null, $arquivo, $dados['observacoes'] ?: null]
                );
                if (isset($_POST['liberar'])) {
                    db_exec("UPDATE instrumentos_metrologia SET status_operacional = 'DISPONIVEL' WHERE id_instrumento = ? AND status_operacional = 'EM_CALIBRACAO'", [$id]);
                }
            });
            auditar('INCLUIR', 'calibracoes', (string) db()->lastInsertId(), null, $dados + ['arquivo' => $arquivo]);
            flash('success', 'Calibração registrada.');
            redirect('modulos/metrologia/ver.php?id=' . $id);
        } catch (Throwable $e) {
            if ($arquivo) { @unlink(APP_ROOT . '/uploads/' . $arquivo); }
            $erros[] = db_erro_amigavel($e);
        }
    }
}

$historico = db_all('SELECT c.*, p.nome AS laboratorio FROM calibracoes c LEFT JOIN prestadores p ON p.id_prestador = c.id_laboratorio WHERE c.id_instrumento = ? ORDER BY c.data_calibracao DESC, c.id_calibracao DESC', [$id]);

$pageTitle = 'Instrumento ' . $inst['codigo'];
require APP_ROOT . '/layout/header.php';
?>
<div class="row g-4">
  <div class="col-lg-5">
    <div class="card mb-4">
      <div class="card-header d-flex align-items-center"><span class="me-auto"><?= e($inst['codigo']) ?> <?= badge($inst['situacao_calibracao']) ?></span>
        <?php if (pode('metrologia.gerenciar')): ?><a class="btn btn-sm btn-outline-primary" href="<?= e(url('modulos/metrologia/form.php', ['id' => $id])) ?>"><i class="bi bi-pencil"></i> Editar</a><?php endif; ?></div>
      <div class="card-body">
        <dl class="row mb-0">
          <dt class="col-5">Descrição</dt><dd class="col-7"><?= e($inst['descricao']) ?></dd>
          <dt class="col-5">Marca</dt><dd class="col-7"><?= e($inst['marca'] ?? '-') ?></dd>
          <dt class="col-5">Localização</dt><dd class="col-7"><?= e($inst['localizacao'] ?? '-') ?></dd>
          <dt class="col-5">Responsável</dt><dd class="col-7"><?= e($inst['responsavel'] ?? '-') ?></dd>
          <dt class="col-5">Conservação</dt><dd class="col-7"><?= badge($inst['estado_conservacao']) ?></dd>
          <dt class="col-5">Status operacional</dt><dd class="col-7"><?= badge($inst['status_operacional']) ?></dd>
          <dt class="col-5">Última calibração</dt><dd class="col-7"><?= e(fmt_data($inst['data_ultima_calibracao'])) ?></dd>
          <dt class="col-5">Próxima calibração</dt><dd class="col-7"><?= e(fmt_data($inst['data_proxima_calibracao'])) ?></dd>
          <dt class="col-5">Laboratório</dt><dd class="col-7"><?= e($inst['laboratorio_responsavel'] ?? '-') ?></dd>
          <dt class="col-5">Certificado</dt><dd class="col-7"><?= e($inst['numero_certificado'] ?? '-') ?></dd>
          <?php if ($inst['observacoes']): ?><dt class="col-5">Observações</dt><dd class="col-7"><?= e($inst['observacoes']) ?></dd><?php endif; ?>
        </dl>
      </div>
    </div>
    <?php if (pode('metrologia.gerenciar')): ?>
    <div class="card">
      <div class="card-header"><i class="bi bi-patch-check me-1"></i> Registrar calibração</div>
      <div class="card-body">
        <?php foreach ($erros as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
        <form method="post" enctype="multipart/form-data" novalidate>
          <?= csrf_campo() ?><?= nonce_campo('calibracao') ?>
          <div class="row g-2">
            <div class="col-6"><label class="form-label required">Data da calibração</label><input type="date" class="form-control" name="data_calibracao" value="<?= e($dados['data_calibracao']) ?>"></div>
            <div class="col-6"><label class="form-label required">Próxima calibração</label><input type="date" class="form-control" name="data_proxima_calibracao" value="<?= e($dados['data_proxima_calibracao']) ?>"></div>
            <div class="col-12"><label class="form-label">Laboratório</label><select class="form-select" name="id_laboratorio"><?= opcoes($laboratorios, $dados['id_laboratorio'], 'Não informado') ?></select>
              <div class="form-text">Laboratórios são cadastrados em <a href="<?= e(url('modulos/prestadores/index.php')) ?>">Prestadores</a>.</div></div>
            <div class="col-12"><label class="form-label">Nº do certificado</label><input class="form-control" name="numero_certificado" value="<?= e($dados['numero_certificado']) ?>" maxlength="100"></div>
            <div class="col-12"><label class="form-label">Arquivo do certificado (PDF/JPG/PNG)</label><input type="file" class="form-control" name="arquivo" accept=".pdf,.jpg,.jpeg,.png"></div>
            <div class="col-12"><label class="form-label">Observações</label><textarea class="form-control" name="observacoes" rows="2"><?= e($dados['observacoes']) ?></textarea></div>
            <?php if ($inst['status_operacional'] === 'EM_CALIBRACAO'): ?>
              <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="liberar" id="liberar" checked><label class="form-check-label" for="liberar">Marcar instrumento como Disponível</label></div></div>
            <?php endif; ?>
          </div>
          <button class="btn btn-primary mt-3" type="submit">Registrar calibração</button>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>
  <div class="col-lg-7">
    <div class="card"><div class="card-header">Histórico de calibrações</div>
      <div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Calibração</th><th>Próxima</th><th>Laboratório</th><th>Certificado</th><th>Observações</th></tr></thead>
        <tbody>
        <?php foreach ($historico as $h): ?>
          <tr><td><?= e(fmt_data($h['data_calibracao'])) ?></td><td><?= e(fmt_data($h['data_proxima_calibracao'])) ?></td><td><?= e($h['laboratorio'] ?? '-') ?></td>
            <td><?= e($h['numero_certificado'] ?? '-') ?>
              <?php if ($h['arquivo_certificado']): ?><a class="ms-1" href="<?= e(url('modulos/metrologia/certificado.php', ['id' => $h['id_calibracao']])) ?>" target="_blank" title="Abrir certificado"><i class="bi bi-file-earmark-arrow-down"></i></a><?php endif; ?></td>
            <td class="small"><?= e($h['observacoes']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$historico): ?><tr><td colspan="5" class="text-center text-muted py-4">Nenhuma calibração registrada.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>
</div>
<a class="btn btn-outline-secondary mt-4" href="<?= e(url('modulos/metrologia/index.php')) ?>"><i class="bi bi-arrow-left"></i> Voltar</a>
<?php require APP_ROOT . '/layout/footer.php'; ?>
