(function () {
  const SHOW_PATH =
    'M12 5c-5.05 0-9.09 3.11-10.7 7.5C2.91 16.89 6.95 20 12 20s9.09-3.11 10.7-7.5C21.09 8.11 17.05 5 12 5zm0 12.5A5 5 0 1 1 12 7.5a5 5 0 0 1 0 10zm0-8a3 3 0 1 0 0 6 3 3 0 0 0 0-6z';
  const HIDE_PATH =
    'M3.28 2.22 2.22 3.28l3.1 3.1C3.58 8.04 2.5 10.1 2 12.5 3.61 16.89 7.65 20 12.7 20c1.82 0 3.52-.4 5.05-1.1l3 3 1.06-1.06L3.28 2.22zM12.7 18c-3.72 0-6.84-2.2-8.2-5.5.5-1.2 1.28-2.3 2.26-3.2l1.62 1.62A4.98 4.98 0 0 0 7.7 13a5 5 0 0 0 6.76 4.66l1.5 1.5c-1 .5-2.1.84-3.26.84zm8.2-5.5c-.35.84-.84 1.62-1.42 2.3l-1.5-1.5c.3-.56.47-1.17.47-1.8a5 5 0 0 0-6.4-4.8L10.3 5.3A8.9 8.9 0 0 1 12.7 5c5.05 0 9.09 3.11 10.7 7.5-.14.36-.32.72-.5 1z';

  let seq = 0;

  function isPinField(input) {
    const name = String(input.getAttribute('name') || '').toLowerCase();
    if (name === 'pin' || name === 'pin2' || name === 'pin_confirm' || /(^|_)pin(_|$)/.test(name)) {
      return true;
    }
    return input.getAttribute('inputmode') === 'numeric';
  }

  function ensureId(input) {
    if (input.id) {
      return input.id;
    }
    seq += 1;
    let id = 'dg-password-field-' + seq;
    while (document.getElementById(id)) {
      seq += 1;
      id = 'dg-password-field-' + seq;
    }
    input.id = id;
    return id;
  }

  function iconSvg(kind, hidden) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('class', 'dg-password-field__icon dg-password-field__icon--' + kind);
    svg.setAttribute('width', '20');
    svg.setAttribute('height', '20');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    if (hidden) {
      svg.setAttribute('hidden', '');
    }
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('fill', 'currentColor');
    path.setAttribute('d', kind === 'show' ? SHOW_PATH : HIDE_PATH);
    svg.appendChild(path);
    return svg;
  }

  function passwordLabel(show) {
    const texts = window.dgUiText || {};
    if (show) {
      return texts.passwordHide || 'Passwort verbergen';
    }
    return texts.passwordShow || 'Passwort anzeigen';
  }

  function createToggle(id) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'dg-password-field__toggle';
    button.setAttribute('data-password-toggle', '');
    button.setAttribute('aria-controls', id);
    button.setAttribute('aria-pressed', 'false');
    button.setAttribute('aria-label', passwordLabel(false));
    button.setAttribute('title', passwordLabel(false));
    button.appendChild(iconSvg('show', false));
    button.appendChild(iconSvg('hide', true));
    return button;
  }

  function enhanceInput(input) {
    if (!(input instanceof HTMLInputElement) || isPinField(input)) {
      return;
    }
    if (input.type !== 'password' && input.getAttribute('data-password-reveal') !== '1') {
      return;
    }

    let wrap = input.parentElement;
    if (!wrap || !wrap.classList.contains('dg-password-field')) {
      wrap = document.createElement('div');
      wrap.className = 'dg-password-field';
      input.parentNode.insertBefore(wrap, input);
      wrap.appendChild(input);
    }

    input.setAttribute('data-password-reveal', '1');
    const id = ensureId(input);
    let toggle = wrap.querySelector('[data-password-toggle]');
    if (!toggle) {
      wrap.appendChild(createToggle(id));
      return;
    }
    toggle.setAttribute('aria-controls', id);
  }

  function enhanceAll(root) {
    const scope = root && root.querySelectorAll ? root : document;
    scope.querySelectorAll('input[type="password"], input[data-password-reveal="1"]').forEach(enhanceInput);
  }

  function fieldForToggle(toggle) {
    const wrap = toggle.closest('.dg-password-field');
    if (wrap) {
      const nested = wrap.querySelector('input');
      if (nested) {
        return nested;
      }
    }
    const inputId = toggle.getAttribute('aria-controls');
    return inputId ? document.getElementById(inputId) : null;
  }

  function setVisible(input, toggle, show) {
    input.type = show ? 'text' : 'password';
    toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
    const label = passwordLabel(show);
    toggle.setAttribute('aria-label', label);
    toggle.setAttribute('title', label);

    const showIcon = toggle.querySelector('.dg-password-field__icon--show');
    const hideIcon = toggle.querySelector('.dg-password-field__icon--hide');
    if (showIcon) {
      showIcon.hidden = show;
    }
    if (hideIcon) {
      hideIcon.hidden = !show;
    }
  }

  document.addEventListener('click', function (event) {
    const toggle = event.target.closest('[data-password-toggle]');
    if (!toggle) {
      return;
    }
    event.preventDefault();
    const input = fieldForToggle(toggle);
    if (!input) {
      return;
    }
    setVisible(input, toggle, input.type === 'password');
  });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      enhanceAll(document);
    });
  } else {
    enhanceAll(document);
  }
})();
