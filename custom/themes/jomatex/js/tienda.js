(function (Drupal, once) {
  'use strict';
  const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const scrollToIndex = (track, index) => track.scrollTo({ left: track.clientWidth * index, behavior: reduced() ? 'instant' : 'smooth' });
  const safeUrl = (value) => {
    try { const url = new URL(value, location.origin); return url.origin === location.origin && /^https?:$/.test(url.protocol) ? url.href : ''; } catch (_) { return ''; }
  };
  const element = (tag, text, className) => { const n = document.createElement(tag); if (text !== undefined) n.textContent = text; if (className) n.className = className; return n; };

  Drupal.behaviors.jomatexCommercial = {
    attach(context) {
      once('jm-menu', '.jm-menu-toggle', context).forEach(button => {
        const nav = document.getElementById(button.getAttribute('aria-controls'));
        if (!nav) return;
        const set = open => { button.setAttribute('aria-expanded', String(open)); nav.classList.toggle('is-open', open); };
        button.addEventListener('click', () => set(button.getAttribute('aria-expanded') !== 'true'));
        nav.addEventListener('keydown', event => { if (event.key === 'Escape') { set(false); button.focus(); } });
        document.addEventListener('click', event => { if (!nav.contains(event.target) && !button.contains(event.target)) set(false); });
      });
      once('jm-campaign', '[data-jm-campaign]', context).forEach(root => {
        const track = root.querySelector('[data-jm-campaign-track]');
        const controls = root.querySelector('[data-jm-campaign-controls]');
        const slides = Array.from(track.children); let index = 0;
        controls.hidden = false;
        const go = n => scrollToIndex(track, Math.max(0, Math.min(slides.length - 1, n)));
        controls.querySelector('[data-jm-slide-prev]').addEventListener('click', () => go(index - 1));
        controls.querySelector('[data-jm-slide-next]').addEventListener('click', () => go(index + 1));
        controls.querySelectorAll('[data-jm-slide]').forEach(b => b.addEventListener('click', () => go(Number(b.dataset.jmSlide))));
        track.addEventListener('scroll', () => {
          index = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
          controls.querySelectorAll('[data-jm-slide]').forEach(b => b.setAttribute('aria-pressed', String(Number(b.dataset.jmSlide) === index)));
          controls.querySelector('[data-jm-slide-prev]').disabled = index === 0;
          controls.querySelector('[data-jm-slide-next]').disabled = index === slides.length - 1;
        }, { passive: true });
        controls.querySelector('[data-jm-slide-prev]').disabled = true;
        track.addEventListener('keydown', e => { if (e.target !== track) return; if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); go(index + (e.key === 'ArrowRight' ? 1 : -1)); } });
      });
      once('jm-rail', '[data-jm-rail]', context).forEach(track => {
        const controls = document.querySelector('[data-jm-controls="' + track.id + '"]');
        if (!controls) return;
        const update = () => {
          controls.hidden = track.scrollWidth <= track.clientWidth + 2;
          controls.querySelector('[data-step="-1"]').disabled = track.scrollLeft <= 2;
          controls.querySelector('[data-step="1"]').disabled = track.scrollLeft + track.clientWidth >= track.scrollWidth - 2;
        };
        controls.querySelectorAll('button').forEach(b => b.addEventListener('click', () => track.scrollBy({ left: Number(b.dataset.step) * track.clientWidth * .8, behavior: reduced() ? 'instant' : 'smooth' })));
        track.addEventListener('scroll', update, { passive: true });
        new ResizeObserver(update).observe(track); update();
      });
      once('jm-gallery', '[data-jm-gallery]', context).forEach(root => {
        const track = root.querySelector('[data-jm-gallery-track]');
        const buttons = root.querySelector('[data-jm-gallery-thumbs]');
        if (!buttons.children.length) return;
        buttons.hidden = false;
        buttons.querySelectorAll('button').forEach(b => b.addEventListener('click', () => scrollToIndex(track, Number(b.dataset.jmImage))));
        track.addEventListener('scroll', () => {
          const current = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
          buttons.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(Number(b.dataset.jmImage) === current)));
        }, { passive: true });
      });
      // Commerce conserva el cambio AJAX de color/precio. Solo acompaña la galeria.
      once('jm-color-gallery', '.jm-product-detail__info select, .jm-product-detail__info input[type="radio"]', context).forEach(input => {
        if (input.type === 'radio') {
          const label = document.querySelector('label[for="' + CSS.escape(input.id) + '"]');
          if (label) {
            const color = label.textContent.trim().normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
            const palette = { natural: '#c7b596', marron: '#79614e', gris: '#8d918d', terracota: '#ac7056', azul: '#536a77' };
            if (palette[color]) { label.classList.add('jm-color-label'); label.style.setProperty('--jm-swatch', palette[color]); }
          }
        }
        const update = () => {
          const label = input.tagName === 'SELECT' ? input.selectedOptions[0]?.textContent : document.querySelector('label[for="' + CSS.escape(input.id) + '"]')?.textContent;
          if (!label || (input.type === 'radio' && !input.checked)) return;
          const normalized = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
          const match = Array.from(document.querySelectorAll('[data-image-label]')).find(b => normalized(b.dataset.imageLabel).endsWith('— ' + normalized(label)));
          if (match) match.click();
        };
        input.addEventListener('change', update);
      });
      once('jm-cart', '#jm-cart-drawer', context).forEach(dialog => {
        let loading = false;
        const content = dialog.querySelector('[data-jm-cart-content]');
        const badge = document.querySelector('[data-jm-cart-count]');
        const launch = document.querySelector('[data-jm-cart-open]');
        const render = data => {
          if (!data || !Number.isFinite(data.count) || !Array.isArray(data.carts)) throw new Error('format');
          badge.textContent = String(data.count);
          launch.setAttribute('aria-label', 'Ver carrito: ' + data.count + ' unidades');
          content.replaceChildren();
          if (!data.carts.length) content.append(element('p', 'Tu carrito está esperando tu próxima pieza.'));
          data.carts.forEach(cart => {
            cart.items.forEach(item => {
              const row = element('div', undefined, 'jm-mini-item');
              const imageUrl = safeUrl(item.image); const itemUrl = safeUrl(item.url);
              if (imageUrl) { const img = element('img'); img.src = imageUrl; img.alt = ''; img.width = 64; img.height = 72; row.append(img); }
              const text = element('div');
              const title = element(itemUrl ? 'a' : 'strong', item.title); if (itemUrl) title.href = itemUrl;
              text.append(title, element('p', item.quantity + ' × unidad · ' + item.total));
              row.append(text); content.append(row);
            });
            content.append(element('p', 'Total actual: ' + cart.total, 'jm-mini-total'));
          });
        };
        async function refresh() {
          if (loading) return; loading = true;
          const controller = new AbortController(); const timer = setTimeout(() => controller.abort(), 8000);
          try {
            const url = safeUrl(dialog.dataset.summaryUrl);
            if (!url) throw new Error('url');
            const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', signal: controller.signal, headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('http'); render(await response.json());
          } catch (_) {
            badge.textContent = '·';
            content.replaceChildren(element('p', 'Abre el carrito para consultar tu selección y su total.'));
          } finally { clearTimeout(timer); loading = false; }
        }
        launch.addEventListener('click', event => {
          if (typeof dialog.showModal !== 'function') return;
          event.preventDefault(); dialog.showModal(); refresh();
        });
        dialog.querySelector('[data-jm-cart-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', e => { if (e.target === dialog) { const r = dialog.getBoundingClientRect(); if (e.clientX < r.left || e.clientY < r.top || e.clientX > r.right || e.clientY > r.bottom) dialog.close(); } });
        dialog.addEventListener('close', () => launch.focus());
        window.addEventListener('pageshow', refresh);
        // Actualiza tras formularios de anadir AJAX sin interceptar ni recrear la compra.
        if (window.jQuery) window.jQuery(document).on('ajaxComplete.jmCart', refresh);
        refresh();
      });
    }
  };
})(Drupal, once);
