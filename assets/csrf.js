(() => {
  'use strict';

  const token = window.CSRF_TOKEN || '';
  if (!token) return;

  const METODOS_COM_TOKEN = new Set(['POST', 'PUT', 'PATCH', 'DELETE']);
  const fetchOriginal = window.fetch.bind(window);

  window.fetch = (entrada, init) => {
    const opcoes = init ? { ...init } : {};
    const metodo = String(
      opcoes.method
        || (entrada && typeof entrada === 'object' ? entrada.method : '')
        || 'GET'
    ).toUpperCase();

    if (METODOS_COM_TOKEN.has(metodo)) {
      const headers = new Headers(
        opcoes.headers
          || (entrada && typeof entrada === 'object' ? entrada.headers : undefined)
      );

      if (!headers.has('X-CSRF-Token')) {
        headers.set('X-CSRF-Token', token);
      }

      opcoes.headers = headers;
    }

    return fetchOriginal(entrada, opcoes);
  };
})();