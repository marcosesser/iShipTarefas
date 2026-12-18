'use strict';

const NOME_CACHE = 'ishiptarefas-estaticos-v6';
const ARQUIVOS_ESTATICOS = [
  './manifest.webmanifest',
  './assets/style.css',
  './assets/app.js',
  './assets/obrigacoes.js',
  './assets/menu-lateral.js',
  './assets/pwa.js',
  './assets/icon-192.svg',
  './assets/icon-512.svg',
  './offline.html'
];

self.addEventListener('install', evento => {
  evento.waitUntil(
    caches.open(NOME_CACHE)
      .then(cache => cache.addAll(ARQUIVOS_ESTATICOS))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', evento => {
  evento.waitUntil(
    caches.keys()
      .then(chaves => Promise.all(
        chaves
          .filter(chave =>
            chave.startsWith('ishiptarefas-estaticos-') &&
            chave !== NOME_CACHE
          )
          .map(chave => caches.delete(chave))
      ))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', evento => {
  const requisicao = evento.request;
  const url = new URL(requisicao.url);

  if (requisicao.method !== 'GET' || url.origin !== self.location.origin) {
    return;
  }

  // Nunca armazenar páginas autenticadas nem respostas da API.
  if (url.pathname.includes('/api/') || url.pathname.endsWith('.php')) {
    return;
  }

  if (requisicao.mode === 'navigate') {
    evento.respondWith(
      fetch(requisicao).catch(() => new Response(
        '<!doctype html><html lang="pt-BR"><meta charset="utf-8">' +
        '<meta name="viewport" content="width=device-width,initial-scale=1">' +
        '<title>Sem conexão</title><body><h1>Sem conexão</h1>' +
        '<p>Conecte-se à internet e tente novamente.</p></body></html>',
        {
          status: 503,
          headers: { 'Content-Type': 'text/html; charset=utf-8' }
        }
      ))
    );
    return;
  }

  const base = new URL(self.registration.scope);
  const caminho = `./${url.pathname.slice(base.pathname.length)}`;

  if (!ARQUIVOS_ESTATICOS.includes(caminho)) {
    return;
  }

  // Network-first: sempre busca a versão nova; usa o cache só se estiver offline.
  evento.respondWith(
    fetch(requisicao)
      .then(resposta => {
        if (resposta.ok) {
          const copia = resposta.clone();
          caches.open(NOME_CACHE).then(cache => cache.put(caminho, copia));
        }
        return resposta;
      })
      .catch(() => caches.match(caminho))
  );
});