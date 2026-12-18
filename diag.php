<?php
// diag.php - diagnóstico independente. Nao inclui nenhum arquivo do projeto.
// APAGUE este arquivo do servidor depois de usar.
header('Content-Type: text/html; charset=utf-8');

$raiz = __DIR__;
$php  = [];

$php['versao']           = PHP_VERSION;
$php['sapi']             = PHP_SAPI;
$php['sistema']          = PHP_OS;
$php['raiz']             = $raiz;
$php['doc_root']         = $_SERVER['DOCUMENT_ROOT'] ?? '(vazio)';
$php['display_errors']   = ini_get('display_errors');
$php['error_log']        = ini_get('error_log');
$php['pdo_firebird']     = extension_loaded('pdo_firebird') ? 'SIM' : 'NAO';
$php['fileinfo']         = extension_loaded('fileinfo') ? 'SIM' : 'NAO';
$php['mbstring']         = extension_loaded('mbstring') ? 'SIM' : 'NAO';

$ultimo = error_get_last();

/* ---------- Sintaxe de todos os PHP ---------- */
$resultados = [];

try {
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS)
    );

    $arquivos = [];
    foreach ($it as $f) {
        if ($f->isFile() && strtolower($f->getExtension()) === 'php') {
            $arquivos[] = $f->getPathname();
        }
    }
    sort($arquivos);

    foreach ($arquivos as $caminho) {
        $rel = ltrim(str_replace($raiz, '', $caminho), '\\/');

        if (filesize($caminho) > 2097152) {
            $resultados[$rel] = 'IGNORADO (maior que 2 MB)';
            continue;
        }

        $src = file_get_contents($caminho);

        if ($src === false) {
            $resultados[$rel] = 'NAO FOI POSSIVEL LER';
            continue;
        }

        try {
            token_get_all($src, TOKEN_PARSE);
            $resultados[$rel] = 'OK';
        } catch (ParseError $e) {
            $resultados[$rel] = 'PARSE ERROR linha ' . $e->getLine() . ': ' . $e->getMessage();
        } catch (Throwable $e) {
            $resultados[$rel] = 'ERRO: ' . $e->getMessage();
        }
    }
} catch (Throwable $e) {
    $resultados['(varredura)'] = 'ERRO: ' . $e->getMessage();
}

/* ---------- Pastas essenciais ---------- */
$pastas = [];
foreach (['uploads' => $raiz . '/uploads', 'logs' => $raiz . '/logs'] as $nome => $caminho) {
    if (!is_dir($caminho)) {
        $pastas[$nome] = 'NAO EXISTE';
    } elseif (!is_writable($caminho)) {
        $pastas[$nome] = 'EXISTE, SEM PERMISSAO DE ESCRITA';
    } else {
        $pastas[$nome] = 'OK';
    }
}

/* ---------- Ultimas linhas dos logs ---------- */
$logs = [];

$candidatos = [];
$logIni = ini_get('error_log');
if ($logIni && $logIni !== '') {
    $candidatos[] = $logIni;
}
foreach (glob($raiz . '/logs/*.log') ?: [] as $l) {
    $candidatos[] = $l;
}
if (function_exists('sys_get_temp_dir')) {
    foreach (glob(sys_get_temp_dir() . '/php*.log') ?: [] as $l) {
        $candidatos[] = $l;
    }
}

foreach (array_unique($candidatos) as $l) {
    if (is_file($l) && is_readable($l)) {
        $linhas = file($l, FILE_IGNORE_NEW_LINES);
        $logs[$l] = implode("\n", array_slice($linhas ?: [], -40));
    }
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
h1{font-size:20px}h2{font-size:15px;margin-top:26px}
table{border-collapse:collapse;width:100%;max-width:1000px;background:#fff}
th,td{padding:6px 9px;border:1px solid #dfe1e6;text-align:left;font-size:13px;vertical-align:top}
th{background:#ebecf0}
pre{background:#172b4d;color:#dfe1e6;padding:12px;border-radius:6px;overflow:auto;font-size:12px;max-width:1000px}
.erro{color:#bf2600;font-weight:700}.ok{color:#216e4e;font-weight:700}
</style>
</head>
<body>
<h1>Diagnóstico do iShipTarefas</h1>

<h2>Ambiente</h2>
<table>
<?php foreach ($php as $k => $v): ?>
  <tr><th><?= htmlspecialchars((string)$k) ?></th>
      <td><?= htmlspecialchars((string)$v) ?></td></tr>
<?php endforeach; ?>
</table>

<h2>Pastas</h2>
<table>
<?php foreach ($pastas as $k => $v): ?>
  <tr><th><?= htmlspecialchars($k) ?></th>
      <td class="<?= $v === 'OK' ? 'ok' : 'erro' ?>"><?= htmlspecialchars($v) ?></td></tr>
<?php endforeach; ?>
</table>

<h2>Sintaxe dos arquivos PHP</h2>
<table>
<?php foreach ($resultados as $arquivo => $status): ?>
  <tr><th><?= htmlspecialchars($arquivo) ?></th>
      <td class="<?= $status === 'OK' ? 'ok' : (strpos($status, 'IGNORADO') === 0 ? '' : 'erro') ?>">
        <?= htmlspecialchars($status) ?>
      </td></tr>
<?php endforeach; ?>
</table>

<h2>error_get_last()</h2>
<pre><?= $ultimo === null ? 'nenhum erro registrado nesta execução' : htmlspecialchars(print_r($ultimo, true)) ?></pre>

<h2>Logs</h2>
<?php if (!$logs): ?>
  <pre>nenhum arquivo de log encontrado</pre>
<?php else: ?>
  <?php foreach ($logs as $arquivo => $conteudo): ?>
    <h3 style="font-size:13px"><?= htmlspecialchars($arquivo) ?></h3>
    <pre><?= htmlspecialchars($conteudo) ?></pre>
  <?php endforeach; ?>
<?php endif; ?>

<p><strong>Apague este arquivo após o diagnóstico.</strong></p>
</body>
</html>