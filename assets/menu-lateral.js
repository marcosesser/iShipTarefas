(() => {
  'use strict';

  const menu = document.getElementById('menuLateral');
  const botaoAbrir = document.getElementById('btnAbrirMenu');
  const botaoFechar = document.getElementById('btnFecharMenu');
  const overlay = document.getElementById('sidebarOverlay');

  if (!menu || !botaoAbrir || !botaoFechar || !overlay) {
    return;
  }

  function abrirMenu() {
    menu.classList.add('aberto');
    overlay.hidden = false;
    botaoAbrir.setAttribute('aria-expanded', 'true');
    botaoFechar.focus();
  }

  function fecharMenu(devolverFoco = true) {
    menu.classList.remove('aberto');
    overlay.hidden = true;
    botaoAbrir.setAttribute('aria-expanded', 'false');

    if (devolverFoco) {
      botaoAbrir.focus();
    }
  }

  botaoAbrir.addEventListener('click', abrirMenu);
  botaoFechar.addEventListener('click', () => fecharMenu());
  overlay.addEventListener('click', () => fecharMenu());

  document.addEventListener('keydown', evento => {
    if (evento.key === 'Escape' && menu.classList.contains('aberto')) {
      fecharMenu();
    }
  });

  menu.querySelectorAll('a').forEach(link => {
    link.addEventListener('click', () => {
      if (window.matchMedia('(max-width: 760px)').matches) {
        fecharMenu(false);
      }
    });
  });
})();