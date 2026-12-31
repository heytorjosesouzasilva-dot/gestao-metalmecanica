<?php
/**
 * CABEÇALHO (componente reutilizável)
 * Variáveis opcionais antes do require:
 *   $pageTitle  - título da página
 *   $usarGraficos - true para carregar o Chart.js
 */
$usuarioLayout = usuario_atual();
$appNome = MARCA;
$pageTitle = $pageTitle ?? $appNome;
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> | <?= e($appNome) ?></title>
  <meta name="theme-color" content="#181D26">
  <link rel="icon" href="<?= e(asset('assets/img/icone-its.svg')) ?>" type="image/svg+xml">
  <link rel="icon" href="<?= e(asset('assets/img/favicon.ico')) ?>" sizes="any">
  <!-- Atalho na tela de início (iPhone/Android): ícone, nome e abertura em tela cheia -->
  <link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
  <link rel="apple-touch-icon" href="<?= e(asset('assets/img/apple-touch-icon.png')) ?>">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="ITS">
  <meta name="apple-mobile-web-app-status-bar-style" content="black">
  <link rel="preload" href="<?= e(url('assets/vendor/fonts/open-sans-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="<?= e(asset('assets/vendor/fonts/open-sans.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('assets/vendor/bootstrap/css/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body>
<?php if ($usuarioLayout): ?>
<div class="app-wrapper">
  <?php require __DIR__ . '/sidebar.php'; ?>
  <div class="app-main">
    <header class="app-topbar d-print-none">
      <button class="btn btn-link text-dark d-lg-none p-0 me-3" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-label="Abrir menu">
        <i class="bi bi-list fs-3"></i>
      </button>
      <h1 class="h5 mb-0 flex-grow-1 text-truncate"><?= e($pageTitle) ?></h1>
      <div class="dropdown">
        <button class="btn btn-light dropdown-toggle d-flex align-items-center gap-2" data-bs-toggle="dropdown">
          <span class="avatar"><?= e(mb_strtoupper(mb_substr($usuarioLayout['nome'], 0, 1))) ?></span>
          <span class="d-none d-sm-inline text-start lh-sm">
            <span class="d-block small fw-semibold"><?= e($usuarioLayout['nome']) ?></span>
            <span class="d-block text-muted" style="font-size:.75rem"><?= e($usuarioLayout['perfil_nome']) ?></span>
          </span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li><a class="dropdown-item" href="<?= e(url('perfil.php')) ?>"><i class="bi bi-person-gear me-2"></i>Meu perfil / senha</a></li>
          <li><hr class="dropdown-divider"></li>
          <li>
            <form method="post" action="<?= e(url('logout.php')) ?>" class="px-0">
              <?= csrf_campo() ?>
              <button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Sair</button>
            </form>
          </li>
        </ul>
      </div>
    </header>
    <main class="app-content">
<?php else: ?>
<main>
<?php endif; ?>
<?php foreach (flashes() as [$tipoMsg, $textoMsg]): ?>
  <div class="alert alert-<?= e($tipoMsg) ?> alert-dismissible fade show d-print-none" role="alert">
    <?= e($textoMsg) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
  </div>
<?php endforeach; ?>
