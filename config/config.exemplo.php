<?php
/**
 * MODELO DE CONFIGURAÇÃO
 * --------------------------------------------------------------------------
 * 1. Copie este arquivo para "config.php" (na mesma pasta).
 * 2. Preencha os dados do seu MySQL.
 * 3. O arquivo config.php NÃO deve ir para repositórios públicos
 *    (ele já está listado no .gitignore).
 *
 * No XAMPP o padrão é: host 127.0.0.1 | porta 3306 | usuário root | senha vazia ('')
 *
 * No USBWebserver, o padrão costuma ser:
 *   host: 127.0.0.1 | porta: 3307 | usuário: root | senha: usbw
 */
return [
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3307,
        'name'    => 'gestao_metalmecanica',
        'user'    => 'root',
        'pass'    => 'COLOQUE_A_SENHA_AQUI',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'nome'            => 'Gestão Metalmecânica',
        // Deixe vazio ('') para detectar automaticamente a pasta do sistema.
        // Exemplo manual: '/gestao_metalmecanica'
        'base_url'        => '',
        'timezone'        => 'America/Sao_Paulo',
        // Minutos de inatividade até a sessão expirar.
        'sessao_minutos'  => 60,
        // true somente durante o desenvolvimento (mostra detalhes de erros).
        'debug'           => false,
    ],
];
