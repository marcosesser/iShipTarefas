(() => {
  'use strict';

  const botao = document.getElementById('pwaInstallButton');
  let instalacaoPendente = null;

  function instaladoComoAplicativo() {
    return window.matchMedia('(display-mode: standalone)').matches
      || window.navigator.standalone === true;
  }

  function exibirAjudaInstalacao() {
    const ua = navigator.userAgent || '';
    const iOS = /iphone|ipad|ipod/i.test(ua);
    const SafariIOS =
      iOS && /safari/i.test(ua) && !/crios|fxios|edgios/i.test(ua);

    if (!window.isSecureContext) {
      alert(
        'A instalação exige uma conexão HTTPS. Abra o sistema pelo endereço seguro do servidor.'
      );
      return;
    }

    if (SafariIOS) {
      alert(
        'No iPhone ou iPad, abra o site no Safari, toque em Compartilhar ' +
        'e escolha “Adicionar à Tela de Início”.'
      );
      return;
    }

    alert(
      'A instalação automática não está disponível neste navegador agora. ' +
      'Abra o menu do navegador e procure “Instalar aplicativo” ou ' +
      '“Adicionar à tela inicial”. Confirme também que o manifesto e o ' +
      'service worker estão acessíveis por HTTPS.'
    );
  }

  if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
      const workerUrl = new URL('./sw.js', document.baseURI);

      navigator.serviceWorker.register(workerUrl.href).catch(erro => {
        console.error('Falha ao registrar o service worker:', erro);
      });
    });
  }

  window.addEventListener('beforeinstallprompt', evento => {
    evento.preventDefault();
    instalacaoPendente = evento;

    if (botao) {
      botao.textContent = 'Instalar aplicativo';
      botao.disabled = false;
    }
  });

  window.addEventListener('appinstalled', () => {
    instalacaoPendente = null;

    if (botao) {
      botao.textContent = 'Aplicativo instalado';
      botao.disabled = true;
    }
  });

  if (!botao) {
    return;
  }

  if (instaladoComoAplicativo()) {
    botao.textContent = 'Aplicativo instalado';
    botao.disabled = true;
  }

  botao.addEventListener('click', async () => {
    if (instaladoComoAplicativo()) {
      alert('O iShipTarefas já está aberto como aplicativo instalado.');
      return;
    }

    if (!window.isSecureContext) {
      exibirAjudaInstalacao();
      return;
    }

    if (!instalacaoPendente) {
      exibirAjudaInstalacao();
      return;
    }

    try {
      await instalacaoPendente.prompt();
      const escolha = await instalacaoPendente.userChoice;

      if (escolha && escolha.outcome === 'accepted') {
        botao.textContent = 'Instalação iniciada';
      }

      instalacaoPendente = null;
    } catch (erro) {
      console.error('Falha ao abrir o diálogo de instalação:', erro);
      exibirAjudaInstalacao();
    }
  });
})();