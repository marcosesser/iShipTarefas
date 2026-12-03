<?php
require_once __DIR__ . '/../auth.php';
$u = exige_login_api();
$m  = $_SERVER['REQUEST_METHOD'];
$db = db();
$in = $m === 'GET' ? [] : (json_decode(file_get_contents('php://input'), true) ?? []);

if ($m === 'GET') {
    // Retorna tarefas visíveis ao usuário (admin vê todas)
    $sql = 'SELECT t.ID, t.COLUNA_ID, t.TITULO, t.DESCRICAO, t.AUTOR_ID, t.ORDEM,
                   u.NOME AS AUTOR_NOME
              FROM TAREFAS t
              JOIN USUARIOS u ON u.ID = t.AUTOR_ID';
    if (!eh_admin($u)) {
        $sql .= ' WHERE t.AUTOR_ID = ? OR EXISTS (
                    SELECT 1 FROM TAREFA_ACESSO a WHERE a.TAREFA_ID = t.ID AND a.USUARIO_ID = ?)';
        $st = $db->prepare($sql . ' ORDER BY t.COLUNA_ID, t.ORDEM, t.ID');
        $st->execute([$u['id'], $u['id']]);
    } else {
        $st = $db->prepare($sql . ' ORDER BY t.COLUNA_ID, t.ORDEM, t.ID');
        $st->execute();
    }
    // Para cada tarefa, lista quem tem acesso liberado (útil para o autor)
    $tarefas = fetch_all_lower($st);
    foreach ($tarefas as &$t) {
        $a = $db->prepare('SELECT USUARIO_ID FROM TAREFA_ACESSO WHERE TAREFA_ID = ?');
        $a->execute([$t['id']]);
        $t['acesso'] = array_map(fn($r) => (int)$r['USUARIO_ID'], fetch_all_lower($a));
    }
    json_out(['ok' => true, 'dados' => $tarefas]);
}

if ($m === 'POST') {
    // Criar tarefa (cabeçalho), já com o acesso liberado no cadastro
    $titulo   = trim($in['titulo'] ?? '');
    $colunaId = (int)($in['coluna_id'] ?? 0);
    if ($titulo === '' || !$colunaId) json_error('Título e coluna são obrigatórios.');

    $st = $db->prepare(
        'INSERT INTO TAREFAS (ID, COLUNA_ID, TITULO, DESCRICAO, AUTOR_ID, ORDEM)
         VALUES (NEXT VALUE FOR GEN_TAREFAS_ID, ?, ?, ?, ?,
                 (SELECT COALESCE(MAX(ORDEM),0)+1 FROM TAREFAS WHERE COLUNA_ID = ?))
         RETURNING ID'
    );
    $st->execute([$colunaId, $titulo, $in['descricao'] ?? '', $u['id'], $colunaId]);
    $novoId = (int)$st->fetchColumn();

    $ins = $db->prepare('INSERT INTO TAREFA_ACESSO (TAREFA_ID, USUARIO_ID) VALUES (?, ?)');
    foreach (($in['usuarios'] ?? []) as $uid) {
        if ((int)$uid !== (int)$u['id']) $ins->execute([$novoId, (int)$uid]);
    }
    json_out(['ok' => true, 'id' => $novoId]);
}

if ($m === 'PUT') {
    $acao = $in['acao'] ?? 'editar';
    $id   = (int)($in['id'] ?? 0);

    // Mover/reordenar: qualquer usuário que possa VER a tarefa pode mover? Aqui exigimos edição (só autor)
    // Para permitir reordenação por quem pode ver, troque pode_editar_tarefa por pode_ver_tarefa.
    if (!pode_editar_tarefa($u, $id)) json_error('Somente o autor pode alterar esta tarefa.', 403);

    if ($acao === 'editar') {
        $db->prepare(
            'UPDATE TAREFAS SET TITULO = ?, DESCRICAO = ?, ATUALIZADO_EM = CURRENT_TIMESTAMP WHERE ID = ?'
        )->execute([trim($in['titulo']), $in['descricao'] ?? '', $id]);
    }

    if ($acao === 'mover') {
        // Move para outra coluna e define a nova posição (lista de IDs da coluna destino)
        $colDestino = (int)$in['coluna_id'];
        $db->prepare('UPDATE TAREFAS SET COLUNA_ID = ? WHERE ID = ?')->execute([$colDestino, $id]);
        $st = $db->prepare('UPDATE TAREFAS SET ORDEM = ? WHERE ID = ?');
        foreach ($in['ids'] as $i => $tid) $st->execute([$i + 1, (int)$tid]);
    }

    if ($acao === 'acesso') {
        // Define a lista de usuários liberados para a tarefa
        $db->prepare('DELETE FROM TAREFA_ACESSO WHERE TAREFA_ID = ?')->execute([$id]);
        $ins = $db->prepare('INSERT INTO TAREFA_ACESSO (TAREFA_ID, USUARIO_ID) VALUES (?, ?)');
        foreach (($in['usuarios'] ?? []) as $uid) {
            if ((int)$uid !== (int)$u['id']) $ins->execute([$id, (int)$uid]);
        }
    }
    json_out(['ok' => true]);
}

if ($m === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if (!pode_editar_tarefa($u, $id)) json_error('Somente o autor pode excluir esta tarefa.', 403);
    $db->prepare('DELETE FROM TAREFAS WHERE ID = ?')->execute([$id]);
    json_out(['ok' => true]);
}

json_error('Método não suportado.', 405);