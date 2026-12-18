(function () {
  'use strict';

  var form = document.getElementById('dg-postbox-form');
  var presetSelect = document.getElementById('dg-provider-preset');
  var presets = window.dgMailboxProviderPresets || {};
  if (!form || !presetSelect) {
    return;
  }

  function field(name) {
    return form.querySelector('[name="' + name + '"]');
  }

  function domainFromEmail(email) {
    var at = String(email || '').indexOf('@');
    if (at < 0) {
      return '';
    }
    return String(email).slice(at + 1).toLowerCase().trim();
  }

  function resolveHost(pattern, domain) {
    var host = String(pattern || '');
    if (host.indexOf('{domain}') === -1) {
      return host;
    }
    return domain ? host.split('{domain}').join(domain) : '';
  }

  function setSelectValue(select, value) {
    if (!select) {
      return;
    }
    var wanted = String(value ?? '');
    var found = false;
    Array.prototype.forEach.call(select.options, function (opt) {
      if (String(opt.value) === wanted) {
        found = true;
      }
    });
    if (found) {
      select.value = wanted;
    }
  }

  function applyPreset(presetId, forceHosts) {
    var tpl = presets[presetId];
    if (!tpl) {
      return;
    }

    var emailEl = field('mailbox_email');
    var email = emailEl ? String(emailEl.value || '').trim().toLowerCase() : '';
    var domain = domainFromEmail(email);
    var imapHost = resolveHost(tpl.imap_host, domain);
    var smtpHost = resolveHost(tpl.smtp_host, domain);
    var isManual = presetId === 'manual';

    var imapHostEl = field('imap_host');
    var smtpHostEl = field('smtp_host');
    var imapPortEl = field('imap_port');
    var smtpPortEl = field('smtp_port');
    var imapEncEl = field('imap_encryption');
    var smtpEncEl = field('smtp_encryption');
    var imapUserEl = field('imap_username');
    var smtpUserEl = field('smtp_username');
    var noteEl = document.getElementById('dg-provider-preset-note');

    if (imapHostEl && (forceHosts || isManual || imapHostEl.value === '' || imapHost !== '')) {
      if (!isManual) {
        imapHostEl.value = imapHost;
      }
      imapHostEl.placeholder = imapHost;
    }
    if (smtpHostEl && (forceHosts || isManual || smtpHostEl.value === '' || smtpHost !== '')) {
      if (!isManual) {
        smtpHostEl.value = smtpHost;
      }
      smtpHostEl.placeholder = smtpHost;
    }

    if (!isManual) {
      if (imapPortEl) {
        imapPortEl.value = String(tpl.imap_port || 993);
      }
      if (smtpPortEl) {
        smtpPortEl.value = String(tpl.smtp_port || 587);
      }
      setSelectValue(imapEncEl, tpl.imap_encryption);
      setSelectValue(smtpEncEl, tpl.smtp_encryption);
    }

    if (imapUserEl) {
      imapUserEl.placeholder = tpl.imap_username_hint || '';
      if (tpl.auto_email_username && email && (forceHosts || imapUserEl.value === '')) {
        imapUserEl.value = email;
      }
    }
    if (smtpUserEl) {
      smtpUserEl.placeholder = tpl.smtp_username_hint || '';
      if (tpl.auto_email_username && email && (forceHosts || smtpUserEl.value === '')) {
        smtpUserEl.value = email;
      }
    }

    if (noteEl) {
      var note = String(tpl.note || '');
      noteEl.textContent = note;
      if (note) {
        noteEl.removeAttribute('hidden');
      } else {
        noteEl.setAttribute('hidden', 'hidden');
      }
    }
  }

  presetSelect.addEventListener('change', function () {
    applyPreset(presetSelect.value, true);
  });

  var emailInput = field('mailbox_email');
  if (emailInput) {
    emailInput.addEventListener('change', function () {
      var id = presetSelect.value;
      if (id && id !== 'manual' && presets[id]) {
        applyPreset(id, false);
      }
    });
  }
})();
