(function () {
  'use strict';

  var cfg = window.dgKichel;
  var form = document.querySelector('[data-superkihel-form]');
  var input = document.getElementById('superkihel-query');
  var messages = document.querySelector('[data-superkihel-messages]');

  if (!cfg || !cfg.apiUrl || !cfg.csrf || !form || !input || !messages) {
    return;
  }

  var submitBtn = form.querySelector('button[type="submit"]');
  var busy = false;
  var lastLogId = null;
  var i18n = cfg.i18n && typeof cfg.i18n === 'object' ? cfg.i18n : {};

  function t(key, fallback) {
    var value = i18n[key];
    return typeof value === 'string' && value !== '' ? value : fallback;
  }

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

  function escapeHtml(value) {
    return String(value)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function setBusy(isBusy) {
    busy = !!isBusy;
    form.setAttribute('aria-busy', busy ? 'true' : 'false');
    input.disabled = busy;
    if (submitBtn) {
      submitBtn.disabled = busy;
    }
  }

  function appendMessage(text, role) {
    var el = document.createElement('div');
    el.className = 'dg-kichel-msg dg-kichel-msg--' + role;
    el.textContent = text;
    messages.appendChild(el);
    el.scrollIntoView({ block: 'nearest' });
    return el;
  }

  function appendHtmlSection(className, html) {
    var wrap = document.createElement('div');
    wrap.className = className;
    wrap.innerHTML = html;
    messages.appendChild(wrap);
    wrap.scrollIntoView({ block: 'nearest' });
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
      html += '<strong>' + escapeHtml(page.title || page.slug || '') + '</strong>';
      html += '<ul class="dg-kichel-links">';
      if (page.view_href) {
        html +=
          '<li><a href="' +
          escapeHtml(page.view_href) +
          '" target="_blank" rel="noopener">' +
          escapeHtml(page.view_label || t('view', 'Ansehen')) +
          '</a></li>';
      }
      if (page.edit_href) {
        html +=
          '<li><a href="' +
          escapeHtml(page.edit_href) +
          '">' +
          escapeHtml(page.edit_label || t('edit', 'Bearbeiten')) +
          '</a></li>';
      }
      html += '</ul></div>';
    });
    appendHtmlSection('dg-kichel-section dg-kichel-section--pages', html);
  }

  function renderFollowUp(text) {
    if (!text) {
      return;
    }
    var html = '<p class="dg-kichel-followup__text">' + escapeHtml(text) + '</p>';
    html += '<div class="dg-kichel-feedback">';
    html += '<button type="button" data-superkihel-feedback="yes">' + escapeHtml(t('feedbackYes', 'Ja, passt')) + '</button>';
    html += '<button type="button" data-superkihel-feedback="no">' + escapeHtml(t('feedbackNo', 'Nein, nochmal')) + '</button>';
    html += '</div>';
    appendHtmlSection('dg-kichel-followup', html);
  }

  function showRetryPrompt() {
    renderFollowUp(t('retry', 'Soll ich es noch einmal versuchen?'));
  }

  messages.addEventListener('click', function (ev) {
    var feedbackBtn = ev.target.closest('[data-superkihel-feedback]');
    if (!feedbackBtn) {
      return;
    }
    ev.preventDefault();
    var wrap = feedbackBtn.closest('.dg-kichel-followup');
    if (wrap) {
      var feedback = wrap.querySelector('.dg-kichel-feedback');
      if (feedback) {
        feedback.remove();
      }
    }
    var rating = feedbackBtn.getAttribute('data-superkihel-feedback') === 'yes' ? 'yes' : 'no';
    sendFeedback(rating);
    if (rating === 'yes') {
      appendMessage(t('thanksYes', 'Freut mich! Bei weiteren Fragen einfach melden.'), 'bot');
    } else {
      appendMessage(t('thanksNoSuper', 'Alles klar — formulieren Sie die Frage gerne noch einmal.'), 'bot');
      input.focus();
    }
  });

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    if (busy) {
      return;
    }

    var query = (input.value || '').trim();
    if (!query) {
      return;
    }

    appendMessage(query, 'user');
    input.value = '';
    setBusy(true);

    var loading = appendMessage(t('loadingSuper', 'Antwort wird vorbereitet …'), 'bot');

    var fd = new FormData();
    fd.append('_csrf', cfg.csrf);
    fd.append('query', query);

    fetch(cfg.apiUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (res) {
        return res.text().then(function (raw) {
          var json = null;
          if (raw) {
            try {
              json = JSON.parse(raw);
            } catch (e) {
              json = null;
            }
          }
          return { ok: res.ok, status: res.status, json: json };
        });
      })
      .then(function (result) {
        loading.remove();
        if (!result.json) {
          appendMessage(t('unreadable', 'Die Antwort war unverständlich. Bitte versuchen Sie es erneut.'), 'bot');
          showRetryPrompt();
          return;
        }
        if (!result.json.success) {
          appendMessage(
            result.json.message || t('unanswered', 'Die Anfrage konnte nicht beantwortet werden.'),
            'bot'
          );
          showRetryPrompt();
          return;
        }
        var data = result.json.data || {};
        lastLogId = data.log_id || null;
        appendMessage(data.answer || t('noAnswer', 'Keine Antwort.'), 'bot');
        renderSources(data.sources || []);
        renderPageLinks(data.page_links || []);
        renderActionLinks(data.action_links || []);
        renderFollowUp(data.follow_up);
      })
      .catch(function () {
        loading.remove();
        appendMessage(t('connectionSuper', 'Keine Verbindung zum Server. Bitte prüfen Sie das Netz und versuchen Sie es erneut.'), 'bot');
        showRetryPrompt();
      })
      .finally(function () {
        setBusy(false);
        input.focus();
      });
  });
})();
