<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../includes/obrigacoes_lib.php';

$u = exige_login_api();
$db = db();
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$entrada = $metodo === 'GET'
    ? []
    : (json_decode(file_get_contents('php://input'), true) ?? []);
$acao = $_GET['acao'] ?? ($entrada['acao'] ?? '');

// Status dos itens da agenda: P = Pendente, C = Concluída, D = Desobrigado
const OBR_STATUS = ['P', 'C', 'D'];

function obr_admin(array $usuario): void
{
    if (!eh_admin($usuario)) {
        json_error('Apenas administradores podem alterar cadastros.', 403);
    }
}

function obr_data_valida(string $valor): bool
{
    $data = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    $erros = DateTimeImmutable::getLastErrors();

    return $data !== false
        && (!$erros || (!$erros['warning_count'] && !$erros['error_count']))
        && $data->format('Y-m-d') === $valor;
}

function obr_itens_agenda(PDO $db, int $agendaId): array
{
    $st = $db->prepare(
        'SELECT ID, EMPRESA_ID, OBRIGACAO_ID, EMPRESA_NOME,
                OBRIGACAO_DESCRICAO, PERIODO_REFERENCIA, VENCIMENTO,
                CONCLUIDO, STATUS, ATIVO
           FROM AGENDA_ITENS
          WHERE AGENDA_ID = ?
          ORDER BY VENCIMENTO, EMPRESA_NOME, OBRIGACAO_DESCRICAO'
    );
    $st->execute([$agendaId]);

    return fetch_all_lower($st);
}

try {
    if ($metodo === 'GET' && $acao === 'obrigacoes') {
        $st = $db->query(
            'SELECT ID, DESCRICAO, PERIODICIDADE, DIA_VENCIMENTO,
                    MES_VENCIMENTO, DESLOCAMENTO, AJUSTE_FIM_SEMANA,
                    TIPO_PRAZO, ATIVO
               FROM OBRIGACOES
              ORDER BY DESCRICAO'
        );

        json_out(['ok' => true, 'dados' => fetch_all_lower($st)]);
    }

    if ($metodo === 'GET' && $acao === 'empresas') {
        $st = $db->query(
            'SELECT ID, TIPO, DOCUMENTO, DATA_REFERENCIA, NOME,
                    ENDERECO, CIDADE, UF, ATIVO
               FROM EMPRESAS
              ORDER BY NOME'
        );

        json_out(['ok' => true, 'dados' => fetch_all_lower($st)]);
    }

    if ($metodo === 'GET' && $acao === 'vigencias') {
        $empresaId = (int)($_GET['empresa_id'] ?? 0);

        if ($empresaId <= 0) {
            json_error('Empresa inválida.');
        }

        $st = $db->prepare(
            'SELECT V.ID, V.EMPRESA_ID, V.DATA_INICIO,
                    O.ID AS OBRIGACAO_ID, O.DESCRICAO, O.PERIODICIDADE
               FROM EMPRESA_VIGENCIAS V
               LEFT JOIN VIGENCIA_OBRIGACOES VO ON VO.VIGENCIA_ID = V.ID
               LEFT JOIN OBRIGACOES O ON O.ID = VO.OBRIGACAO_ID
              WHERE V.EMPRESA_ID = ?
              ORDER BY V.DATA_INICIO DESC, O.DESCRICAO'
        );
        $st->execute([$empresaId]);

        json_out(['ok' => true, 'dados' => fetch_all_lower($st)]);
    }

    if ($metodo === 'GET' && $acao === 'agenda') {
        $competencia = obrigacoes_competencia(
            (string)($_GET['competencia'] ?? '')
        );
        $competenciaSql = $competencia->format('Y-m-d');

        $st = $db->prepare(
            'SELECT ID FROM AGENDAS WHERE COMPETENCIA = ?'
        );
        $st->execute([$competenciaSql]);
        $agendaId = (int)$st->fetchColumn();

        if ($agendaId <= 0) {
            json_out([
                'ok' => true,
                'existe' => false,
                'dados' => [],
                'marcados' => 0,
            ]);
        }

        // Itens com status Concluída ou Desobrigado são os que o usuário já tratou
        $st = $db->prepare(
            "SELECT COUNT(*)
               FROM AGENDA_ITENS
              WHERE AGENDA_ID = ?
                AND ATIVO = 1
                AND STATUS IN ('C', 'D')"
        );
        $st->execute([$agendaId]);

        json_out([
            'ok' => true,
            'existe' => true,
            'dados' => obr_itens_agenda($db, $agendaId),
            'marcados' => (int)$st->fetchColumn(),
        ]);
    }

    if ($metodo === 'GET' && $acao === 'relatorio') {
        $inicioTexto = trim(
            (string)($_GET['competencia_inicio'] ?? '')
        );
        $fimTexto = trim(
            (string)($_GET['competencia_fim'] ?? '')
        );
        $status = strtolower(
            trim((string)($_GET['status'] ?? 'todos'))
        );
        $empresaIdTexto = trim(
            (string)($_GET['empresa_id'] ?? '')
        );

        // Filtro de status do relatório -> código gravado em AGENDA_ITENS.STATUS
        $statusFiltro = [
            'pendente' => 'P',
            'concluida' => 'C',
            'desobrigado' => 'D',
        ];

        if (!in_array($status, ['todos', 'pendente', 'concluida', 'desobrigado'], true)) {
            json_error('Filtro de status inválido.');
        }

        $inicio = obrigacoes_competencia($inicioTexto);
        $fim = obrigacoes_competencia($fimTexto);

        if ($inicio > $fim) {
            json_error(
                'A competência inicial não pode ser posterior à final.'
            );
        }

        $empresaId = null;

        if ($empresaIdTexto !== '') {
            if (!ctype_digit($empresaIdTexto) || (int)$empresaIdTexto <= 0) {
                json_error('Filtro de empresa inválido.');
            }
            $empresaId = (int)$empresaIdTexto;
        }

        $sql = '
            SELECT A.COMPETENCIA,
                   I.EMPRESA_ID,
                   I.EMPRESA_NOME,
                   I.OBRIGACAO_ID,
                   I.OBRIGACAO_DESCRICAO,
                   I.PERIODO_REFERENCIA,
                   I.VENCIMENTO,
                   I.CONCLUIDO,
                   I.STATUS
              FROM AGENDA_ITENS I
              JOIN AGENDAS A ON A.ID = I.AGENDA_ID
             WHERE I.ATIVO = 1
               AND A.COMPETENCIA BETWEEN CAST(? AS DATE) AND CAST(? AS DATE)
        ';

        $parametros = [
            $inicio->format('Y-m-d'),
            $fim->format('Y-m-d'),
        ];

        if (isset($statusFiltro[$status])) {
            $sql .= ' AND I.STATUS = ?';
            $parametros[] = $statusFiltro[$status];
        }

        if ($empresaId !== null) {
            $sql .= ' AND I.EMPRESA_ID = ?';
            $parametros[] = $empresaId;
        }

        $sql .= '
             ORDER BY I.EMPRESA_NOME,
                      I.VENCIMENTO,
                      I.OBRIGACAO_DESCRICAO
        ';

        $st = $db->prepare($sql);
        $st->execute($parametros);

        json_out([
            'ok' => true,
            'dados' => fetch_all_lower($st),
        ]);
    }

    if ($metodo === 'POST' && $acao === 'obrigacao') {
        obr_admin($u);

        $id = (int)($entrada['id'] ?? 0);
        $descricao = trim((string)($entrada['descricao'] ?? ''));
        $periodicidade = strtoupper(
            (string)($entrada['periodicidade'] ?? '')
        );
        $tipoPrazo = strtoupper((string)($entrada['tipo_prazo'] ?? 'D'));
        $dia = (int)($entrada['dia_vencimento'] ?? 0);
        $mes = isset($entrada['mes_vencimento'])
            && $entrada['mes_vencimento'] !== ''
                ? (int)$entrada['mes_vencimento']
                : null;
        $deslocamento = (int)($entrada['deslocamento'] ?? 1);
        $ajuste = strtoupper(
            (string)($entrada['ajuste_fim_semana'] ?? 'N')
        );
        $ativo = !empty($entrada['ativo']) ? 1 : 0;

        if ($descricao === '' || mb_strlen($descricao) > 160) {
            json_error('Informe uma descrição de até 160 caracteres.');
        }
        if (!in_array($periodicidade, ['M', 'T', 'A'], true)) {
            json_error('Periodicidade inválida.');
        }
        if (!in_array($tipoPrazo, ['D', 'U'], true)) {
            json_error('Tipo de prazo inválido.');
        }
        if ($tipoPrazo === 'D' && ($dia < 1 || $dia > 31)) {
            json_error('O dia do vencimento deve estar entre 1 e 31.');
        }
        if (!in_array($ajuste, ['N', 'A', 'P'], true)) {
            json_error('Ajuste de fim de semana inválido.');
        }
        if (
            $periodicidade === 'A'
            && ($mes === null || $mes < 1 || $mes > 12)
        ) {
            json_error('Informe o mês de vencimento anual.');
        }
        if (
            $periodicidade !== 'A'
            && !in_array($deslocamento, [1, 2], true)
        ) {
            json_error('O deslocamento deve ser de um ou dois meses.');
        }
        if ($tipoPrazo === 'U') {
            $dia = 0;
            $ajuste = 'N';
        }
        if ($periodicidade === 'A') {
            $mes = $mes ?? 1;
            $deslocamento = 1;
        } else {
            $mes = null;
        }

        try {
            if ($id > 0) {
                $st = $db->prepare(
                    'UPDATE OBRIGACOES
                        SET DESCRICAO = ?,
                            PERIODICIDADE = ?,
                            DIA_VENCIMENTO = ?,
                            MES_VENCIMENTO = ?,
                            DESLOCAMENTO = ?,
                            AJUSTE_FIM_SEMANA = ?,
                            TIPO_PRAZO = ?,
                            ATIVO = ?
                      WHERE ID = ?'
                );
                $st->execute([
                    $descricao,
                    $periodicidade,
                    $dia,
                    $mes,
                    $deslocamento,
                    $ajuste,
                    $tipoPrazo,
                    $ativo,
                    $id,
                ]);
            } else {
                $st = $db->prepare(
                    'INSERT INTO OBRIGACOES
                        (ID, DESCRICAO, PERIODICIDADE, DIA_VENCIMENTO,
                         MES_VENCIMENTO, DESLOCAMENTO, AJUSTE_FIM_SEMANA,
                         TIPO_PRAZO, ATIVO)
                     VALUES
                        (NEXT VALUE FOR GEN_OBRIGACOES_ID,
                         ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $st->execute([
                    $descricao,
                    $periodicidade,
                    $dia,
                    $mes,
                    $deslocamento,
                    $ajuste,
                    $tipoPrazo,
                    $ativo,
                ]);
            }

            json_out(['ok' => true]);
        } catch (PDOException $e) {
            error_log('obrigacoes.php, obrigação: ' . $e->getMessage());
            json_error('Não foi possível salvar a obrigação.', 409);
        }
    }

    if ($metodo === 'POST' && $acao === 'empresa') {
        obr_admin($u);

        $id = (int)($entrada['id'] ?? 0);
        $tipo = strtoupper((string)($entrada['tipo'] ?? ''));
        $documento = obrigacoes_documento_digitos(
            (string)($entrada['documento'] ?? '')
        );
        $nome = trim((string)($entrada['nome'] ?? ''));
        $data = (string)($entrada['data_referencia'] ?? '');
        $endereco = trim((string)($entrada['endereco'] ?? ''));
        $cidade = trim((string)($entrada['cidade'] ?? ''));
        $uf = strtoupper(trim((string)($entrada['uf'] ?? '')));
        $ativo = !empty($entrada['ativo']) ? 1 : 0;

        if (!obrigacoes_documento_valido($tipo, $documento)) {
            json_error('CPF ou CNPJ inválido para o tipo de cadastro.');
        }
        if ($nome === '' || mb_strlen($nome) > 160) {
            json_error('Informe nome ou razão social, com até 160 caracteres.');
        }
        if (!obr_data_valida($data)) {
            json_error('Data de nascimento ou abertura inválida.');
        }
        if ($cidade === '' || !preg_match('/^[A-Z]{2}$/', $uf)) {
            json_error('Informe cidade e UF no cadastro da empresa.');
        }

        try {
            if ($id > 0) {
                $st = $db->prepare(
                    'UPDATE EMPRESAS
                        SET TIPO = ?,
                            DOCUMENTO = ?,
                            DATA_REFERENCIA = ?,
                            NOME = ?,
                            ENDERECO = ?,
                            CIDADE = ?,
                            UF = ?,
                            ATIVO = ?
                      WHERE ID = ?'
                );
                $st->execute([
                    $tipo,
                    $documento,
                    $data,
                    $nome,
                    $endereco,
                    $cidade,
                    $uf,
                    $ativo,
                    $id,
                ]);
            } else {
                $st = $db->prepare(
                    'INSERT INTO EMPRESAS
                        (ID, TIPO, DOCUMENTO, DATA_REFERENCIA, NOME,
                         ENDERECO, CIDADE, UF, ATIVO)
                     VALUES
                        (NEXT VALUE FOR GEN_EMPRESAS_ID,
                         ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $st->execute([
                    $tipo,
                    $documento,
                    $data,
                    $nome,
                    $endereco,
                    $cidade,
                    $uf,
                    $ativo,
                ]);
            }

            json_out(['ok' => true]);
        } catch (PDOException $e) {
            error_log('obrigacoes.php, empresa: ' . $e->getMessage());
            json_error(
                'Não foi possível salvar. Verifique se o CPF ou CNPJ já está cadastrado.',
                409
            );
        }
    }

    if ($metodo === 'POST' && $acao === 'vigencia') {
        obr_admin($u);

        $vigenciaId = (int)($entrada['vigencia_id'] ?? 0);
        $empresaId = (int)($entrada['empresa_id'] ?? 0);
        $dataInicio = (string)($entrada['data_inicio'] ?? '');
        $obrigacoes = $entrada['obrigacoes'] ?? [];

        if ($empresaId <= 0 || !is_array($obrigacoes)) {
            json_error('Empresa ou lista de obrigações inválida.');
        }

        obrigacoes_data_inicio($dataInicio);
        $obrigacoes = array_values(array_unique(array_map('intval', $obrigacoes)));

        foreach ($obrigacoes as $obrigacaoId) {
            if ($obrigacaoId <= 0) {
                json_error('A lista contém uma obrigação inválida.');
            }
        }

        $db->beginTransaction();

        try {
            $vinculosAnteriores = [];

            if ($vigenciaId > 0) {
                $st = $db->prepare(
                    'SELECT ID
                       FROM EMPRESA_VIGENCIAS
                      WHERE ID = ? AND EMPRESA_ID = ?'
                );
                $st->execute([$vigenciaId, $empresaId]);

                if (!$st->fetchColumn()) {
                    $db->rollBack();
                    json_error(
                        'Vigência não encontrada para esta empresa.',
                        404
                    );
                }

                $st = $db->prepare(
                    'SELECT OBRIGACAO_ID
                       FROM VIGENCIA_OBRIGACOES
                      WHERE VIGENCIA_ID = ?'
                );
                $st->execute([$vigenciaId]);
                $vinculosAnteriores = array_map(
                    'intval',
                    $st->fetchAll(PDO::FETCH_COLUMN)
                );

                $db->prepare(
                    'DELETE FROM VIGENCIA_OBRIGACOES
                      WHERE VIGENCIA_ID = ?'
                )->execute([$vigenciaId]);
            } else {
                $st = $db->prepare(
                    'INSERT INTO EMPRESA_VIGENCIAS
                        (ID, EMPRESA_ID, DATA_INICIO, CRIADO_POR)
                     VALUES
                        (NEXT VALUE FOR GEN_VIGENCIAS_ID, ?, ?, ?)
                     RETURNING ID'
                );
                $st->execute([
                    $empresaId,
                    $dataInicio,
                    (int)$u['id'],
                ]);
                $vigenciaId = (int)$st->fetchColumn();

                if ($vigenciaId <= 0) {
                    throw new RuntimeException(
                        'Não foi possível obter o ID da vigência.'
                    );
                }
            }

            $stAtiva = $db->prepare(
                'SELECT COUNT(*)
                   FROM OBRIGACOES
                  WHERE ID = ? AND ATIVO = 1'
            );
            $stExiste = $db->prepare(
                'SELECT COUNT(*) FROM OBRIGACOES WHERE ID = ?'
            );
            $ins = $db->prepare(
                'INSERT INTO VIGENCIA_OBRIGACOES
                    (VIGENCIA_ID, OBRIGACAO_ID)
                 VALUES (?, ?)'
            );

            foreach ($obrigacoes as $obrigacaoId) {
                $stAtiva->execute([$obrigacaoId]);
                $ativa = (int)$stAtiva->fetchColumn() > 0;

                $stExiste->execute([$obrigacaoId]);
                $existe = (int)$stExiste->fetchColumn() > 0;

                $jaVinculada = in_array(
                    $obrigacaoId,
                    $vinculosAnteriores,
                    true
                );

                if (!$existe || (!$ativa && !$jaVinculada)) {
                    throw new InvalidArgumentException(
                        'A lista contém uma obrigação inexistente ou inativa.'
                    );
                }

                $ins->execute([$vigenciaId, $obrigacaoId]);
            }

            $db->commit();

            json_out([
                'ok' => true,
                'vigencia_id' => $vigenciaId,
            ]);
        } catch (InvalidArgumentException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            json_error($e->getMessage(), 400);
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('obrigacoes.php, vigência: ' . $e->getMessage());
            json_error(
                'Não foi possível salvar a vigência. Verifique duplicidades.',
                409
            );
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('obrigacoes.php, vigência: ' . $e->getMessage());
            json_error('Erro ao salvar a vigência.', 500);
        }
    }

    if ($metodo === 'POST' && $acao === 'agenda') {
        $competencia = obrigacoes_competencia(
            (string)($entrada['competencia'] ?? '')
        );
        $competenciaSql = $competencia->format('Y-m-d');
        $acaoConcluidas = (string)($entrada['acao_concluidas'] ?? 'pendente');

        if (!in_array($acaoConcluidas, ['manter', 'pendente'], true)) {
            json_error('Opção para obrigações concluídas inválida.');
        }

        $db->beginTransaction();

        try {
            $st = $db->prepare(
                'SELECT ID FROM AGENDAS WHERE COMPETENCIA = ?'
            );
            $st->execute([$competenciaSql]);
            $agendaId = (int)$st->fetchColumn();

            if ($agendaId <= 0) {
                $st = $db->prepare(
                    'INSERT INTO AGENDAS
                        (ID, COMPETENCIA, ATUALIZADO_POR)
                     VALUES
                        (NEXT VALUE FOR GEN_AGENDAS_ID, ?, ?)
                     RETURNING ID'
                );
                $st->execute([
                    $competenciaSql,
                    (int)$u['id'],
                ]);
                $agendaId = (int)$st->fetchColumn();

                if ($agendaId <= 0) {
                    throw new RuntimeException(
                        'Não foi possível obter o ID da agenda.'
                    );
                }
            }

            // Guarda o status (C ou D) de cada item antes de recriar a agenda
            $statusPorChave = [];

            if ($acaoConcluidas === 'manter') {
                $st = $db->prepare(
                    "SELECT EMPRESA_ID, OBRIGACAO_ID, STATUS
                       FROM AGENDA_ITENS
                      WHERE AGENDA_ID = ?
                        AND ATIVO = 1
                        AND STATUS IN ('C', 'D')"
                );
                $st->execute([$agendaId]);

                foreach (fetch_all_lower($st) as $item) {
                    $chave = (int)$item['empresa_id']
                        . ':'
                        . (int)$item['obrigacao_id'];

                    $statusPorChave[$chave] = strtoupper((string)$item['status']);
                }
            }

            $st = $db->prepare(
                'DELETE FROM AGENDA_ITENS WHERE AGENDA_ID = ?'
            );
            $st->execute([$agendaId]);

            $empresas = fetch_all_lower($db->query(
                'SELECT ID, NOME, UF, CIDADE
                   FROM EMPRESAS
                  WHERE ATIVO = 1
                  ORDER BY NOME'
            ));

            $quantidadeGerada = 0;
            $quantidadeMantida = 0;

            foreach ($empresas as $empresa) {
                $st = $db->prepare(
                    'SELECT FIRST 1 ID
                       FROM EMPRESA_VIGENCIAS
                      WHERE EMPRESA_ID = ?
                        AND DATA_INICIO <= CAST(? AS DATE)
                      ORDER BY DATA_INICIO DESC'
                );
                $st->execute([
                    (int)$empresa['id'],
                    $competenciaSql,
                ]);
                $vigenciaId = (int)$st->fetchColumn();

                if ($vigenciaId <= 0) {
                    continue;
                }

                $st = $db->prepare(
                    'SELECT O.ID, O.DESCRICAO, O.PERIODICIDADE,
                            O.DIA_VENCIMENTO, O.MES_VENCIMENTO,
                            O.DESLOCAMENTO, O.AJUSTE_FIM_SEMANA,
                            O.TIPO_PRAZO
                       FROM VIGENCIA_OBRIGACOES VO
                       JOIN OBRIGACOES O ON O.ID = VO.OBRIGACAO_ID
                      WHERE VO.VIGENCIA_ID = ?
                        AND O.ATIVO = 1'
                );
                $st->execute([$vigenciaId]);
                $obrigacoes = fetch_all_lower($st);

                foreach ($obrigacoes as $obrigacao) {
                    $datas = obrigacoes_vencimento(
                        $db,
                        $obrigacao,
                        $competencia,
                        (string)($empresa['uf'] ?? ''),
                        (string)($empresa['cidade'] ?? '')
                    );

                    if ($datas === null) {
                        continue;
                    }

                    $chave = (int)$empresa['id']
                        . ':'
                        . (int)$obrigacao['id'];

                    $statusItem = $statusPorChave[$chave] ?? 'P';
                    if (!in_array($statusItem, OBR_STATUS, true)) {
                        $statusItem = 'P';
                    }
                    $concluido = $statusItem === 'C' ? 1 : 0;

                    $st = $db->prepare(
                        'INSERT INTO AGENDA_ITENS
                            (ID, AGENDA_ID, EMPRESA_ID, OBRIGACAO_ID,
                             EMPRESA_NOME, OBRIGACAO_DESCRICAO,
                             PERIODO_REFERENCIA, VENCIMENTO,
                             CONCLUIDO, STATUS, ATIVO)
                         VALUES
                            (NEXT VALUE FOR GEN_AGENDA_ITENS_ID,
                             ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
                    );
                    $st->execute([
                        $agendaId,
                        (int)$empresa['id'],
                        (int)$obrigacao['id'],
                        $empresa['nome'],
                        $obrigacao['descricao'],
                        $datas['periodo_referencia'],
                        $datas['vencimento'],
                        $concluido,
                        $statusItem,
                    ]);

                    $quantidadeGerada++;

                    if ($statusItem !== 'P') {
                        $quantidadeMantida++;
                    }
                }
            }

            $st = $db->prepare(
                'UPDATE AGENDAS
                    SET ATUALIZADO_POR = ?,
                        ATUALIZADO_EM = CURRENT_TIMESTAMP
                  WHERE ID = ?'
            );
            $st->execute([
                (int)$u['id'],
                $agendaId,
            ]);

            $db->commit();

            json_out([
                'ok' => true,
                'gerados' => $quantidadeGerada,
                'mantidos' => $quantidadeMantida,
            ]);
        } catch (InvalidArgumentException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            json_error($e->getMessage(), 400);
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('obrigacoes.php, agenda: ' . $e->getMessage());
            json_error(
                'Não foi possível atualizar a agenda. A operação foi desfeita.',
                409
            );
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('obrigacoes.php, agenda: ' . $e->getMessage());
            json_error('Erro ao gerar ou atualizar a agenda.', 500);
        }
    }

    if ($metodo === 'PUT' && $acao === 'status') {
        $id = (int)($entrada['id'] ?? 0);
        $status = strtoupper(trim((string)($entrada['status'] ?? '')));

        if ($id <= 0) {
            json_error('Item inválido.');
        }
        if (!in_array($status, OBR_STATUS, true)) {
            json_error('Status inválido.');
        }

        // CONCLUIDO é mantido em sincronia apenas por compatibilidade
        $concluido = $status === 'C' ? 1 : 0;

        $st = $db->prepare(
            'UPDATE AGENDA_ITENS
                SET STATUS = ?,
                    CONCLUIDO = ?
              WHERE ID = ?
                AND ATIVO = 1'
        );
        $st->execute([$status, $concluido, $id]);

        if ($st->rowCount() === 0) {
            json_error('Item não encontrado ou inativo.', 404);
        }

        json_out(['ok' => true]);
    }

    json_error('Ação ou método não suportado.', 405);
} catch (InvalidArgumentException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    json_error($e->getMessage(), 400);
} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('obrigacoes.php: ' . $e->getMessage());
    json_error(
        'Não foi possível concluir a operação. Verifique os dados e possíveis duplicidades.',
        409
    );
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('obrigacoes.php: ' . $e->getMessage());
    json_error('Erro interno ao processar a operação.', 500);
}