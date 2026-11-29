<?php
require_once __DIR__ . '/../auth.php';
$u  = exige_login_api();
$m  = $_SERVER['REQUEST_METHOD'];
$db = db();
$in = $m === 'GET' ? [] : (json_decode(file_get_contents('php://input'), true) ?? []);

// Listagem: qualquer usuário logado vê o quadro
if ($m === 'GET') {
    $cols = fetch_all_lower($db->query('SELECT ID, NOME, ORDEM FROM COLUNAS ORDER BY ORDEM, ID'));
    json_out(['ok' => true, 'dados' => $cols]);
}

// Demais operações: somente administradores
if (!pode_gerenciar_colunas($u)) json_error('Apenas administradores podem alterar as colunas.', 403);

if ($m === 'POST') {
    $nome = trim($in['nome'] ?? '');
    if ($nome === '') json_error('Nome obrigatório.');
    $db->prepare(
        'INSERT INTO COLUNAS (ID, NOME, ORDEM, CRIADO_POR)
         VALUES (NEXT VALUE FOR GEN_COLUNAS_ID, ?,
                 (SELECT COALESCE(MAX(ORDEM),0)+1 FROM COLUNAS), ?)'
    )->execute([$nome, $u['id']]);
    json_out(['ok' => true]);
}

if ($m === 'PUT') {
    $acao = $in['acao'] ?? '';
    if ($acao === 'renomear') {
        $nome = trim($in['nome'] ?? '');
        if ($nome === '') json_error('Nome obrigatório.');
        $db->prepare('UPDATE COLUNAS SET NOME = ? WHERE ID = ?')
           ->execute([$nome, (int)($in['id'] ?? 0)]);
    } elseif ($acao === 'ordenar') {
        $ids = $in['ids'] ?? [];
        if (!is_array($ids) || !$ids) json_error('Lista de colunas inválida.');
        $st = $db->prepare('UPDATE COLUNAS SET ORDEM = ? WHERE ID = ?');
        foreach ($ids as $i => $id) {
            $st->execute([$i + 1, (int)$id]);
        }
    } else {
        json_error('Ação desconhecida.');
    }
    json_out(['ok' => true]);
}

if ($m === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) json_error('Coluna inválida.');
    $db->prepare('DELETE FROM COLUNAS WHERE ID = ?')->execute([$id]);
    json_out(['ok' => true]);
}

json_error('Método não suportado.', 405);