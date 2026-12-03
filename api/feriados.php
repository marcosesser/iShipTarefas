<?php
require_once __DIR__ . '/../auth.php';

$u = exige_login_api();
$db = db();
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$entrada = $metodo === 'GET'
    ? []
    : (json_decode(file_get_contents('php://input'), true) ?? []);

function fer_admin(array $usuario): void
{
    if (!eh_admin($usuario)) {
        json_error('Apenas administradores podem gerenciar feriados.', 403);
    }
}

function fer_data_valida(string $valor): bool
{
    $data = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    $erros = DateTimeImmutable::getLastErrors();

    return $data !== false
        && (!$erros || (!$erros['warning_count'] && !$erros['error_count']))
        && $data->format('Y-m-d') === $valor;
}

try {
    fer_admin($u);

    if ($metodo === 'GET') {
        $st = $db->query(
            'SELECT ID, DATA_FERIADO, DESCRICAO, ABRANGENCIA,
                    UF, CIDADE, ATIVO
               FROM FERIADOS
              ORDER BY DATA_FERIADO DESC, ABRANGENCIA, UF, CIDADE'
        );
        json_out(['ok' => true, 'dados' => fetch_all_lower($st)]);
    }

    if ($metodo !== 'POST') {
        json_error('Método não suportado.', 405);
    }

    $id = (int)($entrada['id'] ?? 0);
    $data = (string)($entrada['data_feriado'] ?? '');
    $descricao = trim((string)($entrada['descricao'] ?? ''));
    $abrangencia = strtoupper((string)($entrada['abrangencia'] ?? ''));
    $uf = strtoupper(trim((string)($entrada['uf'] ?? '')));
    $cidade = trim((string)($entrada['cidade'] ?? ''));
    $ativo = !empty($entrada['ativo']) ? 1 : 0;

    if (!fer_data_valida($data)) {
        json_error('Data do feriado inválida.');
    }
    if ($descricao === '' || mb_strlen($descricao) > 160) {
        json_error('Informe uma descrição de até 160 caracteres.');
    }
    if (!in_array($abrangencia, ['N', 'E', 'M'], true)) {
        json_error('Abrangência inválida.');
    }

    if ($abrangencia === 'N') {
        $uf = '';
        $cidade = '';
    } elseif ($abrangencia === 'E') {
        if (!preg_match('/^[A-Z]{2}$/', $uf)) {
            json_error('Informe a UF para feriado estadual.');
        }
        $cidade = '';
    } else {
        if (!preg_match('/^[A-Z]{2}$/', $uf) || $cidade === '') {
            json_error('Informe UF e cidade para feriado municipal.');
        }
        $cidade = mb_strtoupper($cidade);
    }

    $ufSql = $uf === '' ? null : $uf;
    $cidadeSql = $cidade === '' ? null : $cidade;

    $sql = "SELECT COUNT(*)
              FROM FERIADOS
             WHERE DATA_FERIADO = ?
               AND ABRANGENCIA = ?
               AND COALESCE(UF, '') = ?
               AND COALESCE(CIDADE, '') = ?";
    $parametros = [$data, $abrangencia, $uf, $cidade];

    if ($id > 0) {
        $sql .= ' AND ID <> ?';
        $parametros[] = $id;
    }

    $st = $db->prepare($sql);
    $st->execute($parametros);

    if ((int)$st->fetchColumn() > 0) {
        json_error(
            'Já existe um feriado cadastrado para esta data e localidade.',
            409
        );
    }

    if ($id > 0) {
        $st = $db->prepare(
            'UPDATE FERIADOS
                SET DATA_FERIADO = ?, DESCRICAO = ?, ABRANGENCIA = ?,
                    UF = ?, CIDADE = ?, ATIVO = ?
              WHERE ID = ?'
        );
        $st->execute([
            $data,
            $descricao,
            $abrangencia,
            $ufSql,
            $cidadeSql,
            $ativo,
            $id,
        ]);
    } else {
        $st = $db->prepare(
            'INSERT INTO FERIADOS
                (ID, DATA_FERIADO, DESCRICAO, ABRANGENCIA, UF, CIDADE, ATIVO)
             VALUES
                (NEXT VALUE FOR GEN_FERIADOS_ID, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([
            $data,
            $descricao,
            $abrangencia,
            $ufSql,
            $cidadeSql,
            $ativo,
        ]);
    }

    json_out(['ok' => true]);
} catch (PDOException $e) {
    error_log('feriados.php: ' . $e->getMessage());
    json_error('Não foi possível salvar o feriado.', 409);
} catch (Throwable $e) {
    error_log('feriados.php: ' . $e->getMessage());
    json_error('Erro ao processar o feriado.', 500);
}