((Drupal, once) => {
  Drupal.behaviors.vintage91 = {
    attach(context) {
      once('v91-filter', '[data-v91-filter]', context).forEach((group) => {
        const buttons = [...group.querySelectorAll('[data-filter]')];
        const items = [...group.querySelectorAll('[data-category]')];
        const activate = (key) => {
          buttons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.filter === key)));
          items.forEach((item) => { item.hidden = key !== 'all' && item.dataset.category !== key; });
        };
        buttons.forEach((button) => button.addEventListener('click', () => activate(button.dataset.filter)));
        if (buttons.length) activate(buttons[0].dataset.filter);
      });
      once('v91-drawer', '.v91-drawer', context).forEach((dialog) => {
        const frame = dialog.querySelector('iframe');
        const link = document.querySelector('[data-v91-cart]');
        if (!link || !dialog.showModal || window.self !== window.top) return;
        link.addEventListener('click', (event) => {
          if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
          event.preventDefault();
          frame.src = link.href;
          dialog.showModal();
        });
        frame.addEventListener('load', () => {
          const target = frame.contentWindow.location;
          if (target.href === 'about:blank') return;
          if (target.pathname !== new URL(link.href).pathname) {
            window.location.assign(target.href);
            return;
          }
          const doc = frame.contentDocument;
          doc.body.classList.add('v91-in-drawer');
          doc.querySelectorAll('main a[href]').forEach((item) => { item.target = '_top'; });
        });
        dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
      });
    }
  };
})(Drupal, once);


((Drupal, once) => {
  Drupal.behaviors.vintage91Detail = {
    attach(context) {
      once('v91-detail', '.v91-detail', context).forEach((dialog) => {
        const frame = dialog.querySelector('iframe');
        if (!dialog.showModal || window.self !== window.top) return;
        frame.addEventListener('load', () => {
          const target = frame.contentWindow.location;
          if (target.href === 'about:blank') return;
          if (target.pathname !== dialog.dataset.path) {
            window.location.assign(target.href);
            return;
          }
          frame.contentDocument.body.classList.add('v91-in-drawer');
        });
        document.querySelectorAll('[data-v91-detail]').forEach((link) => {
          link.addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            dialog.dataset.path = new URL(link.href).pathname;
            frame.src = link.href;
            dialog.showModal();
          });
        });
        dialog.addEventListener('click', (event) => { if (event.target === dialog) dialog.close(); });
      });
      once('v91-price', '.v91-dish, .v91-booking', context).forEach((form) => {
        const money = new Intl.NumberFormat('es-PE', { style: 'currency', currency: 'PEN' });
        const prices = JSON.parse(form.dataset.prices || '{}');
        const update = () => {
          const variant = form.querySelector('[name="variation"]:checked');
          const quantity = form.querySelector('[name="quantity"], [name="people"]');
          const unit = Number(variant ? prices[variant.value] : form.dataset.unitPrice);
          if (!Number.isFinite(unit) || !quantity) return;
          const total = money.format(unit * Math.max(1, Number(quantity.value) || 1));
          const output = form.querySelector('.v91-form-total');
          if (output) output.textContent = unit ? total : 'Entrada libre';
          else {
            const submit = form.querySelector('input[type="submit"]');
            if (submit) submit.value = 'Agregar · ' + total;
          }
        };
        form.addEventListener('input', update);
        update();
      });
    }
  };
})(Drupal, once);

((Drupal, once) => {
  Drupal.behaviors.vintage91CartCount = {
    attach(context) {
      once('v91-cart-count', '[data-v91-cart-count]', context).forEach((label) => {
        if (window.self !== window.top) return;
        const refresh = () => fetch(label.dataset.v91CartCount, { credentials: 'same-origin' })
          .then((response) => response.ok ? response.json() : null)
          .then((data) => { if (data) label.textContent = '· ' + data.quantity; })
          .catch(() => {});
        refresh();
        document.addEventListener('v91-cart-changed', refresh);
        document.querySelector('.v91-drawer iframe')?.addEventListener('load', refresh);
      });
    }
  };
})(Drupal, once);

((Drupal, once) => {
  Drupal.behaviors.vintage91Quantity = {
    attach(context) {
      once('v91-quantity', 'form[id^="views-form-commerce-cart-form"] input[type="number"]', context).forEach((input) => {
        const makeButton = (direction, text, label) => {
          const button = document.createElement('button');
          button.type = 'button';
          button.className = 'v91-outline';
          button.textContent = text;
          button.setAttribute('aria-label', label);
          button.addEventListener('click', () => {
            input.value = String(Math.max(Number(input.min || 0), Number(input.value || 0) + direction));
            input.dispatchEvent(new Event('change', { bubbles: true }));
          });
          return button;
        };
        const controls = document.createElement('div');
        controls.className = 'v91-quantity';
        input.before(controls);
        controls.append(makeButton(-1, '−', 'Reducir cantidad'), input, makeButton(1, '+', 'Aumentar cantidad'));
      });
    }
  };
})(Drupal, once);

((Drupal, once) => {
  Drupal.behaviors.vintage91QuickAdd = {
    attach(context) {
      once('v91-quick-add', '[data-v91-quick-add]', context).forEach((link) => {
        link.addEventListener('click', async (event) => {
          if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
          event.preventDefault();
          if (link.getAttribute('aria-busy') === 'true') return;
          link.setAttribute('aria-busy', 'true');
          try {
            const response = await fetch(link.href, { credentials: 'same-origin' });
            if (!response.ok) throw new Error('No se pudo cargar el producto.');
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const source = doc.querySelector('form.v91-dish');
            if (!source?.querySelector('input[name="variation"][value="' + link.dataset.v91QuickAdd + '"]')) {
              throw new Error('Presentación no disponible.');
            }
            const form = document.createElement('form');
            form.hidden = true;
            form.method = 'post';
            form.action = new URL(source.getAttribute('action') || link.href, response.url);
            if (new URL(form.action).origin !== location.origin) throw new Error('Destino inválido.');
            const fields = new FormData(source);
            fields.set('variation', link.dataset.v91QuickAdd);
            fields.set('quantity', '1');
            fields.set('note', '');
            for (const [name, value] of fields) {
              const input = document.createElement('input');
              input.type = 'hidden';
              input.name = name;
              input.value = value;
              form.append(input);
            }
            document.body.append(form);
            form.submit();
          }
          catch {
            location.assign(link.href);
          }
        });
      });
    }
  };
})(Drupal, once);

((Drupal, once) => {
  Drupal.behaviors.vintage91Chat = {
    attach(context) {
      once('v91-chat', '.v91-chat', context).forEach((widget) => {
        if (window.self !== window.top) return;
        const panel = widget.querySelector('.v91-chat-panel');
        const toggle = widget.querySelector('.v91-chat-toggle');
        const close = widget.querySelector('.v91-chat-close');
        const log = widget.querySelector('.v91-chat-log');
        const form = widget.querySelector('form');
        const input = form.querySelector('input');
        const actions = {
          story: ['#historia', 'Nuestra casa'], menu: ['#carta', 'Ver la carta'], delivery: ['#delivery', 'Ver delivery'],
          events: ['#eventos', 'Ver eventos'], reservations: ['#reservas', 'Reservar mesa'],
          venues: ['#sedes', 'Ver sedes'], cart: [widget.dataset.cartUrl, 'Ver mi pedido'],
        };
        let busy = false;
        let previous = '';

        function setOpen(open) {
          panel.hidden = !open;
          toggle.setAttribute('aria-expanded', String(open));
          (open ? input : toggle).focus();
        }
        function append(message, customer, requestedActions = []) {
          const line = document.createElement('p');
          line.className = 'v91-chat-message' + (customer ? ' is-customer' : '');
          line.textContent = message;
            if (!customer && requestedActions.includes('reservations')) {
              const whatsapp = document.createElement('a');
              whatsapp.href = 'https://wa.me/51935633966?text=' + encodeURIComponent('Hola, quisiera consultar por una reserva en Vintage 91.');
              whatsapp.textContent = 'Consultar reserva por WhatsApp';
              whatsapp.target = '_blank';
              whatsapp.rel = 'noopener noreferrer';
              line.append(whatsapp);
            }
          for (const action of new Set(requestedActions)) {
            if (!Object.hasOwn(actions, action)) continue;
            const [path, label] = actions[action];
            const link = document.createElement('a');
            link.href = path.startsWith('#') ? widget.dataset.homeUrl + path : path;
            link.textContent = label;
            link.addEventListener('click', () => setOpen(false));
            line.append(link);
          }
          log.append(line);
          log.scrollTop = log.scrollHeight;
        }
        async function send(message) {
          if (!message || busy) return;
          busy = true;
          input.value = '';
          append(message, true);
          try {
            const response = await fetch(widget.dataset.chatUrl, {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ message, previous }),
            });
            const result = await response.json();
            const links = result.actions?.length ? result.actions : result.action ? [result.action] : [];
            append(result.answer || result.error || 'No pude responder. Intenta de nuevo.', false, links);
            if (result.answer && !/^¿?\s*(?:y\s+|(?:a qu[eé] hora|cu[aá]nto cuesta|d[oó]nde queda|cu[aá]ntos cupos quedan)\s*\??\s*$)/i.test(message)) {
              previous = message;
            }
            if (result.cart_changed) document.dispatchEvent(new Event('v91-cart-changed'));
          }
          catch {
            append('El chat no está disponible. Puedes seguir usando la carta y las reservas.', false);
          }
          finally {
            busy = false;
          }
        }
        widget.hidden = false;
        toggle.addEventListener('click', () => setOpen(panel.hidden));
        close.addEventListener('click', () => setOpen(false));
        panel.addEventListener('keydown', (event) => { if (event.key === 'Escape') setOpen(false); });
        form.addEventListener('submit', (event) => {
          event.preventDefault();
          send(input.value.trim());
        });
        widget.querySelectorAll('[data-v91-topic]').forEach((button) => {
          button.addEventListener('click', () => send(button.dataset.v91Topic));
        });
      });
    }
  };
})(Drupal, once);
