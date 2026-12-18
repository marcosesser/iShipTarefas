<?php
// Configurações gerais do iShipTarefas
// ATENÇÃO: contém credenciais. Não versionar este arquivo.

if (defined('ISHIP_CONFIG_CARREGADO')) {
    return;
}
define('ISHIP_CONFIG_CARREGADO', true);

// ---------- Firebird ----------
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3060');
define('DB_NAME', 'C:\\iShipTarefas\\Banco\\BANCO.FDB');
define('DB_USER', 'SYSDBA');
define('DB_PASS', 'masterkey');
define('DB_CHARSET', 'UTF8');

// ---------- Anexos ----------
define('UPLOAD_DIR', __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR);
define('UPLOAD_URL_BASE', 'uploads/');
define('UPLOAD_MAX_BYTES', 52428800); // 50 MB

// ---------- Sessão ----------
define('SESSION_NAME', 'ISHIPTAREFAS_SESS');
define('SESSION_IDLE_SEGUNDOS', 28800); // 8 horas de inatividade

// ---------- Ambiente ----------
// true  = mostra o erro na tela (use enquanto estiver testando)
// false = grava apenas em logs/php-AAAA-MM.log
define('APP_DEBUG', true);
define('APP_LOG_DIR', __DIR__ . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR);

// Token CSRF: deixe false até o front enviar o header X-CSRF-Token
define('CSRF_ATIVO', false);

date_default_timezone_set('America/Sao_Paulo');

error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('display_startup_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

if (!is_dir(APP_LOG_DIR)) {
    @mkdir(APP_LOG_DIR, 0775, true);
}

ini_set('error_log', APP_LOG_DIR . 'php-' . date('Y-m') . '.log');