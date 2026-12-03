<?php
require_once __DIR__ . '/auth.php';

exige_login_pagina();
$u = usuario_logado();

if (!eh_admin($u)) {
    http_response_code(403);
    exit('Apenas administradores podem gerenciar feriados.');
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Calendário de feriados</title>
<link rel="stylesheet" href="assets/style.css">
<style>
.feriados-pagina {
  min-height: 100vh;
  padding: 16px;
  color: #172b4d;
  background: #f4f5f7;
}
.feriados-cartao {
  margin: 14px 0;
  padding: 16px;
  border: 1px solid #dfe1e6;
  border-radius: 8px;
  background: #fff;
}
.feriados-form {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}
.feriados-form label {
  display: flex;
  flex-direction: column;
  gap: 5px;
}
.feriados-form input,
.feriados-form select {
  min-height: 40px;
  padding: 8px;
  border: 1px solid #dfe1e6;
  border-radius: 4px;
  font: inherit;
}
.feriados-acoes {
  display: flex;
  grid-column: 1 / -1;
  flex-wrap: wrap;
  gap: 8px;
}
.feriados-tabela {
  width: 100%;
  border-collapse: collapse;
}
.feriados-tabela th,
.feriados-tabela td {
  padding: 8px;
  border-bottom: 1px solid #dfe1e6;
  text-align: left;
}
.feriados-mensagem {
  min-height: 1.5em;
}
@media (max-width: 640px) {
  .feriados-pagina { padding: 10px; }
  .feriados-form { grid-template-columns: 1fr; }
  .feriados-acoes { grid-column: auto; }
  .feriados-acoes button {
    width: 100%;
    min-height: 42px;
  }
  .feriados-tabela thead { display: none; }
  .feriados-tabela,
  .feriados-tabela tbody,
  .feriados-tabela tr,
  .feriados-tabela td {
    display: block;
    width: 100%;
  }
  .feriados-tabela tr {
    margin-bottom: 10px;
    padding: 10px;
    border: 1px solid #dfe1e6;
    border-radius: 6px;
    background: #fff;
  }
  .feriados-tabela td {
    padding: 5px 0;
    border: 0;
  }
  .feriados-tabela td::before {
    display: block;
    color: #626f86;
    content: attr(data-label);
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
  }
}
</style>
</head>
<body>
<header class="topo">
  <strong>Calendário de feriados</strong>
  <div>
    <a class="btn-sec" href="obrigacoes.php">Voltar às obrigações</a>
  </div>
</header>

<main class="feriados-pagina">
  <section class="feriados-cartao">
    <h2 id="tituloFormulario">Cadastrar feriado</h2>
    <p>
      Cadastre feriados nacionais, estaduais e municipais que serão usados
      no cálculo de “Último dia útil”.
    </p>

    <form id="formFeriado" class="feriados-form">
      <input type="hidden" id="feriadoId">

      <label>
        Data
        <input id="feriadoData" type="date" required>
      </label>

      <label>
        Descrição
        <input id="feriadoDescricao" maxlength="160" required>
      </label>

      <label>
        Abrangência
        <select id="feriadoAbrangencia">
          <option value="N">Nacional</option>
          <option value="E">Estadual</option>
          <option value="M">Municipal</option>
        </select>
      </label>

      <label id="feriadoUfWrap" hidden>
        UF
        <input id="feriadoUf" maxlength="2">
      </label>

      <label id="feriadoCidadeWrap" hidden>
        Cidade
        <input id="feriadoCidade" maxlength="100">
      </label>

      <label>
        Situação
        <select id="feriadoAtivo">
          <option value="1">Ativo</option>
          <option value="0">Inativo</option>
        </select>
      </label>

      <div class="feriados-acoes">
        <button class="btn-primario" type="submit">Salvar feriado</button>
        <button type="button" id="limparFeriado">Limpar</button>
      </div>
    </form>
  </section>

  <section class="feriados-cartao">
    <h2>Feriados cadastrados</h2>
    <p id="feriadosMensagem" class="feriados-mensagem" aria-live="polite"></p>
    <div id="listaFeriados"></div>
  </section>
</main>

<script>
(() => {
  'use strict';

  const api = 'api/feriados.php';
  const $ = id => document.getElementById(id);

  function escapar(valor) {
    return String(valor ?? '').replace(/[&<>"']/g, caractere => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;'
    })[caractere]);
  }

  function avisar(texto, erro = false) {
    $('feriadosMensagem').textContent = texto;
    $('feriadosMensagem').style.color = erro ? '#bf2600' : '#172b4d';
  }

  async function chamar(metodo = 'GET', dados = null) {
    const opcoes = { method: metodo, headers: {} };

    if (dados !== null) {
      opcoes.headers['Content-Type'] = 'application/json';
      opcoes.body = JSON.stringify(dados);
    }

    const resposta = await fetch(api, opcoes);
    const json = await resposta.json().catch(() => ({
      ok: false,
      erro: 'Resposta inválida do servidor.'
    }));

    if (!resposta.ok || !json.ok) {
      throw new Error(json.erro || 'Falha ao processar o feriado.');
    }

    return json;
  }

  function atualizarCamposLocalidade() {
    const abrangencia = $('feriadoAbrangencia').value;
    const precisaUf = abrangencia !== 'N';
    const precisaCidade = abrangencia === 'M';

    $('feriadoUfWrap').hidden = !precisaUf;
    $('feriadoCidadeWrap').hidden = !precisaCidade;
    $('feriadoUf').required = precisaUf;
    $('feriadoCidade').required = precisaCidade;
  }

  function limparFormulario() {
    $('formFeriado').reset();
    $('feriadoId').value = '';
    $('feriadoAtivo').value = '1';
    $('tituloFormulario').textContent = 'Cadastrar feriado';
    atualizarCamposLocalidade();
  }

  function nomeAbrangencia(feriado) {
    if (feriado.abrangencia === 'N') {
      return 'Nacional';
    }
    if (feriado.abrangencia === 'E') {
      return `Estadual, ${feriado.uf}`;
    }
    return `Municipal, ${feriado.cidade}/${feriado.uf}`;
  }

  async function listar() {
    const resposta = await chamar();
    const feriados = resposta.dados;

    if (feriados.length === 0) {
      $('listaFeriados').innerHTML = '<p>Nenhum feriado cadastrado.</p>';
      return;
    }

    $('listaFeriados').innerHTML = `
      <table class="feriados-tabela">
        <thead>
          <tr>
            <th>Data</th>
            <th>Descrição</th>
            <th>Abrangência</th>
            <th>Situação</th>
            <th>Ação</th>
          </tr>
        </thead>
        <tbody>
          ${feriados.map(feriado => `
            <tr>
              <td data-label="Data">
                ${escapar(String(feriado.data_feriado).slice(0, 10))}
              </td>
              <td data-label="Descrição">${escapar(feriado.descricao)}</td>
              <td data-label="Abrangência">
                ${escapar(nomeAbrangencia(feriado))}
              </td>
              <td data-label="Situação">
                ${Number(feriado.ativo) === 1 ? 'Ativo' : 'Inativo'}
              </td>
              <td data-label="Ação">
                <button type="button" data-editar="${Number(feriado.id)}">
                  Editar
                </button>
              </td>
            </tr>
          `).join('')}
        </tbody>
      </table>
    `;

    $('listaFeriados').querySelectorAll('[data-editar]').forEach(botao => {
      botao.addEventListener('click', () => {
        const feriado = feriados.find(
          item => Number(item.id) === Number(botao.dataset.editar)
        );
        if (!feriado) return;

        $('feriadoId').value = feriado.id;
        $('feriadoData').value = String(feriado.data_feriado).slice(0, 10);
        $('feriadoDescricao').value = feriado.descricao;
        $('feriadoAbrangencia').value = feriado.abrangencia;
        $('feriadoUf').value = feriado.uf || '';
        $('feriadoCidade').value = feriado.cidade || '';
        $('feriadoAtivo').value = String(feriado.ativo);
        $('tituloFormulario').textContent = 'Editar feriado';

        atualizarCamposLocalidade();
        window.scrollTo({ top: 0, behavior: 'smooth' });
      });
    });
  }

  $('feriadoAbrangencia').addEventListener(
    'change',
    atualizarCamposLocalidade
  );

  $('limparFeriado').addEventListener('click', () => {
    limparFormulario();
    avisar('');
  });

  $('formFeriado').addEventListener('submit', async evento => {
    evento.preventDefault();

    try {
      await chamar('POST', {
        id: Number($('feriadoId').value || 0),
        data_feriado: $('feriadoData').value,
        descricao: $('feriadoDescricao').value.trim(),
        abrangencia: $('feriadoAbrangencia').value,
        uf: $('feriadoUf').value.trim().toUpperCase(),
        cidade: $('feriadoCidade').value.trim(),
        ativo: $('feriadoAtivo').value === '1'
      });

      limparFormulario();
      await listar();
      avisar('Feriado salvo.');
    } catch (erro) {
      avisar(erro.message, true);
    }
  });

  atualizarCamposLocalidade();
  listar().catch(erro => avisar(erro.message, true));
})();
</script>
</body>
</html>