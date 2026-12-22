(function () {
  'use strict';

  var cfg = window.dgKichel;
  if (!cfg || !cfg.apiUrl || !cfg.csrf) {
    return;
  }

  var CHAT_VERSION = String(cfg.chatVersion || '4');
  var i18n = cfg.i18n && typeof cfg.i18n === 'object' ? cfg.i18n : {};

  function t(key, fallback) {
    var value = i18n[key];
    return typeof value === 'string' && value !== '' ? value : fallback;
  }
  var STORAGE_MESSAGES = 'dgKichelMessagesV' + CHAT_VERSION;
  var STORAGE_OPEN = 'dgKichelPanelOpen';
  var STORAGE_CLOSE_NEXT = 'dgKichelCloseNext';
  var STORAGE_VERSION = 'dgKichelChatVersion';

  var fab = document.querySelector('[data-kichel-fab]');
  var panel = document.querySelector('[data-kichel-panel]');
  var closeBtn = document.querySelector('[data-kichel-close]');
  var form = document.querySelector('[data-kichel-form]');
  var input = document.querySelector('[data-kichel-input]');
  var scrollBody = document.querySelector('[data-kichel-body]');
  var messages = document.querySelector('[data-kichel-messages]');
  var protokollLink = document.querySelector('[data-kichel-protokoll]');
  var superLink = document.querySelector('[data-kichel-super]');

  if (!fab || !panel || !form || !input || !scrollBody || !messages) {
    return;
  }

  function markCloseAfterNavigate() {
    try {
      sessionStorage.setItem(STORAGE_MESSAGES, messages.innerHTML);
      sessionStorage.setItem(STORAGE_CLOSE_NEXT, '1');
    } catch (e) {
      /* ignore */
    }
  }

  function scrollToBottom() {
    scrollBody.scrollTop = scrollBody.scrollHeight;
  }

  function saveState() {
    try {
      sessionStorage.setItem(STORAGE_MESSAGES, messages.innerHTML);
      sessionStorage.setItem(STORAGE_OPEN, panel.hidden ? '0' : '1');
    } catch (e) {
      /* sessionStorage nicht verfügbar */
    }
  }

  function clearLegacyChatStorage() {
    ['dgKichelMessagesV1', 'dgKichelMessagesV2', 'dgKichelMessagesV3'].forEach(function (key) {
      sessionStorage.removeItem(key);
    });
  }

  function restoreState() {
    try {
      if (sessionStorage.getItem(STORAGE_VERSION) !== CHAT_VERSION) {
        clearLegacyChatStorage();
        sessionStorage.removeItem(STORAGE_MESSAGES);
        sessionStorage.removeItem(STORAGE_OPEN);
        sessionStorage.removeItem(STORAGE_CLOSE_NEXT);
        sessionStorage.setItem(STORAGE_VERSION, CHAT_VERSION);
        return;
      }
      var html = sessionStorage.getItem(STORAGE_MESSAGES);
      if (html) {
        messages.innerHTML = html;
      }
      var closeNext = sessionStorage.getItem(STORAGE_CLOSE_NEXT) === '1';
      if (closeNext) {
        sessionStorage.removeItem(STORAGE_CLOSE_NEXT);
        toggle(false);
        return;
      }
      if (sessionStorage.getItem(STORAGE_OPEN) === '1') {
        toggle(true);
      }
    } catch (e) {
      /* ignore */
    }
  }

  function toggle(open) {
    var show = open !== undefined ? open : panel.hidden;
    panel.hidden = !show;
    fab.setAttribute('aria-expanded', show ? 'true' : 'false');
    if (show) {
      input.focus();
      scrollToBottom();
    }
    saveState();
  }

  function bindChips() {
    document.querySelectorAll('[data-kichel-chip]').forEach(function (chip) {
      chip.addEventListener('click', function () {
        input.value = chip.getAttribute('data-kichel-chip') || '';
        form.requestSubmit();
      });
    });
  }

  fab.addEventListener('click', function () {
    toggle(panel.hidden);
  });

  if (closeBtn) {
    closeBtn.addEventListener('click', function () {
      toggle(false);
    });
  }

  if (protokollLink) {
    protokollLink.addEventListener('click', markCloseAfterNavigate);
  }
  if (superLink) {
    superLink.addEventListener('click', markCloseAfterNavigate);
  }

  var lastLogId = null;

  function sendFeedback(rating) {
    if (!lastLogId || !cfg.apiUrl || !cfg.csrf) {
      return;
    }
    var fd = new FormData();
    fd.append('_csrf', cfg.csrf);
    fd.append('action', 'feedback');
    fd.append('log_id', String(lastLogId));
    fd.append('rating', rating);
    fetch(cfg.apiUrl, { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});
  }

  messages.addEventListener('click', function (ev) {
    var feedbackBtn = ev.target.closest('[data-kichel-feedback]');
    if (feedbackBtn) {
      ev.preventDefault();
      var wrap = feedbackBtn.closest('.dg-kichel-followup');
      if (wrap) {
        wrap.querySelector('.dg-kichel-feedback').remove();
      }
      var rating = feedbackBtn.getAttribute('data-kichel-feedback') === 'yes' ? 'yes' : 'no';
      sendFeedback(rating);
      if (rating === 'yes') {
        appendMessage(t('thanksYes', 'Freut mich! Bei weiteren Fragen einfach melden.'), 'bot');
      } else {
        appendMessage(t('thanksNoWidget', 'Alles klar — formuliere die Frage gerne noch einmal.'), 'bot');
      }
      return;
    }
    if (ev.target.tagName === 'A') {
      saveState();
    }
  });

  window.addEventListener('pagehide', saveState);

  bindChips();
  restoreState();

  function appendMessage(text, role) {
    var el = document.createElement('div');
    el.className = 'dg-kichel-msg dg-kichel-msg--' + role;
    el.textContent = text;
    messages.appendChild(el);
    scrollToBottom();
    saveState();
    return el;
  }

  function appendHtmlSection(className, html) {
    var wrap = document.createElement('div');
    wrap.className = className;
    wrap.innerHTML = html;
    messages.appendChild(wrap);
    scrollToBottom();
    saveState();
  }

  function escapeHtml(value) {
    return String(value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function renderSources(items) {
    if (!items || !items.length) {
      return;
    }
    var html = '<h4>' + escapeHtml(t('sources', 'Quellen')) + '</h4><ul class="dg-kichel-sources">';
    items.forEach(function (item) {
      var label = escapeHtml(item.label || item.ref || t('source', 'Quelle'));
      var ref = item.ref ? escapeHtml(item.ref) : '';
      var href = item.href ? String(item.href) : '';
      html += '<li class="dg-kichel-source">';
      if (href) {
        html +=
          '<a class="dg-kichel-source__link" href="' +
          escapeHtml(href) +
          '">' +
          label +
          '</a>';
      } else {
        html += '<span class="dg-kichel-source__label">' + label + '</span>';
      }
      if (ref && ref !== label) {
        html += ' <span class="dg-kichel-source__ref">(' + ref + ')</span>';
      }
      html += '</li>';
    });
    html += '</ul>';
    appendHtmlSection('dg-kichel-section dg-kichel-section--sources', html);
  }

  function renderActionLinks(items) {
    if (!items || !items.length) {
      return;
    }
    var html = '<ul class="dg-kichel-links dg-kichel-links--action">';
    items.forEach(function (item) {
      if (item.href) {
        html +=
          '<li><a class="dg-kichel-action" href="' +
          escapeHtml(item.href) +
          '">' +
          escapeHtml(item.label || item.href) +
          '</a></li>';
      }
    });
    html += '</ul>';
    appendHtmlSection('dg-kichel-section dg-kichel-section--action', html);
  }

  function renderPageLinks(items) {
    if (!items || !items.length) {
      return;
    }
    var html = '';
    items.forEach(function (page) {
      html += '<div class="dg-kichel-page">';
      html += '<strong>' + (page.title || page.slug) + '</strong>';
      html += '<ul class="dg-kichel-links">';
      if (page.view_href) {
        html += '<li><a href="' + page.view_href + '" target="_blank" rel="noopener">' + (page.view_label || t('view', 'Ansehen')) + '</a></li>';
      }
      if (page.edit_href) {
        html += '<li><a href="' + page.edit_href + '">' + (page.edit_label || t('edit', 'Bearbeiten')) + '</a></li>';
      }
      html += '</ul></div>';
    });
    appendHtmlSection('dg-kichel-section dg-kichel-section--pages', html);
  }

  function renderFollowUp(text) {
    if (!text) {
      return;
    }
    var html = '<p class="dg-kichel-followup__text">' + text + '</p>';
    html += '<div class="dg-kichel-feedback">';
    html += '<button type="button" data-kichel-feedback="yes">' + escapeHtml(t('feedbackYes', 'Ja, passt')) + '</button>';
    html += '<button type="button" data-kichel-feedback="no">' + escapeHtml(t('feedbackNo', 'Nein, nochmal')) + '</button>';
    html += '</div>';
    appendHtmlSection('dg-kichel-followup', html);
  }

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var query = (input.value || '').trim();
    if (!query) {
      return;
    }

    appendMessage(query, 'user');
    input.value = '';

    var submitBtn = form.querySelector('button[type="submit"]');
    if (submitBtn) {
      submitBtn.disabled = true;
    }

    var loading = appendMessage(t('loadingWidget', 'Einen Moment …'), 'bot');

    var fd = new FormData();
    fd.append('_csrf', cfg.csrf);
    fd.append('query', query);

    fetch(cfg.apiUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (res) {
        return res.json();
      })
      .then(function (json) {
        loading.remove();
        saveState();
        if (!json.success) {
          appendMessage(json.message || t('requestFailed', 'Fehler bei der Anfrage.'), 'bot');
          renderFollowUp(t('retry', 'Soll ich es noch einmal versuchen?'));
          return;
        }
        var data = json.data || {};
        lastLogId = data.log_id || null;
        appendMessage(data.answer || t('noAnswer', 'Keine Antwort.'), 'bot');
        renderSources(data.sources || []);
        renderPageLinks(data.page_links || []);
        renderActionLinks(data.action_links || []);
        renderFollowUp(data.follow_up);
      })
      .catch(function () {
        loading.remove();
        saveState();
        appendMessage(t('connectionWidget', 'Verbindungsfehler — bitte erneut versuchen.'), 'bot');
        renderFollowUp(t('retry', 'Soll ich es noch einmal versuchen?'));
      })
      .finally(function () {
        if (submitBtn) {
          submitBtn.disabled = false;
        }
        input.focus();
      });
  });
})();
