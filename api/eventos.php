<?php
require_once __DIR__ . '/../auth.php';
$u  = exige_login_api();
$m  = $_SERVER['REQUEST_METHOD'];
$db = db();
$in = $m === 'GET' ? [] : (json_decode(file_get_contents('php://input'), true) ?? []);

if ($m === 'GET') {
    $tarefaId = (int)($_GET['tarefa_id'] ?? 0);
    if (!pode_ver_tarefa($u, $tarefaId)) json_error('Sem acesso a esta tarefa.', 403);
    $st = $db->prepare(
        'SELECT e.ID, e.TAREFA_ID, e.TITULO, e.DESCRICAO, e.AUTOR_ID, e.ORDEM,
                u.NOME AS AUTOR_NOME
           FROM EVENTOS e JOIN USUARIOS u ON u.ID = e.AUTOR_ID
          WHERE e.TAREFA_ID = ?
          ORDER BY e.ORDEM, e.ID'
    );
    $st->execute([$tarefaId]);
    json_out(['ok' => true, 'dados' => fetch_all_lower($st)]);
}

if ($m === 'POST') {
    $tarefaId = (int)($in['tarefa_id'] ?? 0);
    $titulo   = trim($in['titulo'] ?? '');
    if (!pode_ver_tarefa($u, $tarefaId)) json_error('Sem acesso a esta tarefa.', 403);
    if ($titulo === '') json_error('Título do evento obrigatório.');
    $db->prepare(
        'INSERT INTO EVENTOS (ID, TAREFA_ID, TITULO, DESCRICAO, AUTOR_ID, ORDEM)
         VALUES (NEXT VALUE FOR GEN_EVENTOS_ID, ?, ?, ?, ?,
                 (SELECT COALESCE(MAX(ORDEM),0)+1 FROM EVENTOS WHERE TAREFA_ID = ?))'
    )->execute([$tarefaId, $titulo, $in['descricao'] ?? '', $u['id'], $tarefaId]);
    json_out(['ok' => true]);
}

if ($m === 'PUT') {
    $id = (int)($in['id'] ?? 0);
    if (!pode_editar_evento($u, $id)) json_error('Sem permissão para editar este evento.', 403);
    $db->prepare(
        'UPDATE EVENTOS SET TITULO = ?, DESCRICAO = ?, ATUALIZADO_EM = CURRENT_TIMESTAMP WHERE ID = ?'
    )->execute([trim($in['titulo']), $in['descricao'] ?? '', $id]);
    json_out(['ok' => true]);
}

if ($m === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if (!pode_excluir_evento($u, $id)) json_error('Sem permissão para excluir este evento.', 403);
    $db->prepare('DELETE FROM EVENTOS WHERE ID = ?')->execute([$id]);
    json_out(['ok' => true]);
}

json_error('Método não suportado.', 405);