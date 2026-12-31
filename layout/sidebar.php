<?php
/**
 * MENU LATERAL (componente reutilizável)
 * Cada item só aparece se o usuário tiver a permissão correspondente.
 * Atenção: esconder o menu NÃO é segurança; cada página também chama
 * exigir_permissao() no topo.
 */
$menu = [
    ['Início', 'bi-speedometer2', 'index.php', null],
    ['titulo' => 'Operação'],
    ['Demandas', 'bi-clipboard-check', 'modulos/demandas/index.php', ['demandas.visualizar']],
    ['Produção diária', 'bi-gear-wide-connected', 'modulos/producao/index.php', ['producao.visualizar', 'producao.apontar']],
    ['Estoque de consumíveis', 'bi-box-seam', 'modulos/estoque/index.php', ['estoque.visualizar']],
    ['Contagem de estoque', 'bi-list-check', 'modulos/estoque/contagens.php', ['estoque.contagem'], 'modulos/estoque/contage'],
    ['Ferramentas', 'bi-tools', 'modulos/ferramentas/index.php', ['ferramentas.visualizar']],
    ['Metrologia', 'bi-rulers', 'modulos/metrologia/index.php', ['metrologia.visualizar']],
    ['titulo' => 'Financeiro'],
    ['Prestadores', 'bi-building', 'modulos/prestadores/index.php', ['prestadores.gerenciar', 'despesas.visualizar']],
    ['Despesas e custos', 'bi-cash-coin', 'modulos/despesas/index.php', ['despesas.visualizar']],
    ['Relatórios', 'bi-file-earmark-bar-graph', 'modulos/relatorios/index.php', ['relatorios.visualizar']],
    ['titulo' => 'Administração'],
    ['Usuários', 'bi-people', 'modulos/usuarios/index.php', ['usuarios.gerenciar']],
    ['Permissões', 'bi-shield-check', 'modulos/permissoes/index.php', ['permissoes.gerenciar']],
    ['Configurações', 'bi-sliders', 'modulos/configuracoes/index.php', ['permissoes.gerenciar']],
    ['Auditoria', 'bi-journal-text', 'modulos/auditoria/index.php', ['auditoria.visualizar']],
];

// Remove títulos de grupos que ficaram sem itens visíveis.
$visiveis = [];
$tituloPendente = null;
foreach ($menu as $item) {
    if (isset($item['titulo'])) {
        $tituloPendente = $item['titulo'];
        continue;
    }
    if ($item[3] !== null && !pode_algum($item[3])) {
        continue;
    }
    if ($tituloPendente !== null) {
        $visiveis[] = ['titulo' => $tituloPendente];
        $tituloPendente = null;
    }
    $visiveis[] = $item;
}

// Descobre o item ativo: o que tiver o prefixo mais longo coincidente com a página atual.
$itemAtivo = null;
$maior = -1;
$scriptAtual = $_SERVER['SCRIPT_NAME'] ?? '';
foreach ($visiveis as $item) {
    if (isset($item['titulo'])) {
        continue;
    }
    if ($item[2] === 'index.php') {
        $prefixo = url('index.php');
        $casa = ($scriptAtual === $prefixo);
    } else {
        $prefixo = url($item[4] ?? (basename($item[2]) === 'index.php' ? dirname($item[2]) . '/' : $item[2]));
        $casa = strpos($scriptAtual, $prefixo) === 0;
    }
    if ($casa && strlen($prefixo) > $maior) {
        $maior = strlen($prefixo);
        $itemAtivo = $item;
    }
}
?>
<aside class="offcanvas-lg offcanvas-start app-sidebar d-print-none" tabindex="-1" id="sidebar">
  <div class="sidebar-brand">
    <img class="sidebar-brand-logo" src="<?= e(asset('assets/img/logo-its.svg')) ?>" alt="ITS">
    <span class="sidebar-brand-texto">
      <strong><?= e($GLOBALS['CONFIG']['app']['nome'] ?? 'Gestão Metalmecânica') ?></strong>
    </span>
    <button type="button" class="btn-close btn-close-white d-lg-none ms-auto" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Fechar"></button>
  </div>
  <nav class="sidebar-nav">
    <?php foreach ($visiveis as $item): ?>
      <?php if (isset($item['titulo'])): ?>
        <div class="sidebar-title"><?= e($item['titulo']) ?></div>
      <?php else:
        $ativo = ($item === $itemAtivo);
      ?>
        <a class="sidebar-link<?= $ativo ? ' active' : '' ?>" href="<?= e(url($item[2])) ?>">
          <i class="bi <?= e($item[1]) ?>"></i><span><?= e($item[0]) ?></span>
        </a>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>
</aside>
