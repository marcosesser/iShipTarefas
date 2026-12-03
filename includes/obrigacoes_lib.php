<?php

function obrigacoes_documento_digitos(string $documento): string
{
    return preg_replace('/\D+/', '', $documento);
}

function obrigacoes_documento_valido(string $tipo, string $documento): bool
{
    $digitos = obrigacoes_documento_digitos($documento);

    if ($tipo === 'F') {
        if (strlen($digitos) !== 11 || preg_match('/^(\d)\1{10}$/', $digitos)) {
            return false;
        }

        for ($posicao = 9; $posicao <= 10; $posicao++) {
            $soma = 0;

            for ($i = 0; $i < $posicao; $i++) {
                $soma += (int)$digitos[$i] * (($posicao + 1) - $i);
            }

            $digito = ($soma * 10) % 11;
            if ($digito === 10) {
                $digito = 0;
            }

            if ($digito !== (int)$digitos[$posicao]) {
                return false;
            }
        }

        return true;
    }

    if ($tipo === 'J') {
        if (strlen($digitos) !== 14 || preg_match('/^(\d)\1{13}$/', $digitos)) {
            return false;
        }

        $pesosPrimeiro = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $pesosSegundo = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        foreach ([12, 13] as $posicao) {
            $pesos = $posicao === 12 ? $pesosPrimeiro : $pesosSegundo;
            $soma = 0;

            for ($i = 0; $i < count($pesos); $i++) {
                $soma += (int)$digitos[$i] * $pesos[$i];
            }

            $resto = $soma % 11;
            $digito = $resto < 2 ? 0 : 11 - $resto;

            if ($digito !== (int)$digitos[$posicao]) {
                return false;
            }
        }

        return true;
    }

    return false;
}

function obrigacoes_competencia(string $valor): DateTimeImmutable
{
    if (!preg_match('/^(0[1-9]|1[0-2])\/([0-9]{4})$/', $valor, $partes)) {
        throw new InvalidArgumentException(
            'Competência deve estar no formato MM/AAAA.'
        );
    }

    return new DateTimeImmutable($partes[2] . '-' . $partes[1] . '-01');
}

function obrigacoes_data_inicio(string $valor): DateTimeImmutable
{
    $data = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    $erros = DateTimeImmutable::getLastErrors();

    if (
        !$data
        || ($erros && ($erros['warning_count'] || $erros['error_count']))
        || $data->format('Y-m-d') !== $valor
    ) {
        throw new InvalidArgumentException('Data de início inválida.');
    }

    if ($data->format('d') !== '01') {
        throw new InvalidArgumentException(
            'A vigência deve começar no dia 1º do mês.'
        );
    }

    return $data;
}

function obrigacoes_normalizar_local(string $valor): string
{
    $valor = trim(preg_replace('/\s+/', ' ', $valor));

    if (function_exists('iconv')) {
        $transliterado = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $valor);
        if ($transliterado !== false) {
            $valor = $transliterado;
        }
    }

    return strtoupper($valor);
}

function obrigacoes_feriados_mes(
    PDO $db,
    int $ano,
    int $mes,
    string $uf,
    string $cidade
): array {
    $inicio = sprintf('%04d-%02d-01', $ano, $mes);
    $fimMes = new DateTimeImmutable($inicio);
    $fim = $fimMes->modify('last day of this month')->format('Y-m-d');

    $st = $db->prepare(
        "SELECT DATA_FERIADO, ABRANGENCIA, UF, CIDADE
           FROM FERIADOS
          WHERE ATIVO = 1
            AND DATA_FERIADO BETWEEN CAST(? AS DATE) AND CAST(? AS DATE)
            AND (
                ABRANGENCIA = 'N'
                OR (ABRANGENCIA = 'E' AND UF = ?)
                OR (ABRANGENCIA = 'M' AND UF = ?)
            )"
    );
    $st->execute([$inicio, $fim, $uf, $uf]);

    $cidadeNormalizada = obrigacoes_normalizar_local($cidade);
    $datas = [];

    foreach (fetch_all_lower($st) as $feriado) {
        if (
            strtoupper((string)$feriado['abrangencia']) === 'M'
            && obrigacoes_normalizar_local((string)$feriado['cidade'])
                !== $cidadeNormalizada
        ) {
            continue;
        }

        $data = substr((string)$feriado['data_feriado'], 0, 10);
        $datas[$data] = true;
    }

    return $datas;
}

function obrigacoes_vencimento(
    PDO $db,
    array $obrigacao,
    DateTimeImmutable $competencia,
    string $uf = '',
    string $cidade = ''
): ?array {
    $periodicidade = strtoupper((string)$obrigacao['periodicidade']);
    $tipoPrazo = strtoupper((string)($obrigacao['tipo_prazo'] ?? 'D'));
    $deslocamento = (int)$obrigacao['deslocamento'];
    $ano = (int)$competencia->format('Y');
    $mesCompetencia = (int)$competencia->format('n');
    $periodoReferencia = null;

    if ($periodicidade === 'M') {
        $periodoReferencia = $competencia->modify("-{$deslocamento} months");
        $mesVencimento = $mesCompetencia;
    } elseif ($periodicidade === 'T') {
        $fimTrimestre = $competencia->modify("-{$deslocamento} months");
        $mesFimTrimestre = (int)$fimTrimestre->format('n');

        if (!in_array($mesFimTrimestre, [3, 6, 9, 12], true)) {
            return null;
        }

        $periodoReferencia = $fimTrimestre->setDate(
            (int)$fimTrimestre->format('Y'),
            $mesFimTrimestre - 2,
            1
        );
        $mesVencimento = $mesCompetencia;
    } elseif ($periodicidade === 'A') {
        $mesVencimento = (int)($obrigacao['mes_vencimento'] ?? 0);

        if ($mesVencimento !== $mesCompetencia) {
            return null;
        }

        $periodoReferencia = $competencia->setDate($ano, 1, 1);
    } else {
        return null;
    }

    $primeiroDia = $competencia->setDate($ano, $mesVencimento, 1);

    if ($tipoPrazo === 'U') {
        $uf = strtoupper(trim($uf));
        $cidade = trim($cidade);

        if ($uf === '' || $cidade === '') {
            throw new InvalidArgumentException(
                'Para calcular o último dia útil, preencha UF e cidade no cadastro da empresa.'
            );
        }

        $feriados = obrigacoes_feriados_mes(
            $db,
            $ano,
            $mesVencimento,
            $uf,
            $cidade
        );

        $vencimento = $primeiroDia->modify('last day of this month');

        while (
            (int)$vencimento->format('N') >= 6
            || isset($feriados[$vencimento->format('Y-m-d')])
        ) {
            $vencimento = $vencimento->modify('-1 day');
        }
    } elseif ($tipoPrazo === 'D') {
        $dia = (int)$obrigacao['dia_vencimento'];

        if ($dia < 1 || $dia > 31) {
            throw new InvalidArgumentException('Dia de vencimento inválido.');
        }

        $ultimoDia = (int)$primeiroDia
            ->modify('last day of this month')
            ->format('j');

        $vencimento = $primeiroDia->setDate(
            $ano,
            $mesVencimento,
            min($dia, $ultimoDia)
        );

        $ajuste = strtoupper(
            (string)($obrigacao['ajuste_fim_semana'] ?? 'N')
        );
        $diaSemana = (int)$vencimento->format('N');

        if ($diaSemana >= 6 && $ajuste === 'A') {
            $vencimento = $vencimento->modify(
                $diaSemana === 6 ? '-1 day' : '-2 days'
            );
        } elseif ($diaSemana >= 6 && $ajuste === 'P') {
            $vencimento = $vencimento->modify(
                $diaSemana === 6 ? '+2 days' : '+1 day'
            );
        }
    } else {
        throw new InvalidArgumentException('Tipo de prazo inválido.');
    }

    return [
        'periodo_referencia' => $periodoReferencia->format('Y-m-d'),
        'vencimento' => $vencimento->format('Y-m-d'),
    ];
}