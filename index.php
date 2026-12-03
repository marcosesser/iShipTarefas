<?php
require_once __DIR__ . '/auth.php';

exige_login_pagina();
$u = usuario_logado();
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0079bf">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="iShipTarefas">
<link rel="manifest" href="./manifest.webmanifest">
<link rel="icon" href="./assets/icon-192.svg" type="image/svg+xml">
<title>iShipTarefas</title>
<link rel="stylesheet" href="assets/style.css?v=5">
</head>
<body class="pagina-app">

<button type="button"
        id="sidebarOverlay"
        class="sidebar-overlay"
        aria-label="Fechar menu"
        hidden></button>

<aside id="menuLateral" class="menu-lateral" aria-label="Menu principal">
  <div class="menu-marca">
    <strong>iShipTarefas</strong>
    <button type="button"
            id="btnFecharMenu"
            class="menu-fechar"
            aria-label="Fechar menu">×</button>
  </div>

  <div class="menu-usuario">
    <span>Olá,</span>
    <strong><?= htmlspecialchars($u['nome'], ENT_QUOTES, 'UTF-8') ?></strong>
  </div>

  <nav class="menu-links">
    <a href="index.php" class="menu-link ativo">Quadro de tarefas</a>
    <a href="obrigacoes.php" class="menu-link">Obrigações acessórias</a>

    <?php if (eh_admin($u)): ?>
      <button type="button" id="btnUsuarios" class="menu-link menu-botao">
        Usuários
      </button>
    <?php endif; ?>

    <button type="button" id="btnNovaColuna" class="menu-link menu-botao">
      + Nova coluna
    </button>

    <button type="button" id="pwaInstallButton" class="menu-link menu-botao">
      Instalar aplicativo
    </button>
  </nav>

  <div class="menu-rodape">
    <a href="logout.php" class="menu-link">Sair</a>
  </div>
</aside>

<div class="conteudo-app">
  <header class="topo topo-app">
    <button type="button"
            id="btnAbrirMenu"
            class="botao-menu-mobile"
            aria-label="Abrir menu"
            aria-expanded="false"
            aria-controls="menuLateral">☰</button>
    <strong>Quadro de tarefas</strong>
    <span class="topo-usuario">
      <?= htmlspecialchars($u['nome'], ENT_QUOTES, 'UTF-8') ?>
    </span>
  </header>

  <main id="quadro"></main>
</div>

<div id="modal" class="modal oculto">
  <div class="modal-conteudo">
    <div class="modal-topo">
      <h2 id="modalTitulo"></h2>
      <button id="modalFechar" type="button" aria-label="Fechar">×</button>
    </div>
    <div id="modalCorpo"></div>
  </div>
</div>

<script>
window.USUARIO = <?= json_encode([
    'id' => $u['id'],
    'nome' => $u['nome'],
    'is_admin' => eh_admin($u),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="assets/app.js?v=1"></script>
<script src="assets/pwa.js?v=2"></script>
<script src="assets/menu-lateral.js?v=2"></script>
</body>
</html>