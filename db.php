<?php
require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        // Formato correto do PDO_Firebird: firebird:dbname=HOST/PORTA:CAMINHO
        $dsn = sprintf(
            'firebird:dbname=%s/%s:%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

/** Retorna as colunas do resultado em minúsculo para facilitar o uso no JS */
function fetch_all_lower(PDOStatement $st): array
{
    $rows = $st->fetchAll();
    return array_map(fn($r) => array_change_key_case($r, CASE_LOWER), $rows);
}

function json_out($data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_error(string $msg, int $code = 400): void
{
    json_out(['ok' => false, 'erro' => $msg], $code);
}