# Gestão Metalmecânica — PHP + MySQL (PDO)

Sistema web de gestão para o setor metalmecânico: produção diária em 4 etapas, demandas,
estoque de consumíveis, contagem física, ferramentas, metrologia, prestadores/custos e relatórios.
PHP puro e organizado (sem framework), PDO com prepared statements, Bootstrap 5 e Chart.js
(os dois já vêm na pasta `assets/vendor`, então o sistema funciona **sem internet**).

---

## 1. Requisitos

| Item | Versão mínima | Observação |
|---|---|---|
| PHP | **7.4** (testado em 8.3) | extensão `pdo_mysql` habilitada |
| MySQL / MariaDB | MySQL 5.7+ ou MariaDB 10.2+ | exigido pelo seu SQL (triggers com `SIGNAL`) |
| Navegador | qualquer atual | Chrome, Edge, Firefox |

> **Recomendado: XAMPP com PHP 8.2** (https://www.apachefriends.org). Pasta: `C:\xampp\htdocs\gestao_metalmecanica`,
> acesso em `http://localhost/gestao_metalmecanica/`, MySQL na porta **3306**, usuário `root`, senha **vazia**.
>
> **Confira a versão do PHP do seu USBWebserver.** Versões antigas do USBWebserver trazem PHP 5.x,
> que **não** roda este sistema. Para ver: crie `info.php` com `<?php phpinfo();` na pasta `root`
> e abra no navegador. Se for menor que 7.4, atualize o USBWebserver (ou troque a pasta `php` dele
> por uma versão nova do PHP para Windows) ou use XAMPP/Laragon — o código é o mesmo.

---

## 2. Instalação no USBWebserver (passo a passo)

1. **Copie a pasta** `gestao_metalmecanica` para dentro de `USBWebserver\root\`.
   Resultado: `USBWebserver\root\gestao_metalmecanica\index.php`.
2. **Abra o `usbwebserver.exe`** e confirme que Apache e MySQL estão verdes.
   Portas padrão: Apache **8080**, MySQL **3307**, usuário **root**, senha **usbw**.
3. **Importe o banco**: abra `http://localhost:8080/phpmyadmin` → aba **Importar** →
   escolha o seu arquivo `banco_gestao_metalmecanica.sql` → **Executar**.
   (O próprio script cria o banco `gestao_metalmecanica`.)
4. **Configure a conexão**: em `config/`, copie `config.exemplo.php` para `config.php`
   e preencha host, porta, usuário e senha. (O `config.php` que acompanha o projeto já está com
   os valores padrão do USBWebserver: 127.0.0.1 / 3307 / root / usbw.)
5. **Acesse** `http://localhost:8080/gestao_metalmecanica/`.
   Na primeira vez o sistema abre a tela **Primeiro acesso** (`instalar.php`) para criar o
   Administrador (a senha é gravada com `password_hash()`). Depois disso a página se bloqueia
   sozinha; se quiser, apague o arquivo `instalar.php`.
6. Entre como administrador e cadastre os demais usuários em **Usuários**
   (perfis Dono, Supervisor e Estoquista).

---

## 3. Estrutura de pastas e finalidade de cada arquivo

```
gestao_metalmecanica/
├── index.php              Dashboard (blocos aparecem conforme as permissões do perfil)
├── login.php              Tela de login
├── logout.php             Sair (somente via POST com token CSRF)
├── instalar.php           Cria o 1º administrador (só funciona com a tabela usuarios vazia)
├── perfil.php             Meus dados / trocar a própria senha
├── .htaccess              Desliga listagem de pastas e bloqueia .sql/.md/.log
├── .gitignore             Impede que config.php e certificados vão para o Git
│
├── config/                CONFIGURAÇÃO (bloqueada para acesso pelo navegador)
│   ├── config.exemplo.php Modelo sem senha (pode ir para repositório público)
│   └── config.php         Seus dados reais do banco (NÃO publicar)
│
├── app/                   NÚCLEO (bloqueado para acesso pelo navegador)
│   ├── bootstrap.php      Carregado no topo de toda página: config, sessão, funções, segurança
│   ├── database.php       Conexão PDO, atalhos db_all/db_one/db_exec, transações, erros amigáveis
│   ├── session.php        Sessão segura (HttpOnly, SameSite) e expiração por inatividade
│   ├── csrf.php           Token CSRF + token de envio único (impede gravação duplicada)
│   ├── auth.php           Login (password_verify), usuário logado, logout, limite de tentativas
│   ├── permissions.php    pode(), exigir_permissao() — bloqueio no servidor com página 403
│   ├── audit.php          Grava a trilha na tabela auditoria
│   ├── helpers.php        Escape XSS e(), URLs, mensagens, validação, formatação BR, paginação
│   ├── constantes.php     Listas iguais aos ENUMs do banco
│   ├── producao.php       Funções da produção (etapas, saldos, supervisores, consumíveis)
│   └── relatorios.php     Definição dos 9 relatórios (tela, PDF e Excel usam a mesma fonte)
│
├── layout/                COMPONENTES REUTILIZÁVEIS
│   ├── header.php         Cabeçalho HTML, barra superior e mensagens
│   ├── sidebar.php        Menu lateral filtrado por permissão
│   └── footer.php         Rodapé e scripts
│
├── assets/
│   ├── css/app.css        Visual do sistema (inclui regras de impressão/PDF)
│   ├── js/app.js          Confirmações, bloqueio de duplo clique, utilidades numéricas
│   ├── js/producao.js     Prévia de saldos e linhas de consumo no apontamento
│   ├── js/dashboard.js    Gráficos do dashboard
│   └── vendor/            Bootstrap 5.3, Bootstrap Icons e Chart.js (locais, sem CDN)
│
├── modulos/               MÓDULOS (uma pasta por área)
│   ├── usuarios/          index (lista) · form (cadastro/edição)
│   ├── permissoes/        Matriz de permissões por perfil
│   ├── configuracoes/     Dias de alerta de calibração · atalho para Locais
│   ├── auditoria/         Consulta da trilha de auditoria
│   ├── demandas/          index (pesquisa/filtros) · form · ver (detalhes e status)
│   ├── producao/          index (saldos + lista) · apontar · ver · ajuste
│   ├── estoque/           index · consumivel_form · entrada · ajuste · historico · consumo
│   │                      contagens (lista) · contagem (contagem física e ajustes)
│   ├── ferramentas/       index · form · movimentar (retirada/devolução) · historico · locais
│   ├── metrologia/        index (alertas) · form · ver (calibrações) · certificado (download)
│   ├── prestadores/       index · form
│   ├── despesas/          index (por período/prestador/demanda) · form · custos
│   └── relatorios/        index (9 relatórios, PDF e Excel)
│
├── uploads/certificados/  Certificados de calibração (acesso direto bloqueado)
└── docs/                  SQL opcional
```

**Padrão de cada página** (fácil de estudar e repetir):

```php
require dirname(__DIR__, 2) . '/app/bootstrap.php';  // 1. carrega o núcleo
exigir_permissao('demandas.gerenciar');              // 2. bloqueia quem não pode
if (is_post()) { exigir_post_valido(); ... }         // 3. valida CSRF e os dados, grava
$pageTitle = '...'; require APP_ROOT . '/layout/header.php';   // 4. desenha
...HTML com e($valor)...                              //    sempre escapando a saída
require APP_ROOT . '/layout/footer.php';
```

---

## 4. Etapas desenvolvidas e como testar cada uma

| Etapa | O que foi feito | Como testar |
|---|---|---|
| 1. Conexão e autenticação | config, PDO, sessão, CSRF, login/logout, instalação do 1º admin, layout | Acesse o sistema → crie o admin → entre. Erre a senha 5 vezes: bloqueio de 60 s. |
| 2. Usuários e permissões | CRUD de usuários, matriz de permissões, configurações, auditoria | Crie um usuário de cada perfil. Entre como Dono e abra `modulos/usuarios/index.php` direto na barra: **Acesso negado (403)**. |
| 3. Demandas | Cadastro, edição, pesquisa por código, filtros por período/situação/prazo, alteração de status | Cadastre com prazo anterior ao recebimento: erro. Filtre por "Próximo do prazo". |
| 4. Produção diária | Apontamento com entrada de tubos + 3 passagens entre etapas, demanda opcional, consumos; saldos calculados pelo histórico | Entre como Supervisor → Novo apontamento → 10 tubos recebidos, saem 10 / entram 18 seções. Tente tirar 11 de 10: bloqueado. |
| 5. Consumíveis e contagem | Cadastro, entrada, ajuste justificado, histórico, consumo por dia/período, alerta de mínimo, contagem física com diferença e ajuste | Como Estoquista: entrada de 20 un. → contagem → informe 15 → ajuste com justificativa. Ajustar de novo: bloqueado. |
| 6. Ferramentas | Cadastro, local, estado, retirada, devolução, posse por responsável, histórico | Retire 2 → tente devolver 5: bloqueado. Reduza o total abaixo do que está em posse: bloqueado. |
| 7. Metrologia | Instrumentos, calibrações com laboratório e certificado (PDF/JPG/PNG), alertas | Defina 30 dias em Configurações; calibração vencendo em 9 dias fica amarela; sem calibração fica vermelha. |
| 8. Prestadores e custos | Prestadores, despesas, consultas por período/prestador/demanda, custos da produção | Lance uma despesa sem demanda: ela aparece como "Sem vínculo / não atribuível". |
| 9. Relatórios | 9 relatórios com filtro de datas, botão **PDF/Imprimir** e **Excel** | Abra "Produção diária" → Excel (abre direto no Excel) → PDF (escolha "Salvar como PDF"). |
| 10. Dashboard | Saldos das 4 etapas, produção de hoje, gráficos, estoque baixo, demandas, custos, calibração | Compare o dashboard do Admin com o do Dono: o Dono não vê nenhum botão de ação. |

---

## 5. Perfis e permissões (vêm do banco)

| Módulo | Administrador | Dono | Supervisor | Estoquista |
|---|---|---|---|---|
| Dashboard / relatórios | ✔ | ✔ (só leitura) | blocos de produção | blocos de estoque |
| Usuários, permissões, auditoria | ✔ | — | — | — |
| Demandas | gerencia | consulta | consulta | — |
| Produção | aponta | consulta | **aponta** | — |
| Estoque | tudo | consulta | consulta | **cadastra, entrada, contagem, ajuste** |
| Ferramentas / metrologia | gerencia | consulta | — | — |
| Prestadores / despesas | gerencia | consulta | — | — |

As permissões são conferidas **no PHP** em cada página e em cada ação (POST), não só no menu.
A tela de permissões impede dar ao Dono qualquer permissão que não seja de visualização.

---

## 6. Regras de negócio importantes

- **Produção:** cada passagem grava quanto **saiu** da origem e quanto **entrou** no destino
  (sem proporção fixa). O saldo de cada etapa é a soma das movimentações gravadas
  (`vw_saldos_etapas`). Como o material sai da origem ao entrar no destino, **nunca é contado duas vezes**.
- **Uma única transação PDO** por apontamento: cabeçalho, movimentações e consumos. Se algo falhar
  (saldo insuficiente, estoque insuficiente), nada é gravado.
- **Baixa de estoque automática e única:** o PHP grava só o `consumos_producao`; o trigger do banco
  gera a saída. A chave única do banco e o token de envio único impedem baixa duplicada.
- **Sem devolução de consumíveis:** não existe tela, botão nem tipo de movimento para isso.
  Correções são feitas por **ajuste justificado**.
- **Histórico imutável:** movimentações não são editadas nem excluídas (os triggers bloqueiam);
  corrige-se com um ajuste, que fica na auditoria.
- **Custos por demanda** só quando há vínculo registrado. O que não tem vínculo aparece separado.

---

## 7. Segurança implementada

`password_hash`/`password_verify` · PDO com prepared statements (sem concatenar dados do usuário)
· validação no servidor de todos os campos · escape de saída com `e()` (XSS) · token CSRF em todos
os formulários · sessão com `HttpOnly`/`SameSite`, ID regenerado no login e expiração por inatividade
· verificação de permissão em todas as páginas e ações · páginas sem login redirecionam para o login
· pastas `config/`, `app/`, `layout/` e `uploads/` bloqueadas por `.htaccess` · upload de certificado
validado por extensão e conteúdo, entregue só a usuários com permissão · CSV protegido contra
injeção de fórmulas · auditoria de logins, alterações, ajustes e exportações.

---

## 8. Banco de dados

**Nenhuma alteração de estrutura foi feita.** O sistema usa as tabelas, triggers e views
exatamente como estão no seu SQL. Opcional (apenas dados, não estrutura): o arquivo
`docs/opcional_acentos_etapas.sql` corrige a acentuação dos nomes das etapas
("Secoes" → "Seções") exibidos nas telas.

## 9. Limitações conhecidas

- **PDF** é gerado pela janela de impressão do navegador ("Salvar como PDF"), sem biblioteca extra.
- **Excel** é exportado em CSV (separador `;`, UTF-8), que o Excel abre diretamente.
- Testado em PHP 8.3 + MariaDB 10.11 (modo SQL estrito). Não foi testado dentro do USBWebserver em si.

## 10. App Android

O app (pasta `android/`) mostra o sistema em tela cheia no celular. **O sistema continua rodando no PC** (XAMPP) e o celular acessa pelo Wi-Fi.

**APK pronto:** `android/apk/GestaoMetalmecanica.apk`.

### Como usar
1. No PC: inicie **Apache** e **MySQL** no XAMPP.
2. Descubra o IP do PC: Prompt de Comando → `ipconfig` → "Endereço IPv4" (ex.: `192.168.0.10`).
3. Libere o Apache no firewall do Windows. Na primeira vez que o Apache abrir, marque "Redes privadas" e clique em **Permitir**. Se o aviso não aparecer: Painel de Controle → Firewall do Windows Defender → Permitir um aplicativo → marque o "Apache HTTP Server".
4. Celular no **mesmo Wi-Fi** do PC.
5. Copie o APK para o celular e abra-o. Se pedir, permita "instalar apps desta fonte".
6. Abra o app, digite `http://SEU_IP/gestao_metalmecanica/` e toque em **Salvar e abrir**.

### O que o app faz
- Mantém o login. As permissões continuam sendo checadas no PHP, como no navegador.
- Faz upload de certificados (metrologia) pela câmera/arquivos do celular.
- Baixa o Excel dos relatórios e os certificados para a pasta **Downloads**.
- O botão **PDF / Imprimir** abre a impressão do Android, onde também dá para **Salvar como PDF**.
- **Puxe a página para baixo** para atualizar. Rolar o menu lateral não dispara a atualização.
- Botão Voltar: volta uma página. Na primeira página, mostra o menu **Recarregar / Alterar endereço do servidor / Sair**.
- Avisa se o "Android System WebView" do celular estiver desatualizado.
- Requer Android 7.0 ou mais novo.

### Compilar de novo (opcional)
Abra a pasta `android/` no Android Studio e use *Build → Build APK(s)*. Pela linha de comando, com o Android SDK instalado: `./gradlew assembleRelease`. O workflow `.github/workflows/android.yml` também gera o APK no GitHub Actions, se o Actions estiver habilitado na conta.

A chave `android/app/debug.keystore` é a chave padrão de depuração do Android, com senha pública "android". Ela existe só para que cada APK novo instale por cima do anterior. Não dá acesso a nada do sistema.

## 11. Identidade visual (ITS) e velocidade

**Cores e logo** seguem o site da ITS Inovações Tecnológicas Sustentáveis:
- Cores: azul-escuro `#181D26` e dourado `#F9D56C` / `#CCA43B`.
- Fonte: Open Sans, local em `assets/vendor/fonts/`, funciona sem internet.
- Logo vetorial em `assets/img/`: `logo-its.svg` (branco), `logo-its-escuro.svg` e `icone-its.svg`.
- As cores ficam em variáveis no topo de `assets/css/app.css`.

**Velocidade:**
- CSS, JS, fontes e imagens ficam em cache no navegador/app (`.htaccess`). Cada arquivo leva `?v=<data>` no endereço, então uma alteração chega na hora, sem precisar limpar o cache.
- HTML/CSS/JS vão compactados (gzip), se o `mod_deflate` estiver ativo.
- **Recomendado no XAMPP (deixa o PHP bem mais rápido):** abra `C:\xampp\php\php.ini` e confira se existem estas linhas, sem `;` na frente:
  ```
  zend_extension=opcache
  opcache.enable=1
  ```
  Depois reinicie o Apache.
- Opcional: em `C:\xampp\apache\conf\httpd.conf`, tire o `#` da frente de `LoadModule deflate_module`, `LoadModule expires_module` e `LoadModule headers_module`. Depois reinicie o Apache.

## 12. iPhone (atalho na tela de início)

O APK é só para Android. No iPhone, o sistema vira um "app" pelo Safari:

1. iPhone no **mesmo Wi-Fi** do PC.
2. Abra o **Safari** em `http://SEU_IP/gestao_metalmecanica/`.
3. Toque em **Compartilhar** (quadrado com seta para cima) → **Adicionar à Tela de Início** → **Adicionar**.

Aparece o ícone **ITS** na tela do iPhone. Ele abre o sistema em tela cheia, sem a barra do Safari.

Isso também funciona no Android pelo Chrome: menu ⋮ → **Adicionar à tela inicial**.

Detalhes:
- **PDF / Imprimir** abre no Safari, onde ficam a impressão e o "Salvar em Arquivos".
- Se o iPhone fechar o atalho da memória, pode pedir login de novo.
- Arquivos usados: `manifest.webmanifest` e os ícones em `assets/img/` (`apple-touch-icon.png`, `icone-app-192.png`, `icone-app-512.png`).
