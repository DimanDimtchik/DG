(function () {
  var cfg = window.dgLagerScanConfig || {};
  var scanApiUrl = cfg.scanApiUrl || '/api/stock-scan';
  var panel = document.getElementById('dg-place-audit-panel');
  var form = document.getElementById('dg-place-audit-form');
  var manualForm = document.getElementById('dg-place-audit-manual-form');
  if (!panel || !form) {
    return;
  }

  function esc(text) {
    var div = document.createElement('div');
    div.textContent = text == null ? '' : String(text);
    return div.innerHTML;
  }

  function fmtQty(value) {
    var n = Number(value);
    if (!Number.isFinite(n)) {
      return '0';
    }
    return String(n).replace('.', ',');
  }

  function showMessage(text, kind) {
    var el = document.getElementById('dg-place-audit-message');
    if (!el) {
      return;
    }
    el.textContent = text || '';
    el.className = 'dg-scan-result' + (kind ? ' dg-scan-result--' + kind : '');
    el.hidden = text === '';
  }

  function renderList(title, items, renderItem) {
    if (!items || !items.length) {
      return '';
    }
    var html = '<section class="dg-audit-block"><h3 class="dg-subsection-title">' + esc(title) + '</h3><ul class="dg-audit-list">';
    items.forEach(function (item) {
      html += '<li>' + renderItem(item) + '</li>';
    });
    html += '</ul></section>';
    return html;
  }

  function renderAudit(data) {
    var html = '<div class="dg-audit-result">';
    html += '<header class="dg-audit-result__head">';
    html += '<h2 class="dg-audit-result__title">' + esc(data.title || '') + '</h2>';
    if (data.subtitle) {
      html += '<p class="dg-audit-result__subtitle">' + esc(data.subtitle) + '</p>';
    }
    if (data.summary) {
      html += '<p class="dg-field-hint"><strong>' + esc(data.summary) + '</strong></p>';
    }
    html += '</header>';

    if (data.reservation) {
      html += '<section class="dg-audit-block"><h3 class="dg-subsection-title">' + dgScriptText('Reservierung / Modus') + '</h3><p>';
      html += esc(data.reservation.label || '');
      if (data.reservation.article_number) {
        html += '<br>' + esc(data.reservation.article_number) + ' — ' + esc(data.reservation.title || '');
      }
      if (data.reservation.property_hint) {
        html += '<br><span class="dg-field-hint' + (data.reservation.is_hazardous ? ' dg-field-hint--warn' : '') + '">' + esc(data.reservation.property_hint) + '</span>';
      }
      html += '</p></section>';
    }

    if (data.property_hints && data.property_hints.has_data) {
      html += '<section class="dg-audit-block"><h3 class="dg-subsection-title">' + dgScriptText('Lagerhinweise (Merkmale)') + '</h3>';
      if (data.property_hints.warnings && data.property_hints.warnings.length) {
        data.property_hints.warnings.forEach(function (warn) {
          html += '<p class="dg-field-hint dg-field-hint--warn">' + esc(warn) + '</p>';
        });
      }
      if (data.property_hints.lines && data.property_hints.lines.length) {
        html += '<ul class="dg-audit-list">';
        data.property_hints.lines.forEach(function (line) {
          html += '<li>' + esc(line) + '</li>';
        });
        html += '</ul>';
      }
      if (data.property_hints.label_hint) {
        html += '<p class="dg-muted">' + dgScriptText('Etikett-Hinweis:') + ' ' + esc(data.property_hints.label_hint) + '</p>';
      }
      html += '</section>';
    }

    html += renderList(dgScriptText('Aktuelle Belegung'), data.occupancy, function (item) {
      var line = esc(item.article_number) + ' — ' + esc(item.title) + ': ' + fmtQty(item.quantity) + ' ' + esc(item.unit);
      if (item.property_hint) {
        line += '<br><span class="dg-field-hint' + (item.is_hazardous ? ' dg-field-hint--warn' : '') + '">' + esc(item.property_hint) + '</span>';
      }
      return line;
    });

    html += renderList(dgScriptText('Kartons auf Platz'), data.packages, function (item) {
      return esc(item.barcode) + ' · ' + esc(item.article_number) + ' — ' + esc(item.title) + ': ' + fmtQty(item.quantity) + ' ' + esc(item.unit);
    });

    html += renderList(dgScriptText('Artikel-Stammplatz'), data.article_links, function (item) {
      var line = esc(item.article_number) + ' — ' + esc(item.title) + dgScriptText(' (Bestand ') + fmtQty(item.stock_qty) + ' ' + esc(item.unit) + ')';
      if (item.property_hint) {
        line += '<br><span class="dg-field-hint' + (item.is_hazardous ? ' dg-field-hint--warn' : '') + '">' + esc(item.property_hint) + '</span>';
      }
      return line;
    });

    if (data.lots && data.lots.length) {
      html += '<section class="dg-audit-block"><h3 class="dg-subsection-title">' + dgScriptText('Chargen / Serien') + '</h3><div class="dg-table-wrap"><table class="dg-table dg-table--compact"><thead><tr><th>' + dgScriptText('Art') + '</th><th>' + dgScriptText('Nummer') + '</th><th>' + dgScriptText('MHD') + '</th><th>' + dgScriptText('Bestand') + '</th></tr></thead><tbody>';
      data.lots.forEach(function (lot) {
        html += '<tr><td>' + esc(lot.kind_label || lot.lot_kind || '') + '</td><td>' + esc(lot.lot_code || '') +
          '</td><td>' + esc(lot.expiry_date || '—') + '</td><td>' + fmtQty(lot.qty) + '</td></tr>';
      });
      html += '</tbody></table></div></section>';
    }

    if (data.places_overview && data.places_overview.length) {
      html += '<section class="dg-audit-block"><h3 class="dg-subsection-title">' + dgScriptText('Stellplätze') + '</h3><div class="dg-table-wrap"><table class="dg-table dg-table--compact"><thead><tr><th>' + dgScriptText('Code') + '</th><th>' + dgScriptText('Art') + '</th><th>' + dgScriptText('Modus') + '</th><th>' + dgScriptText('Status') + '</th></tr></thead><tbody>';
      data.places_overview.forEach(function (place) {
        html += '<tr><td>' + esc(place.position_code) + '</td><td>' + esc(place.kind_label) + '</td><td>' + esc(place.mode_label) + '</td><td>' + (place.is_occupied ? dgScriptText('belegt') : dgScriptText('frei')) + '</td></tr>';
      });
      html += '</tbody></table></div></section>';
    }

    if (data.movements && data.movements.length) {
      html += '<section class="dg-audit-block"><h3 class="dg-subsection-title">' + dgScriptText('Letzte Bewegungen') + '</h3><div class="dg-table-wrap"><table class="dg-table dg-table--compact"><thead><tr><th>' + dgScriptText('Datum') + '</th><th>' + dgScriptText('Artikel') + '</th><th>' + dgScriptText('Charge') + '</th><th>' + dgScriptText('Menge') + '</th><th>' + dgScriptText('Art') + '</th><th>' + dgScriptText('Notiz') + '</th></tr></thead><tbody>';
      data.movements.forEach(function (mov) {
        var lotCell = mov.lot_code
          ? (esc(mov.lot_code) + (mov.lot_expiry_date ? ' ' + dgScriptText('· MHD') + ' ' + esc(mov.lot_expiry_date) : ''))
          : '—';
        html += '<tr><td>' + esc(mov.movement_date) + '</td><td>' + esc(mov.article_number) + ' — ' + esc(mov.title) +
          '</td><td>' + lotCell + '</td><td>' + fmtQty(mov.quantity) + ' ' + esc(mov.unit) + '</td><td>' + esc(mov.reason) +
          '</td><td>' + esc(mov.note) + '</td></tr>';
      });
      html += '</tbody></table></div></section>';
    }

    html += '</div>';
    panel.innerHTML = html;
    panel.hidden = false;
  }

  function fetchAudit(url) {
    showMessage(dgScriptText('Prüfe Platz …'), 'info');
    return fetch(url, {
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    })
      .then(function (res) {
        return res.json().then(function (body) {
          return { ok: res.ok, body: body };
        });
      })
      .then(function (result) {
        if (!result.ok || !result.body.success) {
          showMessage((result.body && result.body.message) || dgScriptText('Nicht gefunden.'), 'error');
          return;
        }
        showMessage('', '');
        renderAudit(result.body.data || {});
      })
      .catch(function () {
        showMessage(dgScriptText('Netzwerkfehler beim Platz-Check.'), 'error');
      });
  }

  function runAudit(code) {
    code = (code || '').trim();
    if (code === '') {
      showMessage(dgScriptText('Bitte Strichcode eingeben oder scannen.'), 'warning');
      return;
    }
    fetchAudit(scanApiUrl + '?action=audit&code=' + encodeURIComponent(code));
  }

  function runManualAudit(level, entityId) {
    if (!level || !entityId) {
      showMessage(dgScriptText('Bitte Ebene und Eintrag auswählen.'), 'warning');
      return;
    }
    fetchAudit(scanApiUrl + '?action=audit&level=' + encodeURIComponent(level) + '&entity_id=' + encodeURIComponent(String(entityId)));
  }

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    var input = form.querySelector('[data-scan-input]');
    runAudit(input ? input.value : '');
    if (input) {
      input.value = '';
      input.focus();
    }
  });

  if (window.dgLagerCameraScan) {
    var camBtn = form.querySelector('[data-camera-scan-trigger]');
    if (camBtn) {
      camBtn.addEventListener('click', function () {
        window.dgLagerCameraScan.open(function (code) {
          runAudit(code);
        });
      });
    }
  }

  if (!manualForm) {
    return;
  }

  var levelSelect = manualForm.querySelector('[data-audit-level]');
  var locationSelect = manualForm.querySelector('[data-audit-location]');
  var hallSelect = manualForm.querySelector('[data-audit-hall]');
  var shelfSelect = manualForm.querySelector('[data-audit-shelf]');
  var placeSelect = manualForm.querySelector('[data-audit-place]');

  var hallOptions = hallSelect
    ? Array.from(hallSelect.querySelectorAll('option[data-location-id]')).map(function (opt) {
        return {
          value: opt.value,
          label: opt.textContent,
          locationId: opt.getAttribute('data-location-id'),
        };
      })
    : [];

  var shelfOptions = shelfSelect
    ? Array.from(shelfSelect.querySelectorAll('option[data-hall-id]')).map(function (opt) {
        return {
          value: opt.value,
          label: opt.textContent,
          hallId: opt.getAttribute('data-hall-id'),
          locationId: opt.getAttribute('data-location-id'),
        };
      })
    : [];

  var placeOptions = placeSelect
    ? Array.from(placeSelect.querySelectorAll('option[data-shelf-id]')).map(function (opt) {
        return {
          value: opt.value,
          label: opt.textContent,
          shelfId: opt.getAttribute('data-shelf-id'),
          hallId: opt.getAttribute('data-hall-id'),
          locationId: opt.getAttribute('data-location-id'),
        };
      })
    : [];

  function rebuildSelect(select, options, emptyLabel, matchFn, previousValue) {
    if (!select) {
      return;
    }
    select.innerHTML = '';
    var empty = document.createElement('option');
    empty.value = '';
    empty.textContent = emptyLabel;
    select.appendChild(empty);
    options.forEach(function (opt) {
      if (matchFn && !matchFn(opt)) {
        return;
      }
      var option = document.createElement('option');
      option.value = opt.value;
      option.textContent = opt.label;
      if (opt.locationId) {
        option.setAttribute('data-location-id', opt.locationId);
      }
      if (opt.hallId) {
        option.setAttribute('data-hall-id', opt.hallId);
      }
      if (opt.shelfId) {
        option.setAttribute('data-shelf-id', opt.shelfId);
      }
      if (previousValue && opt.value === previousValue) {
        option.selected = true;
      }
      select.appendChild(option);
    });
  }

  function currentLevel() {
    return levelSelect ? levelSelect.value : 'place';
  }

  function updateManualFields() {
    var level = currentLevel();
    manualForm.querySelectorAll('[data-audit-field]').forEach(function (field) {
      var name = field.getAttribute('data-audit-field') || '';
      var visible = false;
      if (name === 'location') {
        visible = true;
      } else if (name === 'hall') {
        visible = level === 'hall' || level === 'shelf' || level === 'place';
      } else if (name === 'shelf') {
        visible = level === 'shelf' || level === 'place';
      } else if (name === 'place') {
        visible = level === 'place';
      }
      field.hidden = !visible;
    });
  }

  function filterHalls() {
    if (!hallSelect || !locationSelect) {
      return;
    }
    var locationId = locationSelect.value;
    rebuildSelect(hallSelect, hallOptions, dgScriptText('— wählen —'), function (opt) {
      return !locationId || opt.locationId === locationId;
    }, hallSelect.value);
    filterShelves();
  }

  function filterShelves() {
    if (!shelfSelect) {
      return;
    }
    var locationId = locationSelect ? locationSelect.value : '';
    var hallId = hallSelect ? hallSelect.value : '';
    rebuildSelect(shelfSelect, shelfOptions, dgScriptText('— wählen —'), function (opt) {
      if (locationId && opt.locationId !== locationId) {
        return false;
      }
      if (hallId && opt.hallId !== hallId) {
        return false;
      }
      return true;
    }, shelfSelect.value);
    filterPlaces();
  }

  function filterPlaces() {
    if (!placeSelect) {
      return;
    }
    var locationId = locationSelect ? locationSelect.value : '';
    var hallId = hallSelect ? hallSelect.value : '';
    var shelfId = shelfSelect ? shelfSelect.value : '';
    rebuildSelect(placeSelect, placeOptions, dgScriptText('— wählen —'), function (opt) {
      if (locationId && opt.locationId !== locationId) {
        return false;
      }
      if (hallId && opt.hallId !== hallId) {
        return false;
      }
      if (shelfId && opt.shelfId !== shelfId) {
        return false;
      }
      return true;
    }, placeSelect.value);
  }

  function selectedEntityId() {
    var level = currentLevel();
    if (level === 'location') {
      return locationSelect ? locationSelect.value : '';
    }
    if (level === 'hall') {
      return hallSelect ? hallSelect.value : '';
    }
    if (level === 'shelf') {
      return shelfSelect ? shelfSelect.value : '';
    }
    return placeSelect ? placeSelect.value : '';
  }

  if (levelSelect) {
    levelSelect.addEventListener('change', updateManualFields);
  }
  if (locationSelect) {
    locationSelect.addEventListener('change', filterHalls);
  }
  if (hallSelect) {
    hallSelect.addEventListener('change', filterShelves);
  }
  if (shelfSelect) {
    shelfSelect.addEventListener('change', filterPlaces);
  }

  updateManualFields();
  filterHalls();

  manualForm.addEventListener('submit', function (event) {
    event.preventDefault();
    runManualAudit(currentLevel(), selectedEntityId());
  });
})();
