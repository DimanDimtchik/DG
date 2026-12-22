(function () {
  const cfg = window.dgLagerScanConfig || {};
  const scanApiUrl = cfg.scanApiUrl || '/api/stock-scan';
  const csrf = cfg.csrf || '';

  function fmtQty(value) {
    const n = Number(value);
    if (!Number.isFinite(n)) {
      return '0';
    }
    return String(n).replace('.', ',');
  }

  function showScanMessage(el, text, kind) {
    if (!el) {
      return;
    }
    el.textContent = text || '';
    el.className = 'dg-scan-result' + (kind ? ' dg-scan-result--' + kind : '');
    el.hidden = text === '';
  }

  function lotFieldsHtml(index, lineData, mode) {
    const needsLot = !!(lineData.track_lot || lineData.track_serial);
    const needsExpiry = !!lineData.track_expiry;
    const lotId = lineData.lot_id || '';
    const lotCode = lineData.lot_code || lineData.fefo_lot_code || '';
    const expiry = lineData.expiry_date || lineData.fefo_expiry_date || '';
    const openLots = Array.isArray(lineData.open_lots) ? lineData.open_lots : [];
    let lotCell = '<input type="hidden" name="lines[' + index + '][lot_id]" value="' + lotId + '">';
    if (mode === 'issue' && openLots.length) {
      lotCell += '<select class="dg-input--compact" name="lines[' + index + '][lot_code]">';
      lotCell += '<option value="">' + dgScriptText('— wählen —') + '</option>';
      openLots.forEach(function (lot) {
        const code = lot.lot_code || '';
        const selected = code === lotCode || String(lot.id) === String(lotId) ? ' selected' : '';
        const label = code + (lot.expiry_date ? ' ' + dgScriptText('· MHD') + ' ' + lot.expiry_date : '') +
          (lot.qty != null ? ' (' + fmtQty(lot.qty) + ')' : '');
        lotCell += '<option value="' + code + '" data-lot-id="' + (lot.id || '') + '"' + selected + '>' + label + '</option>';
      });
      lotCell += '</select>';
    } else {
      lotCell += '<input type="text" class="dg-input--compact" name="lines[' + index + '][lot_code]" value="' + lotCode + '"' +
        (needsLot ? ' required' : '') + ' placeholder="' + (needsLot ? dgScriptText('Pflicht') : dgScriptText('optional')) + '">';
    }
    if (lineData.lot_kind) {
      lotCell += '<input type="hidden" name="lines[' + index + '][lot_kind]" value="' + lineData.lot_kind + '">';
    } else if (lineData.track_serial && !lineData.track_lot) {
      lotCell += '<input type="hidden" name="lines[' + index + '][lot_kind]" value="serial">';
    }
    const expiryCell = '<input type="date" class="dg-input--compact" name="lines[' + index + '][expiry_date]" value="' + expiry + '"' +
      (needsExpiry && mode === 'receipt' ? ' required' : '') + '>';
    return { lotCell: lotCell, expiryCell: expiryCell, needsLot: needsLot };
  }

  function appendLine(tbody, lineData, mode) {
    const tr = document.createElement('tr');
    const index = tbody.children.length;
    const articleId = lineData.article_id || '';
    const title = lineData.title || '';
    const number = lineData.article_number || '';
    const qty = lineData.quantity != null ? lineData.quantity : 1;
    const placeId = lineData.place_id || '';
    const packageBarcode = lineData.package_barcode || '';
    const createPackage = !!lineData.create_package;
    const lots = lotFieldsHtml(index, lineData, mode);

    tr.innerHTML =
      '<td><input type="hidden" name="lines[' + index + '][article_id]" value="' + articleId + '">' +
      '<input type="hidden" name="lines[' + index + '][track_lot]" value="' + (lineData.track_lot ? '1' : '0') + '">' +
      (number ? number + ' — ' : '') + title + '</td>' +
      '<td><input type="text" class="dg-input--compact" name="lines[' + index + '][quantity]" value="' + fmtQty(qty) + '" inputmode="decimal" required></td>' +
      '<td>' + lots.lotCell + '</td>' +
      '<td>' + lots.expiryCell + '</td>' +
      (mode === 'receipt'
        ? '<td><input type="hidden" name="lines[' + index + '][place_id]" value="' + placeId + '">' +
          (placeId ? dgScriptText('Platz #') + placeId : '—') +
          '</td>' +
          '<td><label><input type="checkbox" name="lines[' + index + '][create_package]" value="1"' + (createPackage ? ' checked' : '') + '> ' + dgScriptText('Karton') + '</label></td>' +
          '<td><input type="text" class="dg-input--compact" name="lines[' + index + '][package_barcode]" value="' + packageBarcode + '" placeholder="' + dgScriptText('optional') + '"></td>'
        : '<td><input type="text" class="dg-input--compact" name="lines[' + index + '][note]" placeholder="' + dgScriptText('bei FEFO-Abweichung') + '"></td>' +
          '<td><input type="text" class="dg-input--compact" name="lines[' + index + '][package_barcode]" value="' + packageBarcode + '" placeholder="' + dgScriptText('Karton-Scan') + '"></td>') +
      '<td><button type="button" class="dg-button dg-button--small dg-line-remove">×</button></td>';

    tbody.appendChild(tr);
    tr.querySelector('.dg-line-remove')?.addEventListener('click', function () {
      tr.remove();
      reindexLines(tbody);
    });
    reindexLines(tbody);
  }

  function reindexLines(tbody) {
    Array.from(tbody.querySelectorAll('tr')).forEach(function (tr, index) {
      tr.querySelectorAll('[name^="lines["]').forEach(function (input) {
        const field = input.name.replace(/^lines\[\d+\]/, '');
        input.name = 'lines[' + index + ']' + field;
      });
    });
  }

  function applyScanResult(data, tbody, mode, messageEl) {
    if (!data || !tbody) {
      return;
    }

    const type = data.type || '';
    const article = data.article || null;
    const place = data.place || null;
    const pkg = data.package || null;

    if (type === 'package' && pkg) {
      appendLine(tbody, {
        article_id: article ? article.id : '',
        article_number: article ? article.article_number : '',
        title: article ? article.title : data.label,
        quantity: pkg.quantity,
        unit: article ? article.unit : '',
        place_id: pkg.place_id || (place ? place.id : ''),
        package_barcode: pkg.barcode,
        track_lot: article ? article.track_lot : false,
        track_serial: article ? article.track_serial : false,
        track_expiry: article ? article.track_expiry : false,
        open_lots: article ? article.open_lots : [],
        fefo_lot_code: article ? article.fefo_lot_code : '',
        fefo_expiry_date: article ? article.fefo_expiry_date : '',
      }, mode);
      showScanMessage(messageEl, data.label + ' ' + dgScriptText('— Karton zur Liste hinzugefügt.'), 'success');
      return;
    }

    if (type === 'place' && place) {
      showScanMessage(messageEl, dgScriptText('Platz gescannt:') + ' ' + (place.position_code || place.code) + '' + dgScriptText('. Nächsten Artikel scannen.'), 'info');
      window.dgLagerPendingPlaceId = place.id;
      return;
    }

    if (type === 'lot' && data.lot && article) {
      appendLine(tbody, {
        article_id: article.id,
        article_number: article.article_number,
        title: article.title,
        quantity: (data.lot.lot_kind === 'serial') ? 1 : 1,
        unit: article.unit,
        place_id: window.dgLagerPendingPlaceId || '',
        create_package: mode === 'receipt',
        track_lot: article.track_lot,
        track_serial: article.track_serial,
        track_expiry: article.track_expiry,
        lot_id: data.lot.id,
        lot_code: data.lot.lot_code,
        lot_kind: data.lot.lot_kind,
        expiry_date: data.lot.expiry_date || '',
        open_lots: article.open_lots || [],
        fefo_lot_code: article.fefo_lot_code || '',
        fefo_expiry_date: article.fefo_expiry_date || '',
      }, mode);
      window.dgLagerPendingPlaceId = null;
      showScanMessage(messageEl, data.label + ' ' + dgScriptText('— Charge/Serie hinzugefügt.'), 'success');
      return;
    }

    if (type === 'article' && article) {
      appendLine(tbody, {
        article_id: article.id,
        article_number: article.article_number,
        title: article.title,
        quantity: 1,
        unit: article.unit,
        place_id: window.dgLagerPendingPlaceId || '',
        create_package: mode === 'receipt',
        track_lot: article.track_lot,
        track_serial: article.track_serial,
        track_expiry: article.track_expiry,
        open_lots: article.open_lots || [],
        lot_code: mode === 'issue' ? (article.fefo_lot_code || '') : '',
        expiry_date: mode === 'issue' ? (article.fefo_expiry_date || '') : '',
        fefo_lot_code: article.fefo_lot_code || '',
        fefo_expiry_date: article.fefo_expiry_date || '',
        fefo_lot_id: article.fefo_lot_id || 0,
      }, mode);
      window.dgLagerPendingPlaceId = null;
      var msg = dgScriptText('Artikel hinzugefügt:') + ' ' + article.title;
      if (article.property_hint) {
        msg += ' · ' + article.property_hint;
      }
      if (mode === 'issue' && article.fefo_lot_code) {
        msg += ' ' + dgScriptText('· FEFO-Vorschlag:') + ' ' + article.fefo_lot_code;
      }
      showScanMessage(messageEl, msg, article.is_hazardous ? 'warning' : 'success');
      return;
    }

    showScanMessage(messageEl, dgScriptText('Scan nicht zuordenbar.'), 'warning');
  }

  function attachCameraButton(form) {
    const input = form.querySelector('[data-scan-input]');
    if (!input || !window.dgLagerCameraScan || form.querySelector('[data-camera-scan-trigger]')) {
      return;
    }
    const wrap = input.closest('label') || input.parentElement;
    if (!wrap) {
      return;
    }
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'dg-button dg-button--small dg-camera-scan-btn';
    btn.setAttribute('data-camera-scan-trigger', '1');
    btn.textContent = dgScriptText('Kamera');
    btn.addEventListener('click', function () {
      window.dgLagerCameraScan.open(function (code) {
        input.value = code;
        input.focus();
        form.requestSubmit();
      });
    });
    wrap.appendChild(btn);
  }

  function bindScanForm(form, tbody, mode) {
    const input = form.querySelector('[data-scan-input]');
    const messageEl = form.querySelector('[data-scan-message]');
    if (!input || !tbody) {
      return;
    }
    attachCameraButton(form);

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      const code = (input.value || '').trim();
      if (code === '') {
        showScanMessage(messageEl, dgScriptText('Bitte Strichcode eingeben oder scannen.'), 'warning');
        return;
      }

      showScanMessage(messageEl, dgScriptText('Suche …'), 'info');
      const url = scanApiUrl + '?action=scan&code=' + encodeURIComponent(code);
      fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (res) {
          return res.json().then(function (body) {
            return { ok: res.ok, body: body };
          });
        })
        .then(function (result) {
          if (!result.ok || !result.body.success) {
            showScanMessage(messageEl, (result.body && result.body.message) || dgScriptText('Strichcode nicht gefunden.'), 'error');
            return;
          }
          applyScanResult(result.body.data, tbody, mode, messageEl);
          input.value = '';
          input.focus();
        })
        .catch(function () {
          showScanMessage(messageEl, dgScriptText('Netzwerkfehler beim Scan.'), 'error');
        });
    });
  }

  function bindVoucherSelect(select, tbody, mode) {
    if (!select || !tbody) {
      return;
    }
    select.addEventListener('change', function () {
      const voucherId = select.value;
      if (!voucherId) {
        return;
      }
      const url = scanApiUrl + '?action=voucher-lines&voucher_id=' + encodeURIComponent(voucherId);
      fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (res) {
          return res.json();
        })
        .then(function (body) {
          if (!body.success || !body.data || !Array.isArray(body.data.lines)) {
            return;
          }
          tbody.innerHTML = '';
          body.data.lines.forEach(function (line) {
            appendLine(tbody, line, mode);
          });
        })
        .catch(function () {
          // still allow manual entry
        });
    });
  }

  document.querySelectorAll('[data-lager-scan="receipt"]').forEach(function (form) {
    const tbody = document.querySelector('#dg-receipt-lines tbody');
    bindScanForm(form, tbody, 'receipt');
  });

  document.querySelectorAll('[data-lager-scan="issue"]').forEach(function (form) {
    const tbody = document.querySelector('#dg-issue-lines tbody');
    bindScanForm(form, tbody, 'issue');
  });

  const voucherSelect = document.getElementById('dg-issue-voucher');
  const issueTbody = document.querySelector('#dg-issue-lines tbody');
  if (voucherSelect && issueTbody) {
    bindVoucherSelect(voucherSelect, issueTbody, 'issue');
  }
})();
