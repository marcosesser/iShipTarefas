<?php
require_once __DIR__ . '/auth.php';
exige_login_pagina();
$u = usuario_logado();
$isAdmin = eh_admin($u);
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0079bf">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="iShipTarefas">
<link rel="manifest" href="./manifest.webmanifest">
<link rel="icon" href="./assets/icon-192.svg" type="image/svg+xml">
<title>Obrigações acessórias</title>
<link rel="stylesheet" href="assets/style.css?v=8">
<style>
.confirmacao-agenda {
  width: min(460px, calc(100% - 24px));
  max-height: min(90vh, 640px);
  padding: 20px;
  border: 0;
  border-radius: 10px;
  color: #172b4d;
  box-shadow: 0 12px 36px rgba(9, 30, 66, .28);
}
.confirmacao-agenda::backdrop {
  background: rgba(9, 30, 66, .58);
}
.confirmacao-agenda h2 {
  margin: 0 0 10px;
  font-size: 19px;
}
.confirmacao-agenda p {
  margin: 0;
  line-height: 1.5;
  overflow-wrap: anywhere;
}
.confirmacao-agenda-acoes {
  display: flex;
  justify-content: flex-end;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 20px;
}
.confirmacao-agenda-acoes button {
  min-height: 42px;
}
.relatorio-filtros {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: 10px;
  margin-bottom: 14px;
}
.relatorio-filtros label {
  display: flex;
  flex-direction: column;
  gap: 5px;
}
.relatorio-filtros input,
.relatorio-filtros select {
  min-height: 40px;
  padding: 7px;
  border: 1px solid #dfe1e6;
  border-radius: 4px;
  font: inherit;
}
.relatorio-grupo {
  margin: 12px 0;
  border: 1px solid #dfe1e6;
  border-radius: 8px;
  overflow: hidden;
  background: #fff;
}
.relatorio-grupo-titulo {
  width: 100%;
  padding: 11px 12px;
  color: #172b4d;
  background: #e9f2fb;
  font-weight: 700;
  text-align: left;
}
.relatorio-grupo-titulo:hover {
  background: #dceafb;
}
.relatorio-grupo-seta {
  display: inline-block;
  margin-right: 6px;
  transition: transform .15s ease;
}
.relatorio-grupo-titulo[aria-expanded="false"] .relatorio-grupo-seta {
  transform: rotate(-90deg);
}
.relatorio-tabela {
  width: 100%;
  border-collapse: collapse;
}
.relatorio-tabela th,
.relatorio-tabela td {
  padding: 8px;
  border-bottom: 1px solid #dfe1e6;
  text-align: left;
  overflow-wrap: anywhere;
}
.relatorio-tabela th {
  background: #f4f5f7;
}
.relatorio-sem-resultados {
  padding: 14px;
  color: #626f86;
}

/* Textos dos status (legíveis sobre as cores suaves das linhas) */
.relatorio-status-concluida {
  color: #1e6b3a;
  font-weight: 600;
}
.relatorio-status-pendente {
  color: #a12b2b;
  font-weight: 600;
}
.relatorio-status-desobrigado {
  color: #8a6100;
  font-weight: 600;
}

/* Cores suaves das linhas por status */
.agenda-tabela tr.status-C,
.relatorio-tabela tr.status-C {
  background: #e6f4ea;
}
.agenda-tabela tr.status-D,
.relatorio-tabela tr.status-D {
  background: #fff5d6;
}
.agenda-tabela tr.status-P,
.relatorio-tabela tr.status-P {
  background: #fde8e8;
}

/* Seletor da agenda transparente, para a cor da linha aparecer */
.agenda-tabela .agenda-status {
  background: transparent;
}

@media (max-width: 640px) {
  .relatorio-filtros {
    align-items: stretch;
    flex-direction: column;
  }
  .relatorio-filtros label,
  .relatorio-filtros button {
    width: 100%;
  }
  .relatorio-filtros button {
    min-height: 42px;
  }
  .relatorio-tabela thead {
    display: none;
  }
  .relatorio-tabela,
  .relatorio-tabela tbody,
  .relatorio-tabela tr,
  .relatorio-tabela td {
    display: block;
    width: 100%;
  }
  .relatorio-tabela tr {
    padding: 9px 10px;
    border-bottom: 1px solid #dfe1e6;
  }
  .relatorio-tabela td {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    padding: 5px 0;
    border: 0;
    text-align: right;
  }
  .relatorio-tabela td::before {
    content: attr(data-label);
    color: #626f86;
    font-size: 11px;
    font-weight: 700;
    text-align: left;
    text-transform: uppercase;
  }
}
@media print {
  @page {
    size: auto;
    margin: 14mm;
  }
  body {
    color: #111 !important;
    background: #fff !important;
  }
  body > header,
  .modulo > .abas-modulo,
  #mensagem,
  .relatorio-filtros,
  #confirmacaoAgenda,
  [data-painel]:not([data-painel="relatorio"]) {
    display: none !important;
  }
  .modulo {
    min-height: 0 !important;
    padding: 0 !important;
    background: #fff !important;
  }
  [data-painel="relatorio"] {
    display: block !important;
    margin: 0 !important;
    padding: 0 !important;
    background: #fff !important;
  }
  [data-painel="relatorio"] > h2 {
    margin: 0 0 12px;
    color: #111 !important;
  }
  .relatorio-grupo {
    break-inside: avoid;
    margin: 0 0 14px;
    border: 1px solid #999;
    overflow: visible;
  }
  .relatorio-grupo-titulo {
    color: #111 !important;
    background: #eee !important;
    print-color-adjust: exact;
    -webkit-print-color-adjust: exact;
  }
  .relatorio-tabela tr[hidden] {
    display: table-row !important;
  }
  .relatorio-tabela tr,
  .relatorio-tabela tr.status-C,
  .relatorio-tabela tr.status-D,
  .relatorio-tabela tr.status-P {
    background: none !important;
  }
  .relatorio-tabela th,
  .relatorio-tabela td {
    color: #111 !important;
    border-color: #bbb !important;
  }
  .relatorio-status-concluida,
  .relatorio-status-pendente,
  .relatorio-status-desobrigado {
    color: #111 !important;
  }
}
</style>
</head>
<body>
<header class="topo topo-modulo">
  <strong>Obrigações acessórias</strong>
  <div class="topo-acoes">
    <?php if ($isAdmin): ?>
      <a class="btn-sec" href="feriados.php">Calendário de feriados</a>
    <?php endif; ?>
    <button type="button" id="pwaInstallButton" class="btn-sec">Instalar</button>
    <a class="btn-sec" href="index.php">Voltar ao quadro</a>
  </div>
</header>
<main class="modulo">
  <nav class="abas-modulo" aria-label="Áreas do módulo">
    <button type="button" data-aba="agenda">Agenda</button>
    <button type="button" data-aba="relatorio">Relatório</button>
    <?php if ($isAdmin): ?>
      <button type="button" data-aba="obrigacoes">Obrigações</button>
      <button type="button" data-aba="empresas">Empresas</button>
    <?php endif; ?>
  </nav>
  <div id="mensagem" class="mensagem" role="status" aria-live="polite"></div>
  <section data-painel="agenda">
    <h2>Agenda por competência</h2>
    <div class="linha agenda-controles">
      <label>
        Competência MM/AAAA
        <input id="competencia"
               placeholder="MM/AAAA"
               maxlength="7"
               inputmode="numeric"
               autocomplete="off">
      </label>
      <button type="button" id="abrirAgenda" class="btn-primario">Abrir</button>
      <button type="button" id="atualizarAgenda" hidden>Gerar agenda</button>
    </div>
    <div id="agendaResultado"></div>
  </section>
  <section data-painel="relatorio" hidden>
    <h2>Relatório de obrigações</h2>
    <form id="formRelatorio" class="relatorio-filtros">
      <label>
        Competência inicial
        <input id="relatorioInicio" type="month" required>
      </label>
      <label>
        Competência final
        <input id="relatorioFim" type="month" required>
      </label>
      <label>
        Empresa
        <select id="relatorioEmpresa">
          <option value="">Todas as empresas</option>
        </select>
      </label>
      <label>
        Status
        <select id="relatorioStatus">
          <option value="todos">Todos</option>
          <option value="pendente">Pendente</option>
          <option value="concluida">Concluída</option>
          <option value="desobrigado">Desobrigado</option>
        </select>
      </label>
      <button type="button"
              id="buscarRelatorio"
              class="btn-primario">
        Buscar
      </button>
      <button type="button" id="imprimirRelatorio">Imprimir lista</button>
    </form>
    <div id="relatorioResumo" aria-live="polite"></div>
    <div id="relatorioResultado"></div>
  </section>
  <?php if ($isAdmin): ?>
  <section data-painel="obrigacoes" class="obr-painel" hidden>
    <h2>Obrigações acessórias</h2>
    <div class="obr-bloco">
      <div class="obr-bloco-cabecalho">
        <h3>Cadastro de obrigação</h3>
        <p>Preencha os dados e salve. Para editar, selecione uma obrigação na lista.</p>
      </div>
      <form id="formObrigacao" class="obr-formulario">
        <input type="hidden" id="obrId">
        <div class="obr-form-grid">
          <label class="obr-campo obr-campo-descricao">
            <span>Descrição</span>
            <input id="obrDescricao" maxlength="160" required>
          </label>
          <label class="obr-campo">
            <span>Periodicidade</span>
            <select id="obrPeriodicidade">
              <option value="M">Mensal</option>
              <option value="T">Trimestral</option>
              <option value="A">Anual</option>
            </select>
          </label>
          <label class="obr-campo">
            <span>Regra do prazo</span>
            <select id="obrTipoPrazo">
              <option value="D">Dia definido</option>
              <option value="U">Último dia útil do mês</option>
            </select>
          </label>
          <label class="obr-campo" id="obrDiaWrap">
            <span>Dia do vencimento</span>
            <input id="obrDia" type="number" min="1" max="31" required>
          </label>
          <label class="obr-campo" id="obrMesWrap" hidden>
            <span>Mês do vencimento anual</span>
            <input id="obrMes" type="number" min="1" max="12">
          </label>
          <label class="obr-campo" id="obrDeslocWrap">
            <span>Competência de exibição</span>
            <select id="obrDesloc">
              <option value="1">Mês seguinte ao período</option>
              <option value="2">Mês subsequente ao período</option>
            </select>
          </label>
          <label class="obr-campo">
            <span>Ajuste quando cair no fim de semana</span>
            <select id="obrAjuste">
              <option value="N">Não ajustar</option>
              <option value="A">Antecipar</option>
              <option value="P">Postergar</option>
            </select>
          </label>
        </div>
        <p>
          Para “Último dia útil”, o sistema considera fins de semana e feriados
          ativos cadastrados para a UF e a cidade da empresa.
        </p>
        <label class="obr-checkbox">
          <input id="obrAtivo" type="checkbox" checked>
          <span>Obrigação ativa</span>
        </label>
        <div class="obr-form-acoes">
          <button class="btn-primario" type="submit">Salvar obrigação</button>
          <button type="button" id="limparObrigacao">Limpar formulário</button>
        </div>
      </form>
    </div>
    <div class="obr-bloco">
      <div class="obr-bloco-cabecalho">
        <h3>Obrigações cadastradas</h3>
        <p>Use Editar para carregar uma obrigação no formulário.</p>
      </div>
      <div id="listaObrigacoes"></div>
    </div>
  </section>
  <section data-painel="empresas" hidden>
    <h2>Empresas</h2>
    <nav class="subabas-empresas" aria-label="Seções de empresas">
      <button type="button" data-subaba="cadastro">Cadastro</button>
      <button type="button" data-subaba="vigencias">Vigências</button>
    </nav>
    <div data-subpainel="cadastro">
      <h3>Cadastro de empresas</h3>
      <form id="formEmpresa">
        <input type="hidden" id="empId">
        <div class="linha">
          <label>Tipo
            <select id="empTipo">
              <option value="F">Pessoa física</option>
              <option value="J">Pessoa jurídica</option>
            </select>
          </label>
          <label>CPF/CNPJ
            <input id="empDocumento" maxlength="18" required>
          </label>
          <label>Nome/Razão social
            <input id="empNome" maxlength="160" required>
          </label>
          <label>Data de nascimento/abertura
            <input id="empData" type="date" required>
          </label>
          <label>Endereço
            <input id="empEndereco" maxlength="200">
          </label>
          <label>Cidade
            <input id="empCidade" maxlength="100" required>
          </label>
          <label>UF
            <input id="empUf" maxlength="2" size="2" required>
          </label>
          <label>
            <input id="empAtivo" type="checkbox" checked>
            Ativa
          </label>
          <button class="btn-primario" type="submit">Salvar empresa</button>
          <button type="button" id="limparEmpresa">Limpar</button>
        </div>
      </form>
      <div id="listaEmpresas"></div>
    </div>
    <div data-subpainel="vigencias" hidden>
      <h3 id="vigenciaFormTitulo">Nova vigência</h3>
      <form id="formVigencia">
        <input type="hidden" id="vigenciaId">
        <div class="linha">
          <label>Empresa
            <select id="vigEmpresa" required></select>
          </label>
          <label>Início da vigência
            <input id="vigData" type="date" required>
          </label>
        </div>
        <p>
          Selecione zero ou mais obrigações. Uma vigência sem seleção indica
          que a empresa não terá obrigações acessórias a partir dessa data.
          Ao editar, somente os vínculos podem ser alterados.
        </p>
        <div id="vigObligacoes"></div>
        <div class="acoes">
          <button type="button" id="cancelarEdicaoVigencia" hidden>
            Cancelar edição
          </button>
          <button class="btn-primario" id="salvarVigencia" type="submit">
            Registrar vigência
          </button>
        </div>
      </form>
      <h3>Consultar vigências por empresa</h3>
      <div class="linha">
        <label>Empresa
          <select id="consultaVigEmpresa"></select>
        </label>
        <button type="button" id="consultarVigencias">Consultar</button>
      </div>
      <div id="listaVigencias"></div>
    </div>
  </section>
  <?php endif; ?>
</main>
<dialog id="confirmacaoAgenda" class="confirmacao-agenda">
  <h2 id="confirmacaoAgendaTitulo">Atualizar agenda</h2>
  <p id="confirmacaoAgendaTexto"></p>
  <div class="confirmacao-agenda-acoes">
    <button type="button"
            id="btnManterConcluidas"
            class="btn-primario">
      Sim, manter status
    </button>
    <button type="button"
            id="btnRecalcularPendentes"
            class="btn-sec-escuro"
            autofocus>
      Não, deixar tudo pendente
    </button>
  </div>
</dialog>
<script>
window.OBR_ADMIN = <?= $isAdmin ? 'true' : 'false' ?>;
</script>
<script src="assets/obrigacoes.js?v=13"></script>
<script src="assets/pwa.js?v=2"></script>
</body>
</html>