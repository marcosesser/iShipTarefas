<?php

/** Caminho absoluto validado dentro de UPLOAD_DIR, ou null. */
function anexos_caminho_absoluto(string $caminhoRel): ?string
{
    $base = realpath(UPLOAD_DIR);

    if ($base === false) {
        return null;
    }

    $relativo = ltrim(
        str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $caminhoRel),
        DIRECTORY_SEPARATOR
    );

    $abs = realpath(__DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . $relativo);

    if ($abs === false) {
        return null;
    }

    $baseComBarra = rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

    if (strpos(rtrim($abs, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR, $baseComBarra) !== 0) {
        return null;
    }

    return $abs;
}

/** Coleta caminhos relativos usando uma consulta. */
function anexos_caminhos_por_consulta(PDO $db, string $sql, array $parametros): array
{
    $st = $db->prepare($sql);
    $st->execute($parametros);

    $caminhos = [];

    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $caminho) {
        if (is_string($caminho) && $caminho !== '') {
            $caminhos[] = $caminho;
        }
    }

    return $caminhos;
}

/** Remove arquivos físicos e pastas tarefa_N vazias. */
function anexos_remover_caminhos(array $caminhos): int
{
    $removidos = 0;

    foreach (array_unique($caminhos) as $relativo) {
        $abs = anexos_caminho_absoluto($relativo);

        if ($abs !== null && is_file($abs) && @unlink($abs)) {
            $removidos++;
        }

        $pasta = $abs !== null
            ? dirname($abs)
            : dirname(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativo));

        if (is_dir($pasta)) {
            $itens = @scandir($pasta);

            if (is_array($itens) && count(array_diff($itens, ['.', '..'])) === 0) {
                @rmdir($pasta);
            }
        }
    }

    return $removidos;
}

/** Caminhos dos anexos de uma tarefa (diretos e de seus eventos). */
function anexos_caminhos_da_tarefa(PDO $db, int $tarefaId): array
{
    return anexos_caminhos_por_consulta(
        $db,
        'SELECT CAMINHO FROM ANEXOS
          WHERE TAREFA_ID = ?
             OR EVENTO_ID IN (SELECT ID FROM EVENTOS WHERE TAREFA_ID = ?)',
        [$tarefaId, $tarefaId]
    );
}

/** Caminhos dos anexos de um evento. */
function anexos_caminhos_do_evento(PDO $db, int $eventoId): array
{
    return anexos_caminhos_por_consulta(
        $db,
        'SELECT CAMINHO FROM ANEXOS WHERE EVENTO_ID = ?',
        [$eventoId]
    );
}

/** Caminhos dos anexos de todas as tarefas de uma coluna. */
function anexos_caminhos_da_coluna(PDO $db, int $colunaId): array
{
    return anexos_caminhos_por_consulta(
        $db,
        'SELECT CAMINHO FROM ANEXOS
          WHERE TAREFA_ID IN (SELECT ID FROM TAREFAS WHERE COLUNA_ID = ?)
             OR EVENTO_ID IN (
                 SELECT e.ID FROM EVENTOS e
                  JOIN TAREFAS t ON t.ID = e.TAREFA_ID
                 WHERE t.COLUNA_ID = ?)',
        [$colunaId, $colunaId]
    );
}