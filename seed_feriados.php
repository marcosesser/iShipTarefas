<?php
require_once __DIR__ . '/auth.php';

exige_login_pagina();
$u = usuario_logado();

if (!eh_admin($u)) {
    http_response_code(403);
    exit('Apenas administradores.');
}

$anoInicio = max(2000, (int)($_GET['de'] ?? (int)date('Y')));
$anoFim    = min(2100, (int)($_GET['ate'] ?? ((int)date('Y') + 4)));

/** Domingo de Páscoa (algoritmo gregoriano anônimo). */
function pascoa(int $ano): DateTimeImmutable
{
    $a = $ano % 19;
    $b = intdiv($ano, 100);
    $c = $ano % 100;
    $d = intdiv($b, 4);
    $e = $b % 4;
    $f = intdiv($b + 8, 25);
    $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4);
    $k = $c % 4;
    $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $mes = intdiv($h + $l - 7 * $m + 114, 31);
    $dia = (($h + $l - 7 * $m + 114) % 31) + 1;

    return new DateTimeImmutable(sprintf('%04d-%02d-%02d', $ano, $mes, $dia));
}

$lista = [];

for ($ano = $anoInicio; $ano <= $anoFim; $ano++) {
    $fixos = [
        sprintf('%04d-01-01', $ano) => 'Confraternização Universal',
        sprintf('%04d-04-21', $ano) => 'Tiradentes',
        sprintf('%04d-05-01', $ano) => 'Dia do Trabalho',
        sprintf('%04d-09-07', $ano) => 'Independência do Brasil',
        sprintf('%04d-10-12', $ano) => 'Nossa Senhora Aparecida',
        sprintf('%04d-11-02', $ano) => 'Finados',
        sprintf('%04d-11-15', $ano) => 'Proclamação da República',
        sprintf('%04d-12-25', $ano) => 'Natal',
    ];

    // Feriado nacional desde a Lei 14.759/2023, valendo a partir de 2024.
    if ($ano >= 2024) {
        $fixos[sprintf('%04d-11-20', $ano)] = 'Dia Nacional de Zumbi e da Consciência Negra';
    }

    foreach ($fixos as $data => $descricao) {
        $lista[$data] = $descricao;
    }

    $sextaSanta = pascoa($ano)->modify('-2 days')->format('Y-m-d');
    $lista[$sextaSanta] = 'Sexta-feira Santa';
}

ksort($lista);

$db      = db();
$inserir = $db->prepare(
    'INSERT INTO FERIADOS (ID, DATA_FERIADO, DESCRICAO, ABRANGENCIA, UF, CIDADE, ATIVO)
     VALUES (NEXT VALUE FOR GEN_FERIADOS_ID, ?, ?, \'N\', NULL, NULL, 1)'
);
$existe = $db->prepare(
    "SELECT COUNT(*) FROM FERIADOS
      WHERE DATA_FERIADO = ? AND ABRANGENCIA = 'N'"
);

$inseridos = 0;
$ignorados = 0;

$db->beginTransaction();

try {
    foreach ($lista as $data => $descricao) {
        $existe->execute([$data]);

        if ((int)$existe->fetchColumn() > 0) {
            $ignorados++;
            continue;
        }

        $inserir->execute([$data, mb_substr($descricao, 0, 160)]);
        $inseridos++;
    }

    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    http_response_code(500);
    exit('Erro ao inserir: ' . htmlspecialchars($e->getMessage()));
}
?>
<!doctype html>
<html lang="pt-BR">
<head><meta charset="utf-8"><title>Seed de feriados</title>
<style>body{font-family:"Segoe UI",Arial,sans-serif;padding:24px;background:#f4f5f7;color:#172b4d}
table{border-collapse:collapse;background:#fff;margin-top:14px}
th,td{padding:6px 10px;border:1px solid #dfe1e6;font-size:13px}</style></head>
<body>
<h1>Feriados nacionais (<?= $anoInicio ?>–<?= $anoFim ?>)</h1>
<p>Inseridos: <strong><?= $inseridos ?></strong> — já existentes: <strong><?= $ignorados ?></strong></p>
<p><strong>Apague este arquivo do servidor após executar.</strong></p>
<table>
  <tr><th>Data</th><th>Descrição</th></tr>
  <?php foreach ($lista as $data => $descricao): ?>
    <tr><td><?= htmlspecialchars($data) ?></td><td><?= htmlspecialchars($descricao) ?></td></tr>
  <?php endforeach; ?>
</table>
<p><a href="obrigacoes.php">Ir para obrigações</a></p>
</body>
</html>