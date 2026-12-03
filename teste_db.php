<?php
ini_set('display_errors', '1');
error_reporting(E_ALL);
require_once __DIR__ . '/db.php';

try {
    $r = db()->query('SELECT COUNT(*) AS N FROM USUARIOS')->fetch();
    echo 'Conexão OK. Usuários cadastrados: ' . $r['N'];
} catch (Throwable $e) {
    echo 'Erro: ' . $e->getMessage();
}