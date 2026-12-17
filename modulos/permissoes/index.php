<?php
/**
 * PERMISSÕES POR PERFIL
 * Regras de proteção:
 *  - O perfil ADMINISTRADOR sempre possui todas as permissões (não editável).
 *  - O perfil DONO só pode receber permissões de visualização
 *    (códigos terminados em ".visualizar"), pois é somente leitura.
 */
require dirname(__DIR__, 2) . '/app/bootstrap.php';
exigir_permissao('permissoes.gerenciar');

$perfis = db_all('SELECT * FROM perfis ORDER BY id_perfil');
$permissoes = db_all('SELECT * FROM permissoes ORDER BY codigo');
$atuais = [];
foreach (db_all('SELECT id_perfil, id_permissao FROM perfis_permissoes') as $r) {
    $atuais[$r['id_perfil']][$r['id_permissao']] = true;
}

function permissao_permitida(array $perfil, array $permissao): bool
{
    if ($perfil['codigo'] === 'ADMINISTRADOR') {
        return false; // não editável
    }
    if ($perfil['codigo'] === 'DONO') {
        return substr($permissao['codigo'], -11) === '.visualizar';
    }
    return true;
}

if (is_post()) {
    exigir_post_valido();
    $marcadas = $_POST['perm'] ?? [];
    if (!is_array($marcadas)) {
        $marcadas = [];
    }
    try {
        db_transacao(function () use ($perfis, $permissoes, $marcadas, $atuais) {
            foreach ($perfis as $pf) {
                if ($pf['codigo'] === 'ADMINISTRADOR') {
                    continue;
                }
                $antes = array_keys($atuais[$pf['id_perfil']] ?? []);
                $depois = [];
                foreach ($permissoes as $pe) {
                    if (!empty($marcadas[$pf['id_perfil']][$pe['id_permissao']]) && permissao_permitida($pf, $pe)) {
                        $depois[] = (int) $pe['id_permissao'];
                    }
                }
                db_exec('DELETE FROM perfis_permissoes WHERE id_perfil = ?', [$pf['id_perfil']]);
                foreach ($depois as $idPerm) {
                    db_exec('INSERT INTO perfis_permissoes (id_perfil, id_permissao) VALUES (?, ?)', [$pf['id_perfil'], $idPerm]);
                }
                sort($antes);
                if (array_map('intval', $antes) !== $depois) {
                    auditar('ALTERAR', 'perfis_permissoes', (string) $pf['id_perfil'], $antes, $depois, 'Perfil ' . $pf['codigo']);
                }
            }
        });
        flash('success', 'Permissões atualizadas.');
    } catch (Throwable $e) {
        flash('danger', db_erro_amigavel($e));
    }
    redirect('modulos/permissoes/index.php');
}

$pageTitle = 'Permissões por perfil';
require APP_ROOT . '/layout/header.php';
?>
<div class="alert alert-info small">
  <i class="bi bi-info-circle"></i>
  O <strong>Administrador</strong> sempre tem acesso completo. O <strong>Dono</strong> só pode receber permissões de <em>visualização</em>.
  As permissões são verificadas no servidor (PHP) em todas as páginas e ações.
</div>
<form method="post">
  <?= csrf_campo() ?>
  <div class="card">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead><tr><th>Permissão</th><?php foreach ($perfis as $pf): ?><th class="text-center"><?= e($pf['nome']) ?></th><?php endforeach; ?></tr></thead>
        <tbody>
        <?php foreach ($permissoes as $pe): ?>
          <tr>
            <td><div class="fw-semibold"><?= e($pe['descricao']) ?></div><code class="small"><?= e($pe['codigo']) ?></code></td>
            <?php foreach ($perfis as $pf):
              $marcado = !empty($atuais[$pf['id_perfil']][$pe['id_permissao']]);
              $editavel = permissao_permitida($pf, $pe); ?>
              <td class="text-center">
                <input class="form-check-input" type="checkbox"
                       name="perm[<?= (int) $pf['id_perfil'] ?>][<?= (int) $pe['id_permissao'] ?>]" value="1"
                       <?= $marcado ? 'checked' : '' ?> <?= $editavel ? '' : 'disabled' ?>>
              </td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card-body border-top"><button class="btn btn-primary" type="submit"><i class="bi bi-check-lg"></i> Salvar permissões</button></div>
  </div>
</form>
<?php require APP_ROOT . '/layout/footer.php'; ?>
