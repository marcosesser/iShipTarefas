<?php
require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => false,      // trocar para true quando o sistema usar HTTPS
        'httponly' => true,       // cookie inacessível ao JavaScript
        'samesite' => 'Lax',
    ]);
    session_start();
}

function usuario_logado(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

function exige_login_api(): array
{
    $u = usuario_logado();
    if (!$u) json_error('Não autenticado.', 401);
    return $u;
}

function exige_login_pagina(): void
{
    if (!usuario_logado()) {
        header('Location: login.php');
        exit;
    }
}

function eh_admin(array $u): bool
{
    return (int)$u['is_admin'] === 1;
}

/** Verifica se o usuário pode ver a tarefa (admin, autor ou liberado) */
function pode_ver_tarefa(array $u, int $tarefaId): bool
{
    if (eh_admin($u)) return true;
    $st = db()->prepare(
        'SELECT t.AUTOR_ID FROM TAREFAS t
         WHERE t.ID = ? AND (t.AUTOR_ID = ? OR EXISTS (
            SELECT 1 FROM TAREFA_ACESSO a WHERE a.TAREFA_ID = t.ID AND a.USUARIO_ID = ?))'
    );
    $st->execute([$tarefaId, $u['id'], $u['id']]);
    return (bool)$st->fetch();
}

/** Só o autor (ou admin) edita e exclui o cabeçalho da tarefa */
function pode_editar_tarefa(array $u, int $tarefaId): bool
{
    if (eh_admin($u)) return true;
    $st = db()->prepare('SELECT AUTOR_ID FROM TAREFAS WHERE ID = ?');
    $st->execute([$tarefaId]);
    $r = $st->fetch();
    return $r && (int)$r['AUTOR_ID'] === (int)$u['id'];
}

/** Autor do evento, autor da tarefa ou admin podem editar o evento */
function pode_editar_evento(array $u, int $eventoId): bool
{
    $st = db()->prepare(
        'SELECT e.AUTOR_ID AS EVENTO_AUTOR, t.AUTOR_ID AS TAREFA_AUTOR
           FROM EVENTOS e JOIN TAREFAS t ON t.ID = e.TAREFA_ID
          WHERE e.ID = ?'
    );
    $st->execute([$eventoId]);
    $r = $st->fetch();
    if (!$r) return false;
    if (eh_admin($u)) return true;
    $uid = (int)$u['id'];
    return (int)$r['EVENTO_AUTOR'] === $uid || (int)$r['TAREFA_AUTOR'] === $uid;
}

function pode_excluir_evento(array $u, int $eventoId): bool
{
    return pode_editar_evento($u, $eventoId);
}

function pode_criar_tarefa(array $u): bool
{
    return true; // Qualquer usuário logado cria tarefas
}

/** Criar, renomear, reordenar e excluir colunas: somente administradores */
function pode_gerenciar_colunas(array $u): bool
{
    return eh_admin($u);
}

function pode_gerenciar_usuarios(array $u): bool
{
    return eh_admin($u);
}