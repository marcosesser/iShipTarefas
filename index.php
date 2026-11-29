<?php
require_once __DIR__ . '/auth.php';
exige_login_pagina();
$u = usuario_logado();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>iShipTarefas</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="topo">
    <strong>iShipTarefas</strong>
    <div>
        <span>Olá, <?= htmlspecialchars($u['nome']) ?></span>
        <?php if (eh_admin($u)): ?>
            <button id="btnUsuarios" class="btn-sec">Usuários</button>
        <?php endif; ?>
        <button id="btnNovaColuna" class="btn-sec">+ Coluna</button>
        <a href="logout.php" class="btn-sec">Sair</a>
    </div>
</header>

<main id="quadro"></main>

<!-- Modal genérico -->
<div id="modal" class="modal oculto">
    <div class="modal-conteudo">
        <div class="modal-topo">
            <h2 id="modalTitulo"></h2>
            <button id="modalFechar">×</button>
        </div>
        <div id="modalCorpo"></div>
    </div>
</div>

<script>
    window.USUARIO = <?= json_encode([
        'id' => $u['id'], 'nome' => $u['nome'], 'is_admin' => eh_admin($u)
    ], JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="assets/app.js"></script>
</body>
</html>