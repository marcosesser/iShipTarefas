const API = {
  colunas:  'api/colunas.php',
  tarefas:  'api/tarefas.php',
  eventos:  'api/eventos.php',
  anexos:   'api/anexos.php',
  usuarios: 'api/usuarios.php',
};

const quadro = document.getElementById('quadro');
const USER = window.USUARIO;
USER.id = Number(USER.id);

let estado = { colunas: [], tarefas: [] };
let tarefaAberta = null; // id da tarefa cujo modal está aberto

// ---------- Utilitários ----------
async function chamar(url, metodo = 'GET', corpo = null) {
  const opts = { method: metodo, headers: {} };
  if (corpo instanceof FormData) {
    opts.body = corpo;
  } else if (corpo) {
    opts.headers['Content-Type'] = 'application/json';
    opts.body = JSON.stringify(corpo);
  }
  const r = await fetch(url, opts);
  const j = await r.json().catch(() => ({ ok: false, erro: 'Resposta inválida do servidor.' }));
  if (!j.ok) throw new Error(j.erro || 'Erro na requisição.');
  return j;
}

const esc = s => String(s ?? '').replace(/[&<>"']/g, c =>
  ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

function abrirModal(titulo, html) {
  document.getElementById('modalTitulo').textContent = titulo;
  document.getElementById('modalCorpo').innerHTML = html;
  document.getElementById('modal').classList.remove('oculto');
}
function fecharModal() {
  document.getElementById('modal').classList.add('oculto');
  tarefaAberta = null;
}
document.getElementById('modalFechar').onclick = fecharModal;

function formatarTamanho(b) {
  if (b < 1024) return b + ' B';
  if (b < 1048576) return (b / 1024).toFixed(1) + ' KB';
  return (b / 1048576).toFixed(1) + ' MB';
}

// Permissões espelhadas do servidor (auth.php)
const podeEditarTarefa = t => USER.is_admin || Number(t.autor_id) === USER.id;
const podeCriarEvento  = t => USER.is_admin || Number(t.autor_id) === USER.id
                              || (t.acesso || []).includes(USER.id);
const podeEditarEvento = (ev, t) => USER.is_admin || Number(ev.autor_id) === USER.id
                                    || Number(t.autor_id) === USER.id;

// ---------- Carregamento do quadro ----------
async function carregarTudo() {
  const [c, t] = await Promise.all([chamar(API.colunas), chamar(API.tarefas)]);
  estado.colunas = c.dados;
  estado.tarefas = t.dados;
  renderQuadro();
}

function renderQuadro() {
  quadro.innerHTML = '';
  estado.colunas.forEach(col => {
    const el = document.createElement('section');
    el.className = 'coluna';
    el.draggable = !!USER.is_admin;
    el.dataset.colunaId = col.id;
    el.innerHTML = `
      <div class="coluna-topo">
        <h3>${esc(col.nome)}</h3>
        ${USER.is_admin ? `
		<span class="coluna-acoes">
			<button data-acao="renomear" title="Renomear">✎</button>
			<button data-acao="excluir" title="Excluir">🗑</button>
		</span>` : ''}
      </div>
      <div class="lista-tarefas" data-coluna-id="${col.id}"></div>
      <button class="btn-add-tarefa" data-acao="nova-tarefa">+ Adicionar tarefa</button>`;

    const lista = el.querySelector('.lista-tarefas');
    estado.tarefas
      .filter(t => Number(t.coluna_id) === Number(col.id))
      .forEach(t => lista.appendChild(criarCard(t)));

    if (USER.is_admin) {
	  el.querySelector('[data-acao="renomear"]').onclick = () => renomearColuna(col);
	  el.querySelector('[data-acao="excluir"]').onclick  = () => excluirColuna(col);
	}
    el.querySelector('[data-acao="nova-tarefa"]').onclick = () => novaTarefa(col.id);

    configurarDragColuna(el);
    configurarDropTarefa(lista, col.id);
    quadro.appendChild(el);
  });
}

function criarCard(t) {
  const editavel = podeEditarTarefa(t);
  const el = document.createElement('div');
  el.className = 'card';
  el.draggable = editavel;
  el.dataset.tarefaId = t.id;
  el.innerHTML = `
    <div class="card-titulo">${esc(t.titulo)}</div>
    <div class="card-meta">por ${esc(t.autor_nome)}${editavel ? '' : ' <span class="badge-sem-permissao">(somente leitura)</span>'}</div>`;
  el.onclick = () => abrirTarefa(t.id);
  if (editavel) configurarDragTarefa(el);
  return el;
}

// ---------- Colunas ----------
document.getElementById('btnNovaColuna').onclick = async () => {
  const nome = prompt('Nome da nova coluna:');
  if (!nome) return;
  try {
    await chamar(API.colunas, 'POST', { nome });
    await carregarTudo();
  } catch (e) { alert(e.message); }
};

async function renomearColuna(col) {
  const nome = prompt('Novo nome:', col.nome);
  if (!nome) return;
  await chamar(API.colunas, 'PUT', { acao: 'renomear', id: col.id, nome });
  await carregarTudo();
}

async function excluirColuna(col) {
  if (!confirm(`Excluir a coluna "${col.nome}" e todas as suas tarefas?`)) return;
  await chamar(`${API.colunas}?id=${col.id}`, 'DELETE');
  await carregarTudo();
}

// ---------- Tarefas ----------
async function novaTarefa(colunaId) {
  const titulo = prompt('Título da tarefa:');
  if (!titulo) return;
  await chamar(API.tarefas, 'POST', { titulo, coluna_id: colunaId });
  await carregarTudo();
}

async function abrirTarefa(id) {
  const t = estado.tarefas.find(x => Number(x.id) === Number(id));
  if (!t) return;
  tarefaAberta = t.id;
  const editavel = podeEditarTarefa(t);

  const anx = await chamar(`${API.anexos}?tarefa_id=${t.id}`);

  abrirModal(t.titulo, `
    <div class="campo"><label>Título</label>
      <input id="tTitulo" value="${esc(t.titulo)}" ${editavel ? '' : 'disabled'}></div>
    <div class="campo"><label>Descrição</label>
      <textarea id="tDesc" ${editavel ? '' : 'disabled'}>${esc(t.descricao)}</textarea></div>
    ${editavel ? `
    <div class="acoes">
      <button id="tAcesso">Liberar acesso</button>
      <button id="tExcluir" class="btn-perigo">Excluir tarefa</button>
      <button id="tSalvar" class="btn-primario">Salvar</button>
    </div>` : ''}

    <h3>Anexos da tarefa</h3>
    ${editavel ? `<div class="anexar"><input type="file" id="tArquivo"><button id="tEnviarAnexo">Enviar</button></div>` : ''}
    <div class="lista-anexos">${renderAnexos(anx.dados, editavel)}</div>

    <h3>Eventos</h3>
    ${podeCriarEvento(t) ? `
    <div class="novo-evento">
      <input id="evTitulo" placeholder="Título do evento">
      <textarea id="evDesc" placeholder="Descrição"></textarea>
      <button id="evNovo" class="btn-primario">+ Adicionar evento</button>
    </div>` : ''}
    <div id="listaEventos"></div>`);

  if (editavel) {
    document.getElementById('tSalvar').onclick = async () => {
      try {
        await chamar(API.tarefas, 'PUT', {
          acao: 'editar', id: t.id,
          titulo: document.getElementById('tTitulo').value,
          descricao: document.getElementById('tDesc').value,
        });
        fecharModal();
        await carregarTudo();
      } catch (e) { alert(e.message); }
    };
    document.getElementById('tExcluir').onclick = async () => {
      if (!confirm('Excluir esta tarefa, seus eventos e anexos?')) return;
      await chamar(`${API.tarefas}?id=${t.id}`, 'DELETE');
      fecharModal();
      await carregarTudo();
    };
    document.getElementById('tAcesso').onclick = () => gerenciarAcesso(t);
    document.getElementById('tEnviarAnexo').onclick = () =>
      enviarAnexo({ tarefa_id: t.id }, document.getElementById('tArquivo'));
  }

  if (podeCriarEvento(t)) {
    document.getElementById('evNovo').onclick = async () => {
      const titulo = document.getElementById('evTitulo').value.trim();
      const descricao = document.getElementById('evDesc').value;
      if (!titulo) return alert('Informe o título do evento.');
      try {
        await chamar(API.eventos, 'POST', { tarefa_id: t.id, titulo, descricao });
        await recarregarModal();
      } catch (e) { alert(e.message); }
    };
  }

  await carregarEventos(t);
}

async function recarregarModal() {
  if (tarefaAberta) await abrirTarefa(tarefaAberta);
}

// ---------- Eventos e anexos dos eventos ----------
async function carregarEventos(t) {
  const box = document.getElementById('listaEventos');
  if (!box) return;
  const r = await chamar(`${API.eventos}?tarefa_id=${t.id}`);

  if (!r.dados.length) {
    box.innerHTML = '<small>Nenhum evento cadastrado.</small>';
    return;
  }

  for (const ev of r.dados) {
    const podeEv = podeEditarEvento(ev, t);
    const anx = await chamar(`${API.anexos}?evento_id=${ev.id}`);

    const div = document.createElement('div');
    div.className = 'evento';
    div.innerHTML = `
      <div class="evento-topo">
        <span>${esc(ev.titulo)}</span>
        <small>${esc(ev.autor_nome)}</small>
      </div>
      <div class="evento-desc">${esc(ev.descricao)}</div>
      <div class="lista-anexos">${renderAnexos(anx.dados, podeEv)}</div>
      ${podeEv ? `
        <div class="anexar">
          <input type="file" id="arq-ev-${ev.id}">
          <button data-ev-anexar="${ev.id}">Anexar</button>
          <button data-ev-editar="${ev.id}">Editar</button>
          <button data-ev-excluir="${ev.id}" class="btn-perigo">Excluir</button>
        </div>` : ''}`;
    box.appendChild(div);

    if (podeEv) {
      div.querySelector(`[data-ev-anexar="${ev.id}"]`).onclick = () =>
        enviarAnexo({ evento_id: ev.id }, document.getElementById(`arq-ev-${ev.id}`));

      div.querySelector(`[data-ev-editar="${ev.id}"]`).onclick = async () => {
        const titulo = prompt('Título do evento:', ev.titulo);
        if (titulo === null) return;
        const descricao = prompt('Descrição:', ev.descricao ?? '') ?? ev.descricao;
        try {
          await chamar(API.eventos, 'PUT', { id: ev.id, titulo, descricao });
          await recarregarModal();
        } catch (e) { alert(e.message); }
      };

      div.querySelector(`[data-ev-excluir="${ev.id}"]`).onclick = async () => {
        if (!confirm('Excluir este evento e seus anexos?')) return;
        try {
          await chamar(`${API.eventos}?id=${ev.id}`, 'DELETE');
          await recarregarModal();
        } catch (e) { alert(e.message); }
      };
    }
  }
}

function renderAnexos(lista, podeExcluir) {
  if (!lista.length) return '<small>Nenhum anexo.</small>';
  return lista.map(a => `
    <div>
      <a href="${API.anexos}?download=${a.id}" target="_blank" rel="noopener">${esc(a.nome_original)}</a>
      <span>${formatarTamanho(a.tamanho)}
        ${podeExcluir ? `<button class="btn-perigo-mini" data-anexo-excluir="${a.id}" title="Excluir anexo">✕</button>` : ''}
      </span>
    </div>`).join('');
}

async function enviarAnexo(alvo, inputArquivo) {
  const arq = inputArquivo?.files[0];
  if (!arq) return alert('Selecione um arquivo.');
  if (arq.size > 50 * 1024 * 1024) return alert('Arquivo acima de 50 MB.');

  const fd = new FormData();
  fd.append('arquivo', arq);
  Object.entries(alvo).forEach(([k, v]) => fd.append(k, v));

  try {
    await chamar(API.anexos, 'POST', fd);
    await recarregarModal();
  } catch (e) { alert(e.message); }
}

// Exclusão de anexos (tarefa ou evento) via delegação
document.addEventListener('click', async e => {
  const botao = e.target.closest('[data-anexo-excluir]');
  if (!botao) return;
  if (!confirm('Excluir este anexo?')) return;
  try {
    await chamar(`${API.anexos}?id=${botao.dataset.anexoExcluir}`, 'DELETE');
    await recarregarModal();
  } catch (err) { alert(err.message); }
});

// ---------- Liberar acesso ----------
async function gerenciarAcesso(t) {
  const u = await chamar(API.usuarios);
  const marcados = new Set((t.acesso || []).map(Number));
  abrirModal('Liberar acesso', `
    <p>Usuários marcados poderão ver esta tarefa e criar eventos.</p>
    <div class="checks-acesso">
      ${u.dados.filter(x => Number(x.id) !== USER.id && Number(x.ativo) === 1).map(x => `
        <label><input type="checkbox" value="${x.id}" ${marcados.has(Number(x.id)) ? 'checked' : ''}>
          ${esc(x.nome)} (${esc(x.login)})</label>`).join('')}
    </div>
    <div class="acoes">
      <button id="acessoVoltar">Voltar</button>
      <button id="acessoSalvar" class="btn-primario">Salvar acesso</button>
    </div>`);

  document.getElementById('acessoVoltar').onclick = () => recarregarModal();
  document.getElementById('acessoSalvar').onclick = async () => {
    const ids = [...document.querySelectorAll('.checks-acesso input:checked')].map(i => Number(i.value));
    try {
      await chamar(API.tarefas, 'PUT', { acao: 'acesso', id: t.id, usuarios: ids });
      await carregarTudo();
      await recarregarModal();
    } catch (e) { alert(e.message); }
  };
}

// ---------- Tela de usuários ----------
document.getElementById('btnUsuarios')?.addEventListener('click', abrirUsuarios);

async function abrirUsuarios() {
  tarefaAberta = null;
  abrirModal('Usuários', `
    <div id="usuariosLista">Carregando...</div>
    <h3 id="usuarioFormTitulo">Novo usuário</h3>
    <form id="usuarioForm" class="form-usuario">
      <input type="hidden" id="uId">
      <div class="campo"><label>Login</label>
        <input id="uLogin" required maxlength="50"></div>
      <div class="campo"><label>Nome</label>
        <input id="uNome" required maxlength="120"></div>
      <div class="campo"><label id="uSenhaLabel">Senha (mínimo 6 caracteres)</label>
        <input id="uSenha" type="password" autocomplete="new-password"></div>
      <label class="check"><input type="checkbox" id="uAdmin"> Administrador</label>
      <label class="check"><input type="checkbox" id="uAtivo" checked> Ativo</label>
      <div class="acoes">
        <button type="button" id="uLimpar">Limpar</button>
        <button type="submit" class="btn-primario" id="uSalvar">Cadastrar</button>
      </div>
    </form>`);

  document.getElementById('uLimpar').onclick = limparFormUsuario;
  document.getElementById('usuarioForm').onsubmit = salvarUsuario;
  await listarUsuarios();
}

async function listarUsuarios() {
  const box = document.getElementById('usuariosLista');
  if (!box) return;
  const r = await chamar(API.usuarios);
  box.innerHTML = `
    <table class="tabela-usuarios">
      <thead>
        <tr><th>Nome</th><th>Login</th><th>Perfil</th><th>Situação</th><th></th></tr>
      </thead>
      <tbody>
        ${r.dados.map(x => `
          <tr>
            <td>${esc(x.nome)}</td>
            <td>${esc(x.login)}</td>
            <td>${Number(x.is_admin) === 1 ? 'Administrador' : 'Usuário'}</td>
            <td>${Number(x.ativo) === 1 ? 'Ativo' : '<span class="inativo">Inativo</span>'}</td>
            <td><button class="btn-sec-escuro" data-usuario-editar="${x.id}">Editar</button></td>
          </tr>`).join('')}
      </tbody>
    </table>`;

  box.querySelectorAll('[data-usuario-editar]').forEach(btn => {
    btn.onclick = () => {
      const x = r.dados.find(u => Number(u.id) === Number(btn.dataset.usuarioEditar));
      preencherFormUsuario(x);
    };
  });
}

function preencherFormUsuario(x) {
  document.getElementById('uId').value = x.id;
  document.getElementById('uLogin').value = x.login;
  document.getElementById('uLogin').disabled = true;
  document.getElementById('uNome').value = x.nome;
  document.getElementById('uSenha').value = '';
  document.getElementById('uSenhaLabel').textContent = 'Nova senha (deixe em branco para manter)';
  document.getElementById('uAdmin').checked = Number(x.is_admin) === 1;
  document.getElementById('uAtivo').checked = Number(x.ativo) === 1;
  document.getElementById('usuarioFormTitulo').textContent = 'Editar usuário';
  document.getElementById('uSalvar').textContent = 'Salvar alterações';
}

function limparFormUsuario() {
  document.getElementById('usuarioForm').reset();
  document.getElementById('uId').value = '';
  document.getElementById('uLogin').disabled = false;
  document.getElementById('uSenhaLabel').textContent = 'Senha (mínimo 6 caracteres)';
  document.getElementById('uAtivo').checked = true;
  document.getElementById('usuarioFormTitulo').textContent = 'Novo usuário';
  document.getElementById('uSalvar').textContent = 'Cadastrar';
}

async function salvarUsuario(e) {
  e.preventDefault();
  const id = document.getElementById('uId').value;
  const nome = document.getElementById('uNome').value.trim();
  const senha = document.getElementById('uSenha').value;
  const admin = document.getElementById('uAdmin').checked;
  const ativo = document.getElementById('uAtivo').checked;

  try {
    if (id) {
      await chamar(API.usuarios, 'PUT', { id: Number(id), nome, senha, is_admin: admin, ativo });
    } else {
      const login = document.getElementById('uLogin').value.trim();
      await chamar(API.usuarios, 'POST', { login, nome, senha, is_admin: admin, ativo });
    }
    limparFormUsuario();
    await listarUsuarios();
  } catch (err) {
    alert(err.message);
  }
}

// ---------- Drag and drop: colunas ----------
let dragColunaId = null;
function configurarDragColuna(el) {
  el.addEventListener('dragstart', e => {
    if (e.target.closest('.lista-tarefas') || e.target.closest('.card')) return;
    dragColunaId = Number(el.dataset.colunaId);
    el.classList.add('arrastando');
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', 'coluna:' + dragColunaId);
  });
  el.addEventListener('dragend', () => {
    el.classList.remove('arrastando');
    dragColunaId = null;
  });
  el.addEventListener('dragover', e => {
    if (dragColunaId) e.preventDefault();
  });
  el.addEventListener('drop', async e => {
    const dados = e.dataTransfer.getData('text/plain');
    if (!dados.startsWith('coluna:')) return;
    e.preventDefault();
    const origem = Number(dados.split(':')[1]);
    const alvo = Number(el.dataset.colunaId);
    dragColunaId = null;
    if (origem === alvo) return;

    const ids = estado.colunas.map(c => Number(c.id)).filter(id => id !== origem);
    ids.splice(ids.indexOf(alvo), 0, origem);
    await chamar(API.colunas, 'PUT', { acao: 'ordenar', ids });
    await carregarTudo();
  });
}

// ---------- Drag and drop: tarefas ----------
let dragTarefaId = null;
function configurarDragTarefa(el) {
  el.addEventListener('dragstart', e => {
    dragTarefaId = Number(el.dataset.tarefaId);
    el.classList.add('arrastando');
    e.dataTransfer.setData('text/plain', 'tarefa:' + dragTarefaId);
    e.stopPropagation();
  });
  el.addEventListener('dragend', () => {
    el.classList.remove('arrastando');
    dragTarefaId = null;
  });
}

function configurarDropTarefa(lista, colunaId) {
  lista.addEventListener('dragover', e => {
    if (!dragTarefaId) return;
    e.preventDefault();
    lista.classList.add('destaque');
  });
  lista.addEventListener('dragleave', () => lista.classList.remove('destaque'));
  lista.addEventListener('drop', async e => {
    const dados = e.dataTransfer.getData('text/plain');
    if (!dados.startsWith('tarefa:')) return;
    e.preventDefault();
    lista.classList.remove('destaque');
    const id = Number(dados.split(':')[1]);
    dragTarefaId = null;

    const cards = [...lista.querySelectorAll('.card')].map(c => Number(c.dataset.tarefaId));
    const posicao = calcularPosicao(lista, e.clientY);
    const novaOrdem = cards.filter(x => x !== id);
    novaOrdem.splice(posicao, 0, id);

    try {
      await chamar(API.tarefas, 'PUT', { acao: 'mover', id, coluna_id: colunaId, ids: novaOrdem });
      await carregarTudo();
    } catch (err) { alert(err.message); await carregarTudo(); }
  });
}

function calcularPosicao(lista, y) {
  const cards = [...lista.querySelectorAll('.card:not(.arrastando)')];
  for (let i = 0; i < cards.length; i++) {
    const r = cards[i].getBoundingClientRect();
    if (y < r.top + r.height / 2) return i;
  }
  return cards.length;
}

document.getElementById('btnNovaColuna').hidden = !USER.is_admin;

// ---------- Início ----------
carregarTudo().catch(e => alert(e.message));