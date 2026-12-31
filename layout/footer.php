<?php
/** RODAPÉ (componente reutilizável) */
$usuarioLayout = usuario_atual();
?>
<?php if ($usuarioLayout): ?>
    </main>
    <footer class="app-footer d-print-none">
      <?= e($GLOBALS['CONFIG']['app']['nome'] ?? 'Gestão Metalmecânica') ?> &middot; <?= date('Y') ?>
    </footer>
  </div>
</div>
<?php else: ?>
</main>
<?php endif; ?>
<script src="<?= e(asset('assets/vendor/bootstrap/js/bootstrap.bundle.min.js')) ?>"></script>
<?php if (!empty($usarGraficos)): ?>
<script src="<?= e(asset('assets/vendor/chartjs/chart.umd.min.js')) ?>"></script>
<?php endif; ?>
<script src="<?= e(asset('assets/js/app.js')) ?>"></script>
<?php if (!empty($scriptPagina)): ?>
<script src="<?= e(asset($scriptPagina)) ?>"></script>
<?php endif; ?>
</body>
</html>
