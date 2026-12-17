<?php
/** SAIR DO SISTEMA (somente via POST com CSRF, para evitar logout forçado por links) */
require __DIR__ . '/app/bootstrap.php';

if (is_post() && csrf_verificar()) {
    sair();
    session_iniciar();
    flash('success', 'Você saiu do sistema.');
}
redirect('login.php');
