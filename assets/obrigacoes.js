(() => {
  'use strict';

  const api = 'api/obrigacoes.php';
  const $ = id => document.getElementById(id);
  let catalogoObrigacoes = [];
  const gruposRecolhidos = new Set();

  // Status da agenda: P = Pendente, C = Concluída, D = Desobrigado
  const STATUS_ROTULO = {
    P: 'Pendente',
    C: 'Concluída',
    D: 'Desobrigado'
  };
  const RELATORIO_CLASSE = {
    P: 'relatorio-status-pendente',
    C: 'relatorio-status-concluida',
    D: 'relatorio-status-desobrigado'
  };

  async function chamar(acao, metodo = 'GET', dados = null, params = '') {
    const url = `${api}?acao=${encodeURIComponent(acao)}${params}`;
    const opcoes = { method: metodo, headers: {} };

    if (dados !== null) {
      opcoes.headers['Content-Type'] = 'application/json';
      opcoes.body = JSON.stringify(dados);
    }

    const resposta = await fetch(url, opcoes);
    const json = await resposta.json().catch(() => ({
      ok: false,
      erro: 'Resposta inválida do servidor.'
    }));

    if (!resposta.ok || !json.ok) {
      throw new Error(json.erro || 'Falha na requisição.');
    }

    return json;
  }

  function escapar(valor) {
    return String(valor ?? '').replace(/[&<>"']/g, caractere => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;'
    })[caractere]);
  }

  function mensagem(texto, erro = false) {
    const elemento = $('mensagem');
    if (!elemento) return;
    elemento.textContent = texto;
    elemento.style.color = erro ? '#bf2600' : '#172b4d';
  }

  function tabela(cabecalhos, linhas, classe = '') {
    const classeHtml = classe ? ` class="${escapar(classe)}"` : '';
    return `<table${classeHtml}>
      <thead>
        <tr>${cabecalhos.map(item => `<th>${escapar(item)}</th>`).join('')}</tr>
      </thead>
      <tbody>${linhas.join('')}</tbody>
    </table>`;
  }

  function dataCurta(valor) {
    return String(valor ?? '').slice(0, 10);
  }

  function formatarMesAno(valor) {
    const partes = dataCurta(valor).split('-');
    return partes.length >= 2
      ? `${partes[1]}/${partes[0]}`
      : dataCurta(valor);
  }

  function formatarDataBr(valor) {
    const partes = dataCurta(valor).split('-');
    return partes.length === 3
      ? `${partes[2]}/${partes[1]}/${partes[0]}`
      : dataCurta(valor);
  }

  function competenciaInputParaApi(valor) {
    if (!/^\d{4}-\d{2}$/.test(valor)) {
      throw new Error('Informe as competências inicial e final.');
    }

    const [ano, mes] = valor.split('-');
    return `${mes}/${ano}`;
  }

  // Normaliza o status vindo da API (usa CONCLUIDO apenas se STATUS não existir)
  function statusDoItem(item) {
    const codigo = String(item.status || '').toUpperCase();
    if (STATUS_ROTULO[codigo]) return codigo;
    return Number(item.concluido) === 1 ? 'C' : 'P';
  }

  /* Navegação das abas */

  document.querySelectorAll('[data-aba]').forEach(botao => {
    botao.addEventListener('click', () => {
      document.querySelectorAll('[data-painel]').forEach(painel => {
        painel.hidden = painel.dataset.painel !== botao.dataset.aba;
      });

      mensagem('');

      if (botao.dataset.aba === 'empresas') {
        selecionarSubabaEmpresa('cadastro');
      }
    });
  });

  function selecionarSubabaEmpresa(nome) {
    document.querySelectorAll('[data-subpainel]').forEach(painel => {
      painel.hidden = painel.dataset.subpainel !== nome;
    });
  }

  document.querySelectorAll('[data-subaba]').forEach(botao => {
    botao.addEventListener('click', () => {
      selecionarSubabaEmpresa(botao.dataset.subaba);
      mensagem('');
    });
  });

  /* Cadastro de obrigações */

  function atualizarCamposObrigacao() {
    const anual = $('obrPeriodicidade').value === 'A';
    const ultimoDiaUtil = $('obrTipoPrazo').value === 'U';

    $('obrMesWrap').hidden = !anual;
    $('obrMes').required = anual;
    $('obrDeslocWrap').hidden = anual;
    $('obrDiaWrap').hidden = ultimoDiaUtil;
    $('obrDia').required = !ultimoDiaUtil;

    if (ultimoDiaUtil) {
      $('obrDia').value = '';
      $('obrAjuste').value = 'N';
      $('obrAjuste').disabled = true;
    } else {
      $('obrAjuste').disabled = false;
    }
  }

  $('obrPeriodicidade')?.addEventListener('change', atualizarCamposObrigacao);
  $('obrTipoPrazo')?.addEventListener('change', atualizarCamposObrigacao);

  function renderOpcoesVigencia(idsSelecionados = []) {
    const container = $('vigObligacoes');
    if (!container) return;

    const selecionados = new Set(idsSelecionados.map(Number));

    container.innerHTML = catalogoObrigacoes
      .filter(obrigacao =>
        Number(obrigacao.ativo) === 1 ||
        selecionados.has(Number(obrigacao.id))
      )
      .map(obrigacao => {
        const id = Number(obrigacao.id);
        const selecionada = selecionados.has(id);
        const desabilitada =
          Number(obrigacao.ativo) !== 1 && !selecionada;

        return `<label>
          <input type="checkbox"
                 value="${id}"
                 ${selecionada ? 'checked' : ''}
                 ${desabilitada ? 'disabled' : ''}>
          ${escapar(obrigacao.descricao)}${
            Number(obrigacao.ativo) === 1 ? '' : ' (inativa)'
          }
        </label>`;
      })
      .join('');
  }

  async function listarObrigacoes() {
    const resposta = await chamar('obrigacoes');
    catalogoObrigacoes = resposta.dados;

    const linhas = resposta.dados.map(obrigacao => {
      const periodicidade = ({
        M: 'Mensal',
        T: 'Trimestral',
        A: 'Anual'
      })[obrigacao.periodicidade] || '';

      const prazo = String(obrigacao.tipo_prazo || 'D') === 'U'
        ? 'Último dia útil'
        : `${escapar(obrigacao.dia_vencimento)}${
            obrigacao.periodicidade === 'A'
              ? '/' + escapar(obrigacao.mes_vencimento)
              : ''
          }`;

      return `<tr>
        <td data-label="Descrição">${escapar(obrigacao.descricao)}</td>
        <td data-label="Periodicidade">${periodicidade}</td>
        <td data-label="Prazo">${prazo}</td>
        <td data-label="Situação">
          ${Number(obrigacao.ativo) === 1 ? 'Ativa' : 'Inativa'}
        </td>
        <td data-label="Ação">
          <button type="button"
                  data-editar-obr="${Number(obrigacao.id)}">
            Editar
          </button>
        </td>
      </tr>`;
    });

    $('listaObrigacoes').innerHTML = tabela(
      ['Descrição', 'Periodicidade', 'Prazo', 'Situação', 'Ação'],
      linhas,
      'obr-tabela'
    );

    $('listaObrigacoes')
      .querySelectorAll('[data-editar-obr]')
      .forEach(botao => {
        botao.addEventListener('click', () => {
          const obrigacao = resposta.dados.find(
            item => Number(item.id) === Number(botao.dataset.editarObr)
          );

          if (!obrigacao) return;

          $('obrId').value = obrigacao.id;
          $('obrDescricao').value = obrigacao.descricao;
          $('obrPeriodicidade').value = obrigacao.periodicidade;
          $('obrTipoPrazo').value = obrigacao.tipo_prazo || 'D';
          $('obrDia').value = obrigacao.dia_vencimento || '';
          $('obrMes').value = obrigacao.mes_vencimento || '';
          $('obrDesloc').value = obrigacao.deslocamento;
          $('obrAjuste').value =
            obrigacao.ajuste_fim_semana || 'N';
          $('obrAtivo').checked = Number(obrigacao.ativo) === 1;

          atualizarCamposObrigacao();
          $('formObrigacao').scrollIntoView({
            behavior: 'smooth',
            block: 'start'
          });
          $('obrDescricao').focus();
        });
      });

    renderOpcoesVigencia([]);
  }

  $('formObrigacao')?.addEventListener('submit', async evento => {
    evento.preventDefault();

    try {
      await chamar('obrigacao', 'POST', {
        id: Number($('obrId').value || 0),
        descricao: $('obrDescricao').value.trim(),
        periodicidade: $('obrPeriodicidade').value,
        tipo_prazo: $('obrTipoPrazo').value,
        dia_vencimento: $('obrTipoPrazo').value === 'U'
          ? 0
          : Number($('obrDia').value),
        mes_vencimento: $('obrMes').value || null,
        deslocamento: Number($('obrDesloc').value),
        ajuste_fim_semana: $('obrTipoPrazo').value === 'U'
          ? 'N'
          : $('obrAjuste').value,
        ativo: $('obrAtivo').checked
      });

      $('formObrigacao').reset();
      $('obrId').value = '';
      $('obrAtivo').checked = true;
      atualizarCamposObrigacao();

      await listarObrigacoes();
      mensagem('Obrigação salva.');
    } catch (erro) {
      mensagem(erro.message, true);
    }
  });

  $('limparObrigacao')?.addEventListener('click', () => {
    $('formObrigacao').reset();
    $('obrId').value = '';
    $('obrAtivo').checked = true;
    atualizarCamposObrigacao();
    mensagem('');
  });

  /* Carregamento de empresas */

  async function buscarEmpresas() {
    const resposta = await chamar('empresas');
    return Array.isArray(resposta.dados) ? resposta.dados : [];
  }

  function popularSeletorEmpresasRelatorio(empresas) {
    const seletor = $('relatorioEmpresa');
    if (!seletor) return;

    const valorAnterior = seletor.value;
    seletor.replaceChildren();

    const todas = document.createElement('option');
    todas.value = '';
    todas.textContent = 'Todas as empresas';
    seletor.appendChild(todas);

    const ordenadas = [...empresas].sort((a, b) =>
      String(a.nome ?? '').localeCompare(String(b.nome ?? ''), 'pt-BR')
    );

    ordenadas.forEach(empresa => {
      const id = Number(empresa.id);
      if (!Number.isInteger(id) || id <= 0) return;

      const opcao = document.createElement('option');
      opcao.value = String(id);

      const inativa = Number(empresa.ativo) !== 1;
      opcao.textContent = inativa
        ? `${empresa.nome} (inativa)`
        : String(empresa.nome ?? '');

      seletor.appendChild(opcao);
    });

    if (
      valorAnterior &&
      [...seletor.options].some(opcao => opcao.value === valorAnterior)
    ) {
      seletor.value = valorAnterior;
    }
  }

  async function carregarEmpresasFiltroRelatorio() {
    const empresas = await buscarEmpresas();
    popularSeletorEmpresasRelatorio(empresas);
  }

  async function listarEmpresas() {
    const resposta = await chamar('empresas');
    const empresas = Array.isArray(resposta.dados) ? resposta.dados : [];

    popularSeletorEmpresasRelatorio(empresas);

    const linhas = empresas.map(empresa => `<tr>
      <td>${escapar(empresa.nome)}</td>
      <td>${escapar(empresa.documento)}</td>
      <td>${empresa.tipo === 'F' ? 'Pessoa física' : 'Pessoa jurídica'}</td>
      <td>${Number(empresa.ativo) === 1 ? 'Ativa' : 'Inativa'}</td>
      <td>
        <button type="button"
                data-editar-emp="${Number(empresa.id)}">
          Editar
        </button>
      </td>
    </tr>`);

    $('listaEmpresas').innerHTML = tabela(
      ['Nome', 'Documento', 'Tipo', 'Situação', 'Ação'],
      linhas,
      'tabela-empresas'
    );

    const opcoes = empresas.map(empresa =>
      `<option value="${Number(empresa.id)}">${escapar(empresa.nome)}</option>`
    ).join('');

    $('vigEmpresa').innerHTML =
      '<option value="">Selecione</option>' + opcoes;
    $('consultaVigEmpresa').innerHTML =
      '<option value="">Selecione</option>' + opcoes;

    $('listaEmpresas')
      .querySelectorAll('[data-editar-emp]')
      .forEach(botao => {
        botao.addEventListener('click', () => {
          const empresa = empresas.find(
            item => Number(item.id) === Number(botao.dataset.editarEmp)
          );
          if (!empresa) return;

          $('empId').value = empresa.id;
          $('empTipo').value = empresa.tipo;
          $('empDocumento').value = empresa.documento;
          $('empNome').value = empresa.nome;
          $('empData').value = dataCurta(empresa.data_referencia);
          $('empEndereco').value = empresa.endereco || '';
          $('empCidade').value = empresa.cidade || '';
          $('empUf').value = empresa.uf || '';
          $('empAtivo').checked = Number(empresa.ativo) === 1;

          $('formEmpresa').scrollIntoView({
            behavior: 'smooth',
            block: 'start'
          });
        });
      });
  }

  $('formEmpresa')?.addEventListener('submit', async evento => {
    evento.preventDefault();

    try {
      await chamar('empresa', 'POST', {
        id: Number($('empId').value || 0),
        tipo: $('empTipo').value,
        documento: $('empDocumento').value,
        nome: $('empNome').value.trim(),
        data_referencia: $('empData').value,
        endereco: $('empEndereco').value,
        cidade: $('empCidade').value.trim(),
        uf: $('empUf').value.trim().toUpperCase(),
        ativo: $('empAtivo').checked
      });

      $('formEmpresa').reset();
      $('empId').value = '';
      $('empAtivo').checked = true;

      await listarEmpresas();
      mensagem('Empresa salva.');
    } catch (erro) {
      mensagem(erro.message, true);
    }
  });

  $('limparEmpresa')?.addEventListener('click', () => {
    $('formEmpresa').reset();
    $('empId').value = '';
    $('empAtivo').checked = true;
    mensagem('');
  });

  /* Vigências */

  function limparFormVigencia() {
    $('formVigencia').reset();
    $('vigenciaId').value = '';
    $('vigEmpresa').disabled = false;
    $('vigData').disabled = false;
    $('vigenciaFormTitulo').textContent = 'Nova vigência';
    $('salvarVigencia').textContent = 'Registrar vigência';
    $('cancelarEdicaoVigencia').hidden = true;
    renderOpcoesVigencia([]);
  }

  $('cancelarEdicaoVigencia')?.addEventListener(
    'click',
    limparFormVigencia
  );

  $('formVigencia')?.addEventListener('submit', async evento => {
    evento.preventDefault();

    const vigenciaId = Number($('vigenciaId').value || 0);
    const empresaId = Number($('vigEmpresa').value);
    const obrigacoes = [
      ...document.querySelectorAll('#vigObligacoes input:checked')
    ].map(input => Number(input.value));

    try {
      await chamar('vigencia', 'POST', {
        vigencia_id: vigenciaId,
        empresa_id: empresaId,
        data_inicio: $('vigData').value,
        obrigacoes
      });

      limparFormVigencia();
      mensagem(
        vigenciaId > 0
          ? 'Vigência atualizada.'
          : 'Vigência registrada.'
      );

      if (Number($('consultaVigEmpresa').value) === empresaId) {
        await consultarVigencias();
      }
    } catch (erro) {
      mensagem(erro.message, true);
    }
  });

  async function consultarVigencias() {
    const empresaId = Number($('consultaVigEmpresa').value);

    if (empresaId <= 0) {
      mensagem('Selecione uma empresa para consultar as vigências.', true);
      return;
    }

    const resposta = await chamar(
      'vigencias',
      'GET',
      null,
      `&empresa_id=${encodeURIComponent(empresaId)}`
    );

    const grupos = new Map();

    resposta.dados.forEach(vigencia => {
      const chave = String(vigencia.id);

      if (!grupos.has(chave)) {
        grupos.set(chave, {
          id: Number(vigencia.id),
          data: dataCurta(vigencia.data_inicio),
          obrigacoes: []
        });
      }

      if (vigencia.obrigacao_id) {
        grupos.get(chave).obrigacoes.push({
          id: Number(vigencia.obrigacao_id),
          descricao: vigencia.descricao
        });
      }
    });

    const vigencias = [...grupos.values()];
    const linhas = vigencias.map(vigencia => `
      <tr>
        <td data-label="Início">${escapar(vigencia.data)}</td>
        <td data-label="Obrigações">${
          vigencia.obrigacoes.length
            ? vigencia.obrigacoes
                .map(item => escapar(item.descricao))
                .join(', ')
            : 'Sem obrigações'
        }</td>
        <td data-label="Ação">
          <button type="button"
                  data-editar-vigencia="${vigencia.id}">
            Editar vínculos
          </button>
        </td>
      </tr>
    `);

    $('listaVigencias').innerHTML = tabela(
      ['Início', 'Obrigações', 'Ação'],
      linhas,
      'tabela-vigencias'
    );

    $('listaVigencias')
      .querySelectorAll('[data-editar-vigencia]')
      .forEach(botao => {
        botao.addEventListener('click', () => {
          const vigencia = vigencias.find(
            item => item.id === Number(botao.dataset.editarVigencia)
          );

          if (vigencia) {
            iniciarEdicaoVigencia(vigencia, empresaId);
          }
        });
      });
  }

  function iniciarEdicaoVigencia(vigencia, empresaId) {
    $('vigenciaId').value = vigencia.id;
    $('vigEmpresa').value = String(empresaId);
    $('vigData').value = vigencia.data;
    $('vigEmpresa').disabled = true;
    $('vigData').disabled = true;
    $('vigenciaFormTitulo').textContent =
      `Editar obrigações da vigência de ${vigencia.data}`;
    $('salvarVigencia').textContent = 'Salvar vínculos';
    $('cancelarEdicaoVigencia').hidden = false;

    renderOpcoesVigencia(vigencia.obrigacoes.map(item => item.id));
    selecionarSubabaEmpresa('vigencias');

    $('formVigencia').scrollIntoView({
      behavior: 'smooth',
      block: 'start'
    });
  }

  $('consultarVigencias')?.addEventListener('click', () => {
    consultarVigencias().catch(erro => mensagem(erro.message, true));
  });

  /* Confirmação para atualizar a agenda */

  function perguntarComoTratarConcluidas(quantidade) {
    const dialogo = $('confirmacaoAgenda');
    const texto = $('confirmacaoAgendaTexto');
    const botaoSim = $('btnManterConcluidas');
    const botaoNao = $('btnRecalcularPendentes');

    texto.textContent =
      `Existem ${quantidade} obrigação(ões) concluída(s) ou desobrigada(s). ` +
      'Deseja manter esses status? Itens que não se aplicarem mais ' +
      'à competência serão removidos. Se escolher “Não”, todas as ' +
      'obrigações aplicáveis serão recriadas como pendentes.';

    if (typeof dialogo.showModal !== 'function') {
      return Promise.resolve(
        window.confirm(
          `${texto.textContent}\n\n` +
          'OK = Sim, manter status. Cancelar = Não, deixar pendentes.'
        )
          ? 'manter'
          : 'pendente'
      );
    }

    return new Promise(resolve => {
      let finalizado = false;

      function limparListeners() {
        botaoSim.removeEventListener('click', escolherSim);
        botaoNao.removeEventListener('click', escolherNao);
        dialogo.removeEventListener('cancel', escolherNaoPorTecla);
        dialogo.removeEventListener('close', fecharSemEscolha);
      }

      function finalizar(opcao) {
        if (finalizado) return;
        finalizado = true;
        limparListeners();

        if (dialogo.open) {
          dialogo.close();
        }

        $('atualizarAgenda').focus();
        resolve(opcao);
      }

      function escolherSim() {
        finalizar('manter');
      }

      function escolherNao() {
        finalizar('pendente');
      }

      function escolherNaoPorTecla(evento) {
        evento.preventDefault();
        escolherNao();
      }

      function fecharSemEscolha() {
        if (!finalizado) {
          finalizar('pendente');
        }
      }

      botaoSim.addEventListener('click', escolherSim);
      botaoNao.addEventListener('click', escolherNao);
      dialogo.addEventListener('cancel', escolherNaoPorTecla);
      dialogo.addEventListener('close', fecharSemEscolha);

      dialogo.showModal();
      botaoNao.focus();
    });
  }

  /* Árvore da agenda por empresa */

  function montarGruposEmpresa(itens) {
    const grupos = new Map();

    itens
      .filter(item => Number(item.ativo) === 1)
      .forEach(item => {
        const empresaId = Number(item.empresa_id);
        const nome = item.empresa_nome || 'Empresa sem nome';
        const chave = empresaId > 0
          ? `empresa-${empresaId}`
          : `empresa-nome-${nome.toLocaleLowerCase('pt-BR')}`;

        if (!grupos.has(chave)) {
          grupos.set(chave, { chave, nome, itens: [] });
        }

        grupos.get(chave).itens.push(item);
      });

    return [...grupos.values()].sort((a, b) =>
      a.nome.localeCompare(b.nome, 'pt-BR')
    );
  }

  function registrarEventosTreeView() {
    $('agendaResultado')
      .querySelectorAll('[data-toggle-grupo]')
      .forEach(botao => {
        botao.addEventListener('click', () => {
          const chave = botao.dataset.toggleGrupo;
          const expandido =
            botao.getAttribute('aria-expanded') === 'true';

          botao.setAttribute(
            'aria-expanded',
            expandido ? 'false' : 'true'
          );

          if (expandido) {
            gruposRecolhidos.add(chave);
          } else {
            gruposRecolhidos.delete(chave);
          }

          $('agendaResultado')
            .querySelectorAll('[data-grupo]')
            .forEach(linha => {
              if (linha.dataset.grupo === chave) {
                linha.hidden = expandido;
              }
            });
        });
      });

    $('agendaResultado')
      .querySelectorAll('[data-status]')
      .forEach(seletor => {
        seletor.addEventListener('change', async () => {
          const novoStatus = seletor.value;

          try {
            await chamar('status', 'PUT', {
              id: Number(seletor.dataset.status),
              status: novoStatus
            });
            await abrirAgenda(false);
          } catch (erro) {
            seletor.value = seletor.dataset.anterior;
            mensagem(erro.message, true);
          }
        });
      });
  }

  function renderAgenda(itens) {
    const grupos = montarGruposEmpresa(itens);

    if (grupos.length === 0) {
      $('agendaResultado').innerHTML =
        '<p class="agenda-vazia">Nenhuma obrigação nesta competência.</p>';
      return;
    }

    const linhas = [];

    grupos.forEach((grupo, indice) => {
      const grupoDomId = `agenda-grupo-${indice}`;
      const recolhido = gruposRecolhidos.has(grupo.chave);

      linhas.push(`
        <tr class="agenda-empresa">
          <td colspan="4">
            <button type="button"
                    class="agenda-empresa-controle"
                    data-toggle-grupo="${escapar(grupo.chave)}"
                    aria-expanded="${recolhido ? 'false' : 'true'}"
                    aria-controls="${escapar(grupoDomId)}">
              <span class="agenda-seta" aria-hidden="true">▾</span>
              <span>${escapar(grupo.nome)}</span>
              <span class="agenda-empresa-total">
                (${grupo.itens.length}
                ${grupo.itens.length === 1 ? 'obrigação' : 'obrigações'})
              </span>
            </button>
          </td>
        </tr>
      `);

      grupo.itens.forEach((item, itemIndice) => {
        const status = statusDoItem(item);

        linhas.push(`
          <tr class="agenda-obrigacao status-${status}"
              data-grupo="${escapar(grupo.chave)}"
              id="${escapar(grupoDomId)}-item-${itemIndice}"
              ${recolhido ? 'hidden' : ''}>
            <td>${escapar(item.obrigacao_descricao)}</td>
            <td>${escapar(formatarMesAno(item.periodo_referencia))}</td>
            <td>${escapar(formatarDataBr(item.vencimento))}</td>
            <td>
              <select class="agenda-status"
                      data-status="${Number(item.id)}"
                      data-anterior="${status}"
                      aria-label="Situação de ${escapar(item.obrigacao_descricao)} de ${escapar(grupo.nome)}">
                ${Object.entries(STATUS_ROTULO).map(([codigo, rotulo]) =>
                  `<option value="${codigo}"${codigo === status ? ' selected' : ''}>${rotulo}</option>`
                ).join('')}
              </select>
            </td>
          </tr>
        `);
      });
    });

    $('agendaResultado').innerHTML = tabela(
      ['Obrigação', 'Período de referência', 'Vencimento', 'Status'],
      linhas,
      'agenda-tabela'
    );

    registrarEventosTreeView();
  }

  async function abrirAgenda(mostrarMensagem = true) {
    try {
      const competencia = $('competencia').value.trim();
      const resposta = await chamar(
        'agenda',
        'GET',
        null,
        `&competencia=${encodeURIComponent(competencia)}`
      );

      $('atualizarAgenda').hidden = false;
      $('atualizarAgenda').textContent =
        resposta.existe ? 'Atualizar agenda' : 'Gerar agenda';
      $('agendaResultado').dataset.marcados =
        String(resposta.marcados || 0);

      renderAgenda(resposta.dados);

      if (mostrarMensagem) {
        mensagem(
          resposta.existe
            ? 'Agenda carregada.'
            : 'Ainda não existe agenda para esta competência.'
        );
      }
    } catch (erro) {
      mensagem(erro.message, true);
    }
  }

  $('abrirAgenda')?.addEventListener('click', () => abrirAgenda());

  $('atualizarAgenda')?.addEventListener('click', async () => {
    const competencia = $('competencia').value.trim();
    const marcados = Number(
      $('agendaResultado').dataset.marcados || 0
    );

    const acaoConcluidas = marcados > 0
      ? await perguntarComoTratarConcluidas(marcados)
      : 'pendente';

    try {
      const resultado = await chamar('agenda', 'POST', {
        competencia,
        acao_concluidas: acaoConcluidas
      });

      await abrirAgenda(false);

      if (acaoConcluidas === 'manter') {
        mensagem(
          'Agenda atualizada. Status mantidos: ' +
          `${Number(resultado.mantidos || 0)}.`
        );
      } else {
        mensagem(
          'Agenda atualizada. Obrigações aplicáveis recriadas como pendentes: ' +
          `${Number(resultado.gerados || 0)}.`
        );
      }
    } catch (erro) {
      mensagem(erro.message, true);
    }
  });

  /* Relatório */

  async function buscarRelatorio() {
    const inicio = competenciaInputParaApi($('relatorioInicio').value);
    const fim = competenciaInputParaApi($('relatorioFim').value);
    const status = $('relatorioStatus').value;
    const empresaId = $('relatorioEmpresa')?.value || '';

    if ($('relatorioInicio').value > $('relatorioFim').value) {
      throw new Error(
        'A competência inicial não pode ser posterior à competência final.'
      );
    }

    const parametros = new URLSearchParams({
      acao: 'relatorio',
      competencia_inicio: inicio,
      competencia_fim: fim,
      status
    });

    if (empresaId !== '') {
      parametros.set('empresa_id', empresaId);
    }

    const resposta = await fetch(`${api}?${parametros.toString()}`);
    const json = await resposta.json().catch(() => ({
      ok: false,
      erro: 'Resposta inválida do servidor.'
    }));

    if (!resposta.ok || !json.ok) {
      throw new Error(json.erro || 'Falha ao buscar o relatório.');
    }

    return json;
  }

  function renderRelatorio(itens) {
    const container = $('relatorioResultado');

    if (!itens.length) {
      container.innerHTML =
        '<p class="relatorio-sem-resultados">' +
        'Nenhuma obrigação encontrada para os filtros selecionados.' +
        '</p>';
      return;
    }

    const grupos = new Map();

    itens.forEach(item => {
      const empresaId = Number(item.empresa_id);
      const nome = item.empresa_nome || 'Empresa sem nome';
      const chave = empresaId > 0
        ? `relatorio-empresa-${empresaId}`
        : `relatorio-nome-${nome.toLocaleLowerCase('pt-BR')}`;

      if (!grupos.has(chave)) {
        grupos.set(chave, { chave, nome, itens: [] });
      }

      grupos.get(chave).itens.push(item);
    });

    const gruposOrdenados = [...grupos.values()].sort((a, b) =>
      a.nome.localeCompare(b.nome, 'pt-BR')
    );

    container.innerHTML = gruposOrdenados.map((grupo, indice) => {
      const idGrupo = `relatorio-grupo-${indice}`;
      const linhas = grupo.itens.map(item => {
        const status = statusDoItem(item);

        return `<tr class="relatorio-obrigacao status-${status}"
                    data-relatorio-grupo="${escapar(grupo.chave)}">
          <td data-label="Obrigação">
            ${escapar(item.obrigacao_descricao)}
          </td>
          <td data-label="Competência">
            ${escapar(formatarMesAno(item.competencia))}
          </td>
          <td data-label="Período de referência">
            ${escapar(formatarMesAno(item.periodo_referencia))}
          </td>
          <td data-label="Vencimento">
            ${escapar(formatarDataBr(item.vencimento))}
          </td>
          <td data-label="Status">
            <span class="${RELATORIO_CLASSE[status]}">
              ${STATUS_ROTULO[status]}
            </span>
          </td>
        </tr>`;
      }).join('');

      return `<section class="relatorio-grupo">
        <button type="button"
                class="relatorio-grupo-titulo"
                data-toggle-relatorio="${escapar(grupo.chave)}"
                aria-expanded="true"
                aria-controls="${escapar(idGrupo)}">
          <span class="relatorio-grupo-seta" aria-hidden="true">▾</span>
          ${escapar(grupo.nome)}
          <span>(${grupo.itens.length})</span>
        </button>
        <table class="relatorio-tabela"
               id="${escapar(idGrupo)}">
          <thead>
            <tr>
              <th>Obrigação</th>
              <th>Competência</th>
              <th>Período de referência</th>
              <th>Vencimento</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>${linhas}</tbody>
        </table>
      </section>`;
    }).join('');

    container
      .querySelectorAll('[data-toggle-relatorio]')
      .forEach(botao => {
        botao.addEventListener('click', () => {
          const chave = botao.dataset.toggleRelatorio;
          const expandido =
            botao.getAttribute('aria-expanded') === 'true';

          botao.setAttribute(
            'aria-expanded',
            expandido ? 'false' : 'true'
          );

          container
            .querySelectorAll('[data-relatorio-grupo]')
            .forEach(linha => {
              if (linha.dataset.relatorioGrupo === chave) {
                linha.hidden = expandido;
              }
            });
        });
      });
  }

  async function executarBuscaRelatorio(evento = null) {
    if (evento) {
      evento.preventDefault();
      evento.stopPropagation();
    }

    mensagem('');
    $('relatorioResumo').textContent = '';
    $('relatorioResultado').innerHTML = '';

    const botao = $('buscarRelatorio');
    botao.disabled = true;
    botao.textContent = 'Buscando...';

    try {
      const resposta = await buscarRelatorio();
      renderRelatorio(resposta.dados);
      $('relatorioResumo').textContent =
        `${resposta.dados.length} obrigação(ões) encontrada(s).`;
    } catch (erro) {
      $('relatorioResultado').innerHTML = '';
      $('relatorioResumo').textContent = '';
      mensagem(erro.message, true);
    } finally {
      botao.disabled = false;
      botao.textContent = 'Buscar';
    }
  }

  $('buscarRelatorio')?.addEventListener(
    'click',
    executarBuscaRelatorio
  );

  $('formRelatorio')?.addEventListener(
    'submit',
    executarBuscaRelatorio
  );

  $('imprimirRelatorio')?.addEventListener('click', () => {
    if (!$('relatorioResultado').innerHTML.trim()) {
      mensagem('Busque o relatório antes de imprimir.', true);
      return;
    }

    window.print();
  });

  /* Inicialização */

  const hoje = new Date();
  const competenciaAtual =
    `${hoje.getFullYear()}-${String(hoje.getMonth() + 1).padStart(2, '0')}`;

  if ($('competencia')) {
    $('competencia').value =
      `${String(hoje.getMonth() + 1).padStart(2, '0')}/${hoje.getFullYear()}`;
  }

  if ($('relatorioInicio')) {
    $('relatorioInicio').value = competenciaAtual;
  }

  if ($('relatorioFim')) {
    $('relatorioFim').value = competenciaAtual;
  }

  carregarEmpresasFiltroRelatorio().catch(erro => {
    mensagem(erro.message, true);
  });

  if (window.OBR_ADMIN) {
    atualizarCamposObrigacao();

    Promise.all([
      listarObrigacoes(),
      listarEmpresas()
    ]).catch(erro => mensagem(erro.message, true));
  }
})();