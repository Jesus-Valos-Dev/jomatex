(function () {
  'use strict';

  function init() {
    const config = window.drupalSettings && window.drupalSettings.jomatexChat;
    if (!config || !config.endpoint || document.getElementById('jm-chat')) return;
    let endpoint;
    try {
      endpoint = new URL(config.endpoint, window.location.origin);
      if (!['http:', 'https:'].includes(endpoint.protocol)) return;
    } catch (_) { return; }

    const make = (tag, className, text) => {
      const item = document.createElement(tag);
      if (className) item.className = className;
      if (text) item.textContent = text;
      return item;
    };
    const root = make('div', 'jm-chat');
    root.id = 'jm-chat';
    const launcher = make('button', 'jm-chat__launcher', '¿Te ayudamos?');
    launcher.type = 'button';
    launcher.setAttribute('aria-expanded', 'false');
    launcher.setAttribute('aria-controls', 'jm-chat-panel');
    const panel = make('section', 'jm-chat__panel');
    panel.id = 'jm-chat-panel';
    panel.hidden = true;
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-modal', 'false');
    panel.setAttribute('aria-labelledby', 'jm-chat-title');
    const head = make('div', 'jm-chat__head');
    const title = make('h2', '', 'Asistente JOMATEX');
    title.id = 'jm-chat-title';
    const close = make('button', 'jm-chat__close', '×');
    close.type = 'button';
    close.setAttribute('aria-label', 'Cerrar chat');
    head.append(title, close);
    const note = make('p', 'jm-chat__note', 'Productos, compras y cotizaciones');
    const log = make('div', 'jm-chat__log');
    log.setAttribute('role', 'log');
    log.setAttribute('aria-live', 'polite');
    log.setAttribute('aria-label', 'Conversación con el asistente');
    log.tabIndex = 0;
    const shortcuts = make('div', 'jm-chat__shortcuts');
    const form = make('form', 'jm-chat__form');
    const label = make('label', 'jm-chat__label', 'Tu consulta');
    label.htmlFor = 'jm-chat-message';
    const row = make('div', 'jm-chat__row');
    const input = make('input', 'jm-chat__input');
    input.id = 'jm-chat-message';
    input.type = 'text';
    input.name = 'message';
    input.maxLength = Math.min(Number(config.maxLength) || 500, 500);
    input.placeholder = 'Ej.: ¿Cuánto cuesta el chal?';
    input.autocomplete = 'off';
    input.required = true;
    const send = make('button', 'jm-chat__send', 'Enviar');
    send.type = 'submit';
    const status = make('p', 'jm-chat__status');
    status.setAttribute('role', 'status');
    row.append(input, send);
    form.append(label, row, status);
    const privacy = make('p', 'jm-chat__privacy', 'No escribas contraseñas, datos de tarjeta ni datos personales.');
    panel.append(head, note, log, shortcuts, form, privacy);
    root.append(panel, launcher);
    document.body.append(root);
    let busy = false;

    function message(text, user) {
      const bubble = make('div', 'jm-chat__message' + (user ? ' jm-chat__message--user' : ''));
      bubble.append(make('span', 'jm-chat__speaker', user ? 'Tú' : 'JOMATEX'));
      bubble.append(make('p', '', text));
      log.append(bubble);
      log.scrollTop = log.scrollHeight;
      return bubble;
    }

    // Los enlaces solo pueden llevar al propio portal. Nunca se inserta HTML recibido.
    function links(bubble, items) {
      if (!Array.isArray(items)) return;
      items.slice(0, 5).forEach(item => {
        if (!item || typeof item.url !== 'string' || typeof item.title !== 'string') return;
        try {
          const target = new URL(item.url, window.location.origin);
          if (target.origin !== window.location.origin || !['http:', 'https:'].includes(target.protocol)) return;
          const a = make('a', 'jm-chat__link', item.title.slice(0, 180));
          a.href = target.href;
          bubble.append(a);
        } catch (_) { /* Ignora una URL mal formada. */ }
      });
      log.scrollTop = log.scrollHeight;
    }

    async function submit(text) {
      const clean = text.trim();
      if (busy || !clean || clean.length > input.maxLength) return;
      busy = true;
      input.value = '';
      send.disabled = true;
      shortcuts.querySelectorAll('button').forEach(b => { b.disabled = true; });
      status.textContent = 'Consultando…';
      message(clean, true);
      const controller = new AbortController();
      const timer = window.setTimeout(() => controller.abort(), 15000);
      try {
        // Formato simple para el webhook: evita una solicitud CORS preflight.
        const response = await fetch(endpoint.href, {
          method: 'POST',
          credentials: 'omit',
          body: new URLSearchParams({ message: clean }),
          signal: controller.signal,
        });
        if (!response.ok) throw new Error('http');
        const data = await response.json();
        if (!data || typeof data.output !== 'string' || !data.output.trim()) throw new Error('format');
        const bubble = message(data.output.slice(0, 8000), false);
        links(bubble, data.links);
      } catch (_) {
        const bubble = message('No pude conectar con el asistente. Inténtalo otra vez en unos momentos o visita Contacto.', false);
        links(bubble, [{ title: 'Ir a Contacto', url: '/contacto' }]);
      } finally {
        window.clearTimeout(timer);
        busy = false;
        send.disabled = false;
        shortcuts.querySelectorAll('button').forEach(b => { b.disabled = false; });
        status.textContent = '';
        if (!panel.hidden && document.activeElement === send) input.focus();
      }
    }

    ['Ver productos', 'Cómo comprar', 'Contacto'].forEach(text => {
      const button = make('button', 'jm-chat__shortcut', text);
      button.type = 'button';
      button.addEventListener('click', () => submit(text));
      shortcuts.append(button);
    });
    function toggle(open) {
      panel.hidden = !open;
      launcher.setAttribute('aria-expanded', String(open));
      if (open) input.focus();
      else launcher.focus();
    }
    launcher.addEventListener('click', () => toggle(panel.hidden));
    close.addEventListener('click', () => toggle(false));
    panel.addEventListener('keydown', event => {
      if (event.key === 'Escape') { event.preventDefault(); toggle(false); }
    });
    form.addEventListener('submit', event => { event.preventDefault(); submit(input.value); });
    message('Hola, soy el asistente JOMATEX. Puedo ayudarte a encontrar productos, consultar precios y solicitar una cotización. ¿Qué buscas hoy?', false);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
  else init();
})();
