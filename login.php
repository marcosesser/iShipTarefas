<?php
require_once __DIR__ . '/auth.php';

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login = trim($_POST['login'] ?? '');
    $senha = $_POST['senha'] ?? '';

    $st = db()->prepare(
        'SELECT ID, LOGIN, NOME, SENHA_HASH, IS_ADMIN, ATIVO
           FROM USUARIOS
          WHERE LOGIN = ?'
    );
    $st->execute([$login]);
    $u = array_change_key_case($st->fetch() ?: [], CASE_LOWER);

    if ($u && (int)$u['ativo'] === 1 && password_verify($senha, $u['senha_hash'])) {
        session_regenerate_id(true);
        $_SESSION['usuario'] = [
            'id'       => (int)$u['id'],
            'login'    => $u['login'],
            'nome'     => $u['nome'],
            'is_admin' => (int)$u['is_admin'],
        ];
        header('Location: index.php');
        exit;
    }

    $erro = 'Usuário ou senha inválidos.';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login - iShipTarefas</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="login-body">
<form method="post" class="login-box">
    <h1>iShipTarefas</h1>
    <?php if ($erro): ?>
        <div class="erro"><?= htmlspecialchars($erro) ?></div>
    <?php endif; ?>
    <label>Usuário
        <input name="login" required autofocus>
    </label>
    <label>Senha
        <input type="password" name="senha" required>
    </label>
    <button type="submit">Entrar</button>
</form>
</body>
</html>