<?php
require_once __DIR__ . '/auth.php';

exige_login_pagina();
$u = usuario_logado();

if (!eh_admin($u)) {
    http_response_code(403);
    exit('Apenas administradores podem ver o diagnóstico.');
}

$r = [];

$r['PHP'] = PHP_VERSION;
$r['display_errors'] = ini_get('display_errors');
$r['error_log'] = ini_get('error_log');

foreach (['pdo', 'pdo_firebird', 'mbstring', 'fileinfo', 'iconv', 'json'] as $ext) {
    $r['ext:' . $ext] = extension_loaded($ext) ? 'SIM' : 'NAO';
}

foreach (['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_CHARSET', 'UPLOAD_DIR', 'SESSION_NAME'] as $c) {
    $r['const:' . $c] = defined($c) ? 'definida' : 'AUSENTE';
}

$r['UPLOAD_DIR gravavel'] = is_dir(UPLOAD_DIR)
    ? (is_writable(UPLOAD_DIR) ? 'SIM' : 'SEM PERMISSAO')
    : 'PASTA NAO EXISTE';

$pdo = null;

try {
    $pdo = db();
    $r['conexao'] = 'OK';
} catch (Throwable $e) {
    $r['conexao'] = 'FALHA: ' . $e->getMessage();
}

$tabelas = [
    'USUARIOS', 'COLUNAS', 'TAREFAS', 'TAREFA_ACESSO', 'EVENTOS', 'ANEXOS',
    'OBRIGACOES', 'EMPRESAS', 'EMPRESA_VIGENCIAS', 'VIGENCIA_OBRIGACOES',
    'FERIADOS', 'AGENDAS', 'AGENDA_ITENS',
];

$contagens = [];

if ($pdo !== null) {
    foreach ($tabelas as $t) {
        try {
            $contagens[$t] = (int)$pdo->query('SELECT COUNT(*) FROM ' . $t)->fetchColumn();
        } catch (Throwable $e) {
            $contagens[$t] = 'ERRO: ' . $e->getMessage();
        }
    }
}

$sequencias = [];

if ($pdo !== null) {
    try {
        $st = $pdo->query(
            "SELECT TRIM(RDB\$GENERATOR_NAME) AS NOME
               FROM RDB\$GENERATORS
              WHERE RDB\$SYSTEM_FLAG = 0
              ORDER BY 1"
        );
        $sequencias = array_column($st->fetchAll(PDO::FETCH_ASSOC), 'NOME');
    } catch (Throwable $e) {
        $sequencias = ['ERRO: ' . $e->getMessage()];
    }
}

// Testa a lógica exata do GET de tarefas, incluindo o mapeamento de acesso.
$testeTarefas = 'nao executado';

if ($pdo !== null) {
    try {
        $st = $pdo->query('SELECT ID FROM TAREFAS ORDER BY ID');
        $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));

        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $q  = $pdo->prepare("SELECT TAREFA_ID, USUARIO_ID FROM TAREFA_ACESSO WHERE TAREFA_ID IN ($ph)");
            $q->execute($ids);
            $linhas = fetch_all_lower($q);

            $ok = true;
            foreach ($linhas as $linha) {
                if (!array_key_exists('usuario_id', $linha)) {
                    $ok = false;
                }
            }
            $testeTarefas = $ok ? 'OK (' . count($ids) . ' tarefas)' : 'CHAVE usuario_id AUSENTE';
        } else {
            $testeTarefas = 'sem tarefas para testar';
        }
    } catch (Throwable $e) {
        $testeTarefas = 'ERRO: ' . $e->getMessage();
    }
}

$log = '';
$arquivoLog = ini_get('error_log');

if ($arquivoLog && is_file($arquivoLog)) {
    $linhas = file($arquivoLog, FILE_IGNORE_NEW_LINES);
    $log = implode("\n", array_slice($linhas ?: [], -25));
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Diagnóstico - iShipTarefas</title>
<style>
body{font-family:"Segoe UI",Arial,sans-serif;margin:0;padding:20px;background:#f4f5f7;color:#172b4d}
h1{font-size:20px}h2{font-size:15px;margin-top:24px}
table{border-collapse:collapse;width:100%;max-width:900px;background:#fff}
th,td{padding:7px 9px;border:1px solid #dfe1e6;text-align:left;font-size:13px;vertical-align:top}
th{background:#ebecf0;width:38%}
pre{background:#172b4d;color:#dfe1e6;padding:12px;border-radius:6px;overflow:auto;font-size:12px;max-width:900px}
.ok{color:#216e4e;font-weight:700}.erro{color:#bf2600;font-weight:700}
</style>
</head>
<body>
<h1>Diagnóstico do iShipTarefas</h1>

<h2>Ambiente</h2>
<table>
<?php foreach ($r as $k => $v): ?>
  <tr><th><?= htmlspecialchars((string)$k) ?></th>
      <td class="<?= strpos((string)$v, 'FALHA') === 0 || $v === 'AUSENTE' || $v === 'NAO' ? 'erro' : '' ?>">
        <?= htmlspecialchars((string)$v) ?>
      </td></tr>
<?php endforeach; ?>
</table>

<h2>Registros por tabela</h2>
<table>
<?php foreach ($contagens as $t => $c): ?>
  <tr><th><?= htmlspecialchars($t) ?></th>
      <td class="<?= is_int($c) && $c === 0 ? 'erro' : '' ?>">
        <?= htmlspecialchars((string)$c) ?>
        <?php if (is_int($c) && $c === 0): ?> (vazia)<?php endif; ?>
      </td></tr>
<?php endforeach; ?>
</table>

<h2>Teste da API de tarefas</h2>
<table>
  <tr><th>mapeamento usuario_id</th>
      <td class="<?= strpos($testeTarefas, 'OK') === 0 ? 'ok' : 'erro' ?>">
        <?= htmlspecialchars($testeTarefas) ?>
      </td></tr>
</table>

<h2>Sequences encontradas</h2>
<pre><?= htmlspecialchars(implode("\n", $sequencias)) ?></pre>

<h2>Últimas 25 linhas do log</h2>
<pre><?= $log === '' ? 'log vazio ou inexistente' : htmlspecialchars($log) ?></pre>

<p><a href="index.php">Voltar ao quadro</a></p>
</body>
</html>