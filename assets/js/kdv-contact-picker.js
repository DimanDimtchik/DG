/**
 * KDV-Kundenformular: CRM-Kontakt suchen / wählen / lösen.
 * Nutzt bestehende Writer-Assist-API (action=contacts).
 */
(function () {
  'use strict';

  var cfg = window.dgKdvContactPicker || {};
  var apiUrl = cfg.apiUrl || '/api/writer-assist';
  var contactId = document.getElementById('dg-kdv-contact-id');
  var contactSearch = document.getElementById('dg-kdv-contact-search');
  var contactResults = document.getElementById('dg-kdv-contact-results');
  var contactClear = document.getElementById('dg-kdv-contact-clear');
  var contactOpen = document.getElementById('dg-kdv-contact-open');

  if (!contactSearch || !contactId || !contactResults) {
    return;
  }

  var timer = null;

  function escapeHtml(s) {
    return String(s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function currentId() {
    return parseInt(contactId.value, 10) || 0;
  }

  function syncUi() {
    var id = currentId();
    if (contactClear) {
      contactClear.hidden = id < 1;
    }
    if (contactOpen) {
      if (id > 0) {
        contactOpen.hidden = false;
        contactOpen.setAttribute('href', '/app?page=kontakte&id=' + id);
      } else {
        contactOpen.hidden = true;
      }
    }
  }

  function pick(item) {
    var id = parseInt(item.id, 10) || 0;
    contactId.value = id > 0 ? String(id) : '';
    contactSearch.value = item.label || '';
    contactResults.hidden = true;
    contactResults.innerHTML = '';
    syncUi();
  }

  function clearContact() {
    contactId.value = '';
    contactSearch.value = '';
    contactResults.hidden = true;
    contactResults.innerHTML = '';
    syncUi();
  }

  function renderItems(items) {
    if (!items || !items.length) {
      contactResults.innerHTML =
        '<div class="dg-voucher-contact-results__empty">' + dgScriptText('Keine Kontakte gefunden.') + '</div>';
      contactResults.hidden = false;
      return;
    }
    contactResults.innerHTML = items
      .map(function (item) {
        return (
          '<button type="button" class="dg-voucher-contact-results__item" data-id="' +
          (item.id || 0) +
          '"><strong>' +
          escapeHtml(item.label || '') +
          '</strong>' +
          (item.meta
            ? '<span class="dg-voucher-contact-results__meta">' +
              escapeHtml(item.meta) +
              '</span>'
            : '') +
          '</button>'
        );
      })
      .join('');
    contactResults.hidden = false;
    contactResults.querySelectorAll('[data-id]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var id = parseInt(btn.getAttribute('data-id'), 10) || 0;
        var found = (items || []).filter(function (it) {
          return parseInt(it.id, 10) === id;
        })[0];
        pick(found || { id: id, label: btn.textContent || '' });
      });
    });
  }

  function runSearch(q) {
    if (!q || q.length < 1) {
      contactResults.hidden = true;
      contactResults.innerHTML = '';
      return;
    }
    fetch(apiUrl + '?action=contacts&q=' + encodeURIComponent(q), {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    })
      .then(function (res) {
        return res.json();
      })
      .then(function (payload) {
        if (!payload || !payload.ok) {
          renderItems([]);
          return;
        }
        renderItems(payload.items || []);
      })
      .catch(function () {
        renderItems([]);
      });
  }

  contactSearch.addEventListener('input', function () {
    window.clearTimeout(timer);
    var q = contactSearch.value.trim();
    timer = window.setTimeout(function () {
      runSearch(q);
    }, 220);
  });

  contactSearch.addEventListener('focus', function () {
    if (contactSearch.value.trim().length >= 1 && contactResults.hidden) {
      runSearch(contactSearch.value.trim());
    }
  });

  if (contactClear) {
    contactClear.addEventListener('click', function () {
      clearContact();
      contactSearch.focus();
    });
  }

  document.addEventListener('click', function (ev) {
    if (
      contactResults.hidden ||
      contactResults.contains(ev.target) ||
      contactSearch.contains(ev.target)
    ) {
      return;
    }
    contactResults.hidden = true;
  });

  syncUi();
})();
