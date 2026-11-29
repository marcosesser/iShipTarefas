<?php
require_once __DIR__ . '/../auth.php';
$u  = exige_login_api();
$m  = $_SERVER['REQUEST_METHOD'];
$db = db();

/** Extensões que nunca são gravadas no servidor (podem ser executadas pelo Apache/PHP) */
const EXTENSOES_BLOQUEADAS = [
    'php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'inc',
    'pl', 'py', 'cgi', 'asp', 'aspx', 'jsp', 'exe', 'com', 'bat', 'cmd', 'msi',
    'sh', 'vbs', 'hta', 'dll', 'ini', 'htaccess', 'htpasswd', 'js',
];

/** Retorna a linha com chaves em minúsculo ou null */
function linha_assoc(PDOStatement $st): ?array
{
    $r = $st->fetch();
    return $r ? array_change_key_case($r, CASE_LOWER) : null;
}

/** Descobre a tarefa a que um evento pertence */
function tarefa_do_evento(int $eventoId): ?int
{
    $st = db()->prepare('SELECT TAREFA_ID FROM EVENTOS WHERE ID = ?');
    $st->execute([$eventoId]);
    $r = linha_assoc($st);
    return $r ? (int)$r['tarefa_id'] : null;
}

/** Permissão sobre o alvo do anexo (tarefa ou evento) */
function pode_acessar_anexo(array $u, ?int $tarefaId, ?int $eventoId, bool $escrita): bool
{
    if ($eventoId) {
        if ($escrita) return pode_editar_evento($u, $eventoId);
        $tid = tarefa_do_evento($eventoId);
        return $tid !== null && pode_ver_tarefa($u, $tid);
    }
    if ($tarefaId) {
        return $escrita ? pode_editar_tarefa($u, $tarefaId) : pode_ver_tarefa($u, $tarefaId);
    }
    return false;
}

/* ---------- Download (deve vir antes da listagem) ---------- */
if ($m === 'GET' && isset($_GET['download'])) {
    $id = (int)$_GET['download'];
    $st = $db->prepare('SELECT TAREFA_ID, EVENTO_ID, NOME_ORIGINAL, CAMINHO, MIME_TYPE FROM ANEXOS WHERE ID = ?');
    $st->execute([$id]);
    $a = linha_assoc($st);
    if (!$a) json_error('Anexo não encontrado.', 404);

    $tid = $a['tarefa_id'] !== null ? (int)$a['tarefa_id'] : null;
    $eid = $a['evento_id'] !== null ? (int)$a['evento_id'] : null;
    if (!pode_acessar_anexo($u, $tid, $eid, false)) json_error('Sem acesso.', 403);

    $abs  = realpath(__DIR__ . '/../' . $a['caminho']);
    $base = realpath(UPLOAD_DIR);
    if (!$abs || !$base || strpos($abs, $base) !== 0 || !is_file($abs)) {
        json_error('Arquivo não encontrado no servidor.', 404);
    }

    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($abs));
    header('X-Content-Type-Options: nosniff');
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($a['nome_original']));
    readfile($abs);
    exit;
}

/* ---------- Listagem ---------- */
if ($m === 'GET') {
    $tarefaId = isset($_GET['tarefa_id']) ? (int)$_GET['tarefa_id'] : null;
    $eventoId = isset($_GET['evento_id']) ? (int)$_GET['evento_id'] : null;
    if (!pode_acessar_anexo($u, $tarefaId, $eventoId, false)) json_error('Sem acesso.', 403);

    if ($eventoId) {
        $st = $db->prepare('SELECT ID, NOME_ORIGINAL, MIME_TYPE, TAMANHO, ENVIADO_POR, ENVIADO_EM
                              FROM ANEXOS WHERE EVENTO_ID = ? ORDER BY ENVIADO_EM, ID');
        $st->execute([$eventoId]);
    } else {
        $st = $db->prepare('SELECT ID, NOME_ORIGINAL, MIME_TYPE, TAMANHO, ENVIADO_POR, ENVIADO_EM
                              FROM ANEXOS WHERE TAREFA_ID = ? AND EVENTO_ID IS NULL ORDER BY ENVIADO_EM, ID');
        $st->execute([$tarefaId]);
    }
    json_out(['ok' => true, 'dados' => fetch_all_lower($st)]);
}

/* ---------- Envio (tarefa ou evento) ---------- */
if ($m === 'POST') {
    $tarefaId = isset($_POST['tarefa_id']) ? (int)$_POST['tarefa_id'] : null;
    $eventoId = isset($_POST['evento_id']) ? (int)$_POST['evento_id'] : null;

    if (!pode_acessar_anexo($u, $tarefaId, $eventoId, true)) json_error('Sem permissão para anexar.', 403);

    if (empty($_FILES['arquivo']) || $_FILES['arquivo']['error'] !== UPLOAD_ERR_OK) {
        json_error('Falha no envio do arquivo. Verifique o tamanho (máx. 50 MB).');
    }
    $f = $_FILES['arquivo'];
    if ($f['size'] > UPLOAD_MAX_BYTES) json_error('Arquivo acima de 50 MB.');

    $nomeOriginal = basename($f['name']);
    // trim remove espaços e pontos finais, que o Windows ignora ("shell.php. " vira "shell.php")
    $ext = strtolower(trim(pathinfo($nomeOriginal, PATHINFO_EXTENSION), " .\t"));
    if (in_array($ext, EXTENSOES_BLOQUEADAS, true)) {
        json_error('Tipo de arquivo não permitido por segurança.', 400);
    }

    if ($eventoId) {
        $tarefaId = tarefa_do_evento($eventoId);
        if (!$tarefaId) json_error('Evento não encontrado.', 404);
    }

    $pasta = UPLOAD_DIR . "tarefa_{$tarefaId}" . DIRECTORY_SEPARATOR;
    if (!is_dir($pasta) && !mkdir($pasta, 0775, true)) {
        json_error('Não foi possível criar a pasta de anexos no servidor.', 500);
    }

    $nomeArmazenado = bin2hex(random_bytes(16)) . ($ext !== '' ? ".$ext" : '');
    $caminhoAbs = $pasta . $nomeArmazenado;
    $caminhoRel = "uploads/tarefa_{$tarefaId}/" . $nomeArmazenado;

    if (!move_uploaded_file($f['tmp_name'], $caminhoAbs)) {
        json_error('Não foi possível salvar o arquivo no servidor.', 500);
    }

    $db->prepare(
        'INSERT INTO ANEXOS (ID, TAREFA_ID, EVENTO_ID, NOME_ORIGINAL, NOME_ARMAZENADO, CAMINHO, MIME_TYPE, TAMANHO, ENVIADO_POR)
         VALUES (NEXT VALUE FOR GEN_ANEXOS_ID, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $eventoId ? null : $tarefaId,
        $eventoId ?: null,
        $nomeOriginal,
        $nomeArmazenado,
        $caminhoRel,
        'application/octet-stream',
        $f['size'],
        $u['id'],
    ]);
    json_out(['ok' => true]);
}

/* ---------- Exclusão ---------- */
if ($m === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    $st = $db->prepare('SELECT TAREFA_ID, EVENTO_ID, CAMINHO FROM ANEXOS WHERE ID = ?');
    $st->execute([$id]);
    $a = linha_assoc($st);
    if (!$a) json_error('Anexo não encontrado.', 404);

    $tid = $a['tarefa_id'] !== null ? (int)$a['tarefa_id'] : null;
    $eid = $a['evento_id'] !== null ? (int)$a['evento_id'] : null;
    if (!pode_acessar_anexo($u, $tid, $eid, true)) json_error('Sem permissão para excluir.', 403);

    $abs = __DIR__ . '/../' . $a['caminho'];
    if (is_file($abs)) @unlink($abs);
    $db->prepare('DELETE FROM ANEXOS WHERE ID = ?')->execute([$id]);
    json_out(['ok' => true]);
}

json_error('Método não suportado.', 405);