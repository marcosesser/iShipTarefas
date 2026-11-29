<?php
require_once __DIR__ . '/../auth.php';
$u  = exige_login_api();
$m  = $_SERVER['REQUEST_METHOD'];
$db = db();
$in = $m === 'GET' ? [] : (json_decode(file_get_contents('php://input'), true) ?? []);

// Listagem: qualquer usuário logado (necessária para liberar acesso às tarefas)
if ($m === 'GET') {
    $rows = fetch_all_lower($db->query('SELECT ID, LOGIN, NOME, IS_ADMIN, ATIVO FROM USUARIOS ORDER BY NOME'));
    json_out(['ok' => true, 'dados' => $rows]);
}

// Cadastro e edição: apenas administradores
if (!pode_gerenciar_usuarios($u)) json_error('Apenas administradores.', 403);

try {
    if ($m === 'POST') {
        $login = trim($in['login'] ?? '');
        $nome  = trim($in['nome'] ?? '');
        $senha = (string)($in['senha'] ?? '');

        if ($login === '' || $nome === '') json_error('Login e nome são obrigatórios.');
        if (strlen($senha) < 6) json_error('A senha deve ter no mínimo 6 caracteres.');

        $db->prepare(
            'INSERT INTO USUARIOS (ID, LOGIN, NOME, SENHA_HASH, IS_ADMIN, ATIVO)
             VALUES (NEXT VALUE FOR GEN_USUARIOS_ID, ?, ?, ?, ?, ?)'
        )->execute([
            $login,
            $nome,
            password_hash($senha, PASSWORD_BCRYPT),
            !empty($in['is_admin']) ? 1 : 0,
            array_key_exists('ativo', $in) && $in['ativo'] === false ? 0 : 1,
        ]);
        json_out(['ok' => true]);
    }

    if ($m === 'PUT') {
        $id    = (int)($in['id'] ?? 0);
        $nome  = trim($in['nome'] ?? '');
        $admin = !empty($in['is_admin']) ? 1 : 0;
        $ativo = !empty($in['ativo']) ? 1 : 0;
        $senha = (string)($in['senha'] ?? '');

        if ($id <= 0) json_error('Usuário inválido.');
        if ($nome === '') json_error('Nome obrigatório.');
        if ($id === (int)$u['id'] && (!$admin || !$ativo)) {
            json_error('Você não pode remover seu próprio acesso de administrador nem desativar sua conta.');
        }

        $db->prepare('UPDATE USUARIOS SET NOME = ?, IS_ADMIN = ?, ATIVO = ? WHERE ID = ?')
           ->execute([$nome, $admin, $ativo, $id]);

        if ($senha !== '') {
            if (strlen($senha) < 6) json_error('A senha deve ter no mínimo 6 caracteres.');
            $db->prepare('UPDATE USUARIOS SET SENHA_HASH = ? WHERE ID = ?')
               ->execute([password_hash($senha, PASSWORD_BCRYPT), $id]);
        }
        json_out(['ok' => true]);
    }
} catch (PDOException $e) {
    error_log('usuarios.php: ' . $e->getMessage());
    json_error('Não foi possível salvar. Verifique se o login já existe.', 409);
}

json_error('Método não suportado.', 405);