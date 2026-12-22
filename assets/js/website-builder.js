/**
 * Website-Page-Builder — Zeilen, Spalten, Blöcke mit Einfüge-Plus (WPBakery-Stil).
 */
(function () {
  var layoutField = document.getElementById('dg-website-layout');
  var canvas = document.getElementById('dg-website-canvas');
  var inspector = document.getElementById('dg-website-inspector');
  var builder = document.getElementById('dg-website-builder');
  var titleInput = document.getElementById('dg-website-title');
  var slugInput = document.getElementById('dg-website-slug');
  var previewLink = document.getElementById('dg-website-preview-link');
  if (!layoutField || !canvas || !builder) {
    return;
  }

  var readOnly = builder.getAttribute('data-readonly') === '1';
  var selected = { type: '', rowId: '', colId: '', blockId: '' };
  /** @type {{mode: string, rowId?: string, colId?: string, blockId?: string, index?: number}|null} */
  var pendingInsert = null;
  var slugTouched = Boolean(slugInput && slugInput.value);
  var typeLabels = {
    heading: dgScriptText('Überschrift'),
    text: dgScriptText('Text'),
    list: dgScriptText('Liste'),
    image: dgScriptText('Bild'),
    button: dgScriptText('Button'),
    spacer: dgScriptText('Abstand'),
    video: dgScriptText('Video'),
    divider: dgScriptText('Trennlinie'),
    html: 'HTML',
    contact: dgScriptText('Kontakt (wird zu Formular)'),
    form: dgScriptText('Formular'),
    gallery: dgScriptText('Galerie'),
    online_booking: dgScriptText('Online-Terminbuchung'),
    price_list: dgScriptText('Preisliste (live)'),
  };
  // Contact / system blocks not in generic insert menu.
  var blockTypes = Object.keys(typeLabels).filter(function (t) {
    return t !== 'contact' && t !== 'online_booking' && t !== 'price_list';
  });
  var builderCfg = window.dgWebsiteBuilder || {};

  function uid(prefix) {
    return prefix + '-' + Math.random().toString(16).slice(2, 10);
  }

  function parseLayout() {
    try {
      var data = JSON.parse(layoutField.value || '{}');
      if (!data.rows || !Array.isArray(data.rows)) {
        data = { rows: [] };
      }
      data.rows.forEach(function (row) {
        (row.columns || []).forEach(function (col) {
          (col.blocks || []).forEach(function (block) {
            if (block.type === 'button' && !block.label && block.text) {
              block.label = block.text;
            }
          });
        });
      });
      return normalizeLayoutMeta(data);
    } catch (e) {
      return normalizeLayoutMeta({ rows: [] });
    }
  }

  function persist(layout) {
    layoutField.value = JSON.stringify(normalizeLayoutMeta(layout));
  }

  function findColumn(layout, colId) {
    var found = null;
    layout.rows.forEach(function (row) {
      (row.columns || []).forEach(function (col) {
        if (col.id === colId) found = col;
      });
    });
    return found;
  }

  function findRow(layout, rowId) {
    for (var i = 0; i < layout.rows.length; i++) {
      if (layout.rows[i].id === rowId) return layout.rows[i];
    }
    return null;
  }

  function findBlock(layout, blockId) {
    var found = null;
    layout.rows.forEach(function (row) {
      (row.columns || []).forEach(function (col) {
        (col.blocks || []).forEach(function (block) {
          if (block.id === blockId) found = block;
        });
      });
    });
    return found;
  }

  function findBlockPosition(layout, blockId) {
    var result = null;
    layout.rows.forEach(function (row) {
      (row.columns || []).forEach(function (col) {
        (col.blocks || []).forEach(function (block, idx) {
          if (block.id === blockId) {
            result = { row: row, col: col, index: idx };
          }
        });
      });
    });
    return result;
  }

  function findColumnPosition(layout, colId) {
    var result = null;
    layout.rows.forEach(function (row, rowIndex) {
      (row.columns || []).forEach(function (col, colIndex) {
        if (col.id === colId) {
          result = { row: row, rowIndex: rowIndex, col: col, colIndex: colIndex };
        }
      });
    });
    return result;
  }

  var HEADING_LEVELS = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];
  var HEADING_PRESET_FACTORS = { large: 1.25, medium: 1, small: 0.8 };

  function normalizeHeadingLevel(level) {
    var v = String(level || '').toLowerCase();
    return HEADING_LEVELS.indexOf(v) >= 0 ? v : 'h2';
  }

  function headingLevelNumber(level) {
    return parseInt(normalizeHeadingLevel(level).charAt(1), 10) || 2;
  }

  function normalizeHeadingSizePreset(preset) {
    var v = String(preset || '').toLowerCase();
    return ['', 'large', 'medium', 'small', 'custom'].indexOf(v) >= 0 ? v : '';
  }

  function headingFontSizeStyle(block) {
    var preset = normalizeHeadingSizePreset(block && block.size_preset);
    if (preset === 'large' || preset === 'medium' || preset === 'small') {
      var factor = HEADING_PRESET_FACTORS[preset];
      if (preset === 'medium') return 'font-size:var(--ws-heading-base)';
      return 'font-size:calc(var(--ws-heading-base)*' + factor + ')';
    }
    if (preset === 'custom') {
      var raw = String(block.font_size || '').trim();
      var num = parseFloat(raw);
      if (!(num > 0) || num > 500) return '';
      var unit = String(block.font_size_unit || '%').toLowerCase() === 'px' ? 'px' : '%';
      if (unit === 'px') return 'font-size:' + Math.round(num) + 'px';
      return 'font-size:calc(var(--ws-heading-base)*' + (num / 100) + ')';
    }
    return '';
  }

  function collectHeadingBlocks(layout) {
    var out = [];
    (layout.rows || []).forEach(function (row) {
      (row.columns || []).forEach(function (col) {
        (col.blocks || []).forEach(function (block) {
          if (block && block.type === 'heading') {
            out.push(block);
          }
        });
      });
    });
    return out;
  }

  /** Flache Blockliste in Dokumentreihenfolge (Zeile → Spalte → Block). */
  function flattenBlocks(layout) {
    var out = [];
    (layout.rows || []).forEach(function (row) {
      (row.columns || []).forEach(function (col) {
        (col.blocks || []).forEach(function (block) {
          if (block) out.push(block);
        });
      });
    });
    return out;
  }

  /**
   * Vorherige Überschrift für eine Einfügeposition.
   * @param {string} [afterBlockId] Einfügen nach diesem Block (inkl. wenn er selbst Überschrift ist)
   * @param {string} [beforeBlockId] Einfügen vor diesem Block (exkl.)
   * @param {string} [beforeColId] Einfügen am Anfang/Ende dieser Spalte: alles davor in Dokumentreihenfolge
   */
  function findPreviousHeadingForInsert(layout, afterBlockId, beforeBlockId, beforeColId) {
    var prev = null;
    var rows = layout.rows || [];
    for (var r = 0; r < rows.length; r++) {
      var cols = rows[r].columns || [];
      for (var c = 0; c < cols.length; c++) {
        var col = cols[c];
        if (beforeColId && col.id === beforeColId && !afterBlockId) {
          return prev;
        }
        var blocks = col.blocks || [];
        for (var b = 0; b < blocks.length; b++) {
          var block = blocks[b];
          if (beforeBlockId && block.id === beforeBlockId) return prev;
          if (block.type === 'heading') prev = block;
          if (afterBlockId && block.id === afterBlockId) return prev;
        }
      }
    }
    return prev;
  }

  /**
   * Google-übliche Gliederung: eine H1, danach ohne Stufensprung.
   * Nur Vorschlag — manuell jederzeit änderbar.
   * @param {object|null} prevHeading Vorherige Überschrift in Dokumentreihenfolge
   * @param {object} layout
   * @param {string} [ignoreBlockId] eigene ID beim Prüfen „hat schon H1“
   */
  function suggestHeadingLevel(prevHeading, layout, ignoreBlockId) {
    var headings = collectHeadingBlocks(layout).filter(function (h) {
      return !ignoreBlockId || h.id !== ignoreBlockId;
    });
    if (!headings.length && !prevHeading) return 'h1';

    var hasH1 = headings.some(function (h) {
      return normalizeHeadingLevel(h.level) === 'h1';
    });
    if (prevHeading && normalizeHeadingLevel(prevHeading.level) === 'h1') {
      hasH1 = true;
    }
    if (!hasH1) return 'h1';
    if (!prevHeading) return 'h2';
    var n = headingLevelNumber(prevHeading.level);
    if (n <= 1) return 'h2';
    return 'h' + Math.min(n, 6);
  }

  function headingSeoHints(layout, block) {
    var hints = [];
    var level = normalizeHeadingLevel(block.level);
    var headings = collectHeadingBlocks(layout);
    var h1Count = headings.filter(function (h) {
      return normalizeHeadingLevel(h.level) === 'h1';
    }).length;
    if (level === 'h1' && h1Count > 1) {
      hints.push(dgScriptText('Mehrere H1 auf dieser Seite — Suchmaschinen erwarten meist nur eine.'));
    }
    var prev = null;
    for (var i = 0; i < headings.length; i++) {
      if (headings[i].id === block.id) {
        prev = i > 0 ? headings[i - 1] : null;
        break;
      }
    }
    if (prev) {
      var prevN = headingLevelNumber(prev.level);
      var curN = headingLevelNumber(level);
      if (curN > prevN + 1) {
        hints.push(dgScriptTpl('Stufe übersprungen (nach H{prev} kommt meist H{next}).', { prev: prevN, next: prevN + 1 }));
      }
    } else if (level !== 'h1' && h1Count === 0) {
      hints.push(dgScriptText('Erste Überschrift ist oft H1 (Seitentitel).'));
    }
    return hints;
  }

  function defaultBlock(type) {
    switch (type) {
      case 'heading': return { id: uid('blk'), type: 'heading', text: 'Überschrift', level: 'h2' };
      case 'list': return { id: uid('blk'), type: 'list', items: 'Erster Punkt\nZweiter Punkt', list_type: 'ul', marker: 'disc', marker_image: '' };
      case 'image':   return { id: uid('blk'), type: 'image', src: '', alt: '' };
      case 'button':  return { id: uid('blk'), type: 'button', label: 'Mehr erfahren', url: '#' };
      case 'spacer':  return { id: uid('blk'), type: 'spacer', height: 24 };
      case 'video':   return { id: uid('blk'), type: 'video', label: '', url: '', caption: '' };
      case 'divider': return { id: uid('blk'), type: 'divider', style: 'solid', color: '#ddd' };
      case 'html':    return { id: uid('blk'), type: 'html', code: '' };
      case 'contact': return { id: uid('blk'), type: 'contact', email: '', subject: 'Kontaktanfrage' };
      case 'form': return { id: uid('blk'), type: 'form', form_id: 0 };
      case 'gallery': return { id: uid('blk'), type: 'gallery', images: [] };
      case 'online_booking': return { id: uid('blk'), type: 'online_booking' };
      case 'price_list': return { id: uid('blk'), type: 'price_list' };
      default:        return { id: uid('blk'), type: 'text', text: 'Neuer Textabsatz.' };
    }
  }

  function normalizePageStyleBgForm(raw) {
    if (!raw || typeof raw !== 'object') return {};
    var out = {};
    var bg = advSanitizeColor(raw.background);
    if (bg) out.background = bg;
    var bgImg = advSanitizeBgImageUrl(raw.backgroundImage);
    if (bgImg) out.backgroundImage = bgImg;
    var bgSize = advSanitizeBgSize(raw.backgroundSize);
    if (bgSize) out.backgroundSize = bgSize;
    var bgPos = advSanitizeBgPosition(raw.backgroundPosition);
    if (bgPos) out.backgroundPosition = bgPos;
    var bgRepeat = advPickEnum(String(raw.backgroundRepeat || '').toLowerCase(), ADV_BG_REPEAT);
    if (bgRepeat) out.backgroundRepeat = bgRepeat;
    return out;
  }

  function normalizePageStyle(raw) {
    if (!raw || typeof raw !== 'object') return {};
    var out = {};
    var page = normalizePageStyleBgForm(raw.page);
    var content = normalizePageStyleBgForm(raw.content);
    if (Object.keys(page).length) out.page = page;
    if (Object.keys(content).length) out.content = content;
    return out;
  }

  function pageStyleBgToCss(form) {
    form = form || {};
    var parts = [];
    if (form.background) parts.push('background-color:' + form.background);
    if (form.backgroundImage) parts.push('background-image:url("' + form.backgroundImage + '")');
    if (form.backgroundSize) parts.push('background-size:' + form.backgroundSize);
    if (form.backgroundPosition) parts.push('background-position:' + form.backgroundPosition);
    if (form.backgroundRepeat) parts.push('background-repeat:' + form.backgroundRepeat);
    return parts.join(';');
  }

  function getPageStyleValue(layout, target, key) {
    var style = normalizePageStyle(layout.page_style);
    var form = style[target] && typeof style[target] === 'object' ? style[target] : {};
    return form[key] || '';
  }

  function setPageStyleValue(layout, target, key, value) {
    if (target !== 'page' && target !== 'content') return;
    var style = normalizePageStyle(layout.page_style);
    var form = style[target] && typeof style[target] === 'object' ? Object.assign({}, style[target]) : {};
    if (value === '' || value == null) {
      delete form[key];
    } else {
      form[key] = value;
    }
    form = normalizePageStyleBgForm(form);
    if (Object.keys(form).length) {
      style[target] = form;
    } else {
      delete style[target];
    }
    if (Object.keys(style).length) {
      layout.page_style = style;
    } else {
      delete layout.page_style;
    }
  }

  function applyBgFormToElement(el, form) {
    if (!el) return;
    el.style.removeProperty('background-color');
    el.style.removeProperty('background-image');
    el.style.removeProperty('background-size');
    el.style.removeProperty('background-position');
    el.style.removeProperty('background-repeat');
    form = form || {};
    if (form.background) el.style.backgroundColor = form.background;
    if (form.backgroundImage) el.style.backgroundImage = 'url("' + form.backgroundImage + '")';
    if (form.backgroundSize) el.style.backgroundSize = form.backgroundSize;
    if (form.backgroundPosition) el.style.backgroundPosition = form.backgroundPosition;
    if (form.backgroundRepeat) el.style.backgroundRepeat = form.backgroundRepeat;
  }

  function applyPageStylePreview(layout) {
    var style = normalizePageStyle(layout.page_style);
    var wrap = builder.querySelector('.dg-website-builder__canvas-wrap');
    applyBgFormToElement(wrap, style.page || {});
    applyBgFormToElement(canvas, style.content || {});
  }

  function pageStyleBgFieldsHtml(target, title) {
    var layout = parseLayout();
    var bg = getPageStyleValue(layout, target, 'background');
    var bgImage = getPageStyleValue(layout, target, 'backgroundImage');
    var bgSize = getPageStyleValue(layout, target, 'backgroundSize');
    var bgPos = getPageStyleValue(layout, target, 'backgroundPosition');
    var bgRepeat = getPageStyleValue(layout, target, 'backgroundRepeat');
    var html = '<div class="dg-website-page-style" data-page-style-panel="' + escapeHtml(target) + '">';
    html += '<h3 class="dg-subsection-title">' + escapeHtml(title) + '</h3>';
    html += '<label class="dg-field"><span>' + dgScriptText('Hintergrund') + '</span>' +
      '<input type="color" data-page-style-target="' + escapeHtml(target) + '" data-page-style-key="background" value="' +
      escapeHtml(bg || '#ffffff') + '"></label>';
    html += '<label class="dg-field"><span>' + dgScriptText('Hintergrund (Hex / RGBA)') + '</span>' +
      '<input data-page-style-target="' + escapeHtml(target) + '" data-page-style-key="background" value="' +
      escapeHtml(bg) + '" placeholder="' + dgScriptText('#fff oder rgba(255,255,255,0.8)') + '">' +
      '<small class="dg-field-hint">' + dgScriptText('Hex oder rgba — benannte Farben werden verworfen') + '</small></label>';
    html += '<p class="dg-field-hint" style="margin-top:8px;font-weight:600;">' + dgScriptText('Hintergrundbild') + '</p>';
    html += '<label class="dg-field"><span>' + dgScriptText('Bild-URL') + '</span>' +
      '<input data-page-style-target="' + escapeHtml(target) + '" data-page-style-key="backgroundImage" value="' +
      escapeHtml(bgImage) + '" placeholder="' + dgScriptText('/media/… oder https://…') + '">' +
      '<small class="dg-field-hint">' + dgScriptText('Nur /media/…, /app/media… oder http(s)-URL') + '</small></label>';
    html += '<div class="dg-website-image-tools" style="margin-bottom:10px;">' +
      '<button type="button" class="dg-button" data-media-pick="page_style.' + escapeHtml(target) + '.backgroundImage">' + dgScriptText('Aus Mediathek') + '</button>' +
      '<button type="button" class="dg-button" data-page-style-clear-bg="' + escapeHtml(target) + '" style="margin-left:6px;">' + dgScriptText('Bild entfernen') + '</button>' +
      '</div>';
    html += '<label class="dg-field"><span>' + dgScriptText('Größe') + '</span><select data-page-style-target="' + escapeHtml(target) + '" data-page-style-key="backgroundSize">' +
      '<option value=""' + (bgSize === '' ? ' selected' : '') + '>' + dgScriptText('— Standard —') + '</option>' +
      '<option value="cover"' + (bgSize === 'cover' ? ' selected' : '') + '>' + dgScriptText('cover (ausfüllen)') + '</option>' +
      '<option value="contain"' + (bgSize === 'contain' ? ' selected' : '') + '>' + dgScriptText('contain (einpassen)') + '</option>' +
      '<option value="auto"' + (bgSize === 'auto' ? ' selected' : '') + '>auto</option>' +
      '</select></label>';
    html += '<label class="dg-field"><span>' + dgScriptText('Größe (frei)') + '</span>' +
      '<input data-page-style-target="' + escapeHtml(target) + '" data-page-style-key="backgroundSize" value="' +
      escapeHtml(bgSize) + '" placeholder="' + dgScriptText('cover oder 100% 50%') + '">' +
      '<small class="dg-field-hint">' + dgScriptText('cover / contain / auto oder 1–2 Längen') + '</small></label>';
    html += '<label class="dg-field"><span>' + dgScriptText('Position') + '</span><select data-page-style-target="' + escapeHtml(target) + '" data-page-style-key="backgroundPosition">' +
      '<option value=""' + (bgPos === '' ? ' selected' : '') + '>' + dgScriptText('— Standard —') + '</option>' +
      '<option value="center"' + (bgPos === 'center' ? ' selected' : '') + '>center</option>' +
      '<option value="top"' + (bgPos === 'top' ? ' selected' : '') + '>top</option>' +
      '<option value="bottom"' + (bgPos === 'bottom' ? ' selected' : '') + '>bottom</option>' +
      '<option value="left"' + (bgPos === 'left' ? ' selected' : '') + '>left</option>' +
      '<option value="right"' + (bgPos === 'right' ? ' selected' : '') + '>right</option>' +
      '<option value="center top"' + (bgPos === 'center top' ? ' selected' : '') + '>center top</option>' +
      '<option value="left top"' + (bgPos === 'left top' ? ' selected' : '') + '>left top</option>' +
      '<option value="right bottom"' + (bgPos === 'right bottom' ? ' selected' : '') + '>right bottom</option>' +
      '</select></label>';
    html += '<label class="dg-field"><span>' + dgScriptText('Wiederholen') + '</span><select data-page-style-target="' + escapeHtml(target) + '" data-page-style-key="backgroundRepeat">' +
      '<option value=""' + (bgRepeat === '' ? ' selected' : '') + '>' + dgScriptText('— Standard —') + '</option>' +
      '<option value="no-repeat"' + (bgRepeat === 'no-repeat' ? ' selected' : '') + '>no-repeat</option>' +
      '<option value="repeat"' + (bgRepeat === 'repeat' ? ' selected' : '') + '>repeat</option>' +
      '<option value="repeat-x"' + (bgRepeat === 'repeat-x' ? ' selected' : '') + '>repeat-x</option>' +
      '<option value="repeat-y"' + (bgRepeat === 'repeat-y' ? ' selected' : '') + '>repeat-y</option>' +
      '</select></label>';
    html += '</div>';
    return html;
  }

  function pageStyleInspectorHtml() {
    return '<p class="dg-field-hint">' + dgScriptText('Hintergrund für die gesamte Seite (Browserfläche) und den Content-Bereich. Ohne Angabe gilt Website → Design.') + '</p>' +
      pageStyleBgFieldsHtml('page', dgScriptText('Seitenhintergrund')) +
      pageStyleBgFieldsHtml('content', dgScriptText('Content-Hintergrund'));
  }

  function syncPageStyleFieldPeers(target, key, stored) {
    if (!inspector) return;
    inspector.querySelectorAll('[data-page-style-target="' + target + '"][data-page-style-key="' + key + '"]').forEach(function (el) {
      if (el.type === 'color') {
        el.value = stored || '#ffffff';
      } else if (el.tagName === 'SELECT') {
        el.value = stored || '';
      } else {
        el.value = stored || '';
      }
    });
  }

  function normalizeLayoutMeta(layout) {
    if (builderCfg.isOnlineBookingPage) {
      layout.page_kind = 'online_booking';
    }
    var pageStyle = normalizePageStyle(layout.page_style);
    if (Object.keys(pageStyle).length) {
      layout.page_style = pageStyle;
    } else {
      delete layout.page_style;
    }
    return layout;
  }

  function regenerateRowIds(row) {
    row.id = uid('row');
    (row.columns || []).forEach(function (col) {
      col.id = uid('col');
      (col.blocks || []).forEach(function (block) {
        block.id = uid('blk');
      });
    });
    return row;
  }

  function insertPatternRows(layout, patternKey) {
    var patterns = builderCfg.patterns || {};
    var pattern = patterns[patternKey];
    if (!pattern || !pattern.rows || !pattern.rows.length) return;
    pattern.rows.forEach(function (row) {
      layout.rows.push(regenerateRowIds(JSON.parse(JSON.stringify(row))));
    });
  }

  function redistributeWidths(columns) {
    var n = columns.length;
    if (n <= 0) return;
    var base = Math.floor(12 / n);
    var rest = 12 - base * n;
    columns.forEach(function (col, i) {
      col.width = base + (i < rest ? 1 : 0);
    });
  }

  function escapeHtml(value) {
    return String(value || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function listItems(value) {
    return String(value || '')
      .split(/\r?\n/)
      .map(function (line) { return line.trim(); })
      .filter(Boolean);
  }

  function normalizeListType(value) {
    return value === 'ol' ? 'ol' : 'ul';
  }

  /** Spiegel zu src/Website/WebsiteListMarkers.php */
  var LIST_MARKER_UL_CSS = [
    ['disc', dgScriptText('Punkt')],
    ['circle', dgScriptText('Kreis')],
    ['square', dgScriptText('Quadrat')],
    ['none', dgScriptText('Ohne Zeichen')],
  ];
  var LIST_MARKER_UL_SYMBOLS = [
    ['symbol:heart', dgScriptText('Herz ♥')],
    ['symbol:arrow', dgScriptText('Pfeil →')],
    ['symbol:arrow-bold', dgScriptText('Pfeil fett ➤')],
    ['symbol:diamond', dgScriptText('Raute ◆')],
    ['symbol:check', dgScriptText('Häkchen ✓')],
    ['symbol:star', dgScriptText('Stern ★')],
  ];
  var LIST_MARKER_OL = [
    ['decimal', '1, 2, 3'],
    ['decimal-leading-zero', '01, 02, 03'],
    ['lower-alpha', 'a, b, c'],
    ['upper-alpha', 'A, B, C'],
    ['lower-roman', 'i, ii, iii'],
    ['upper-roman', 'I, II, III'],
  ];
  var LIST_MARKER_SYMBOL_CLASS = {
    'symbol:heart': 'm-heart',
    'symbol:arrow': 'm-arrow',
    'symbol:arrow-bold': 'm-arrow-bold',
    'symbol:diamond': 'm-diamond',
    'symbol:check': 'm-check',
    'symbol:star': 'm-star',
  };

  function listMarkerIds(type) {
    var t = normalizeListType(type);
    if (t === 'ol') {
      return LIST_MARKER_OL.map(function (row) { return row[0]; });
    }
    var ids = LIST_MARKER_UL_CSS.map(function (row) { return row[0]; });
    LIST_MARKER_UL_SYMBOLS.forEach(function (row) { ids.push(row[0]); });
    ids.push('image');
    return ids;
  }

  function normalizeListMarker(type, marker) {
    var allowed = listMarkerIds(type);
    marker = String(marker || '').trim();
    if (allowed.indexOf(marker) !== -1) return marker;
    return normalizeListType(type) === 'ol' ? 'decimal' : 'disc';
  }

  function isSafeListMarkerImageUrl(url) {
    return isSafeContentHref(url);
  }

  function cssUrlValue(url) {
    url = String(url || '').trim();
    if (!isSafeListMarkerImageUrl(url)) return '';
    return 'url("' + url.replace(/\\/g, '\\\\').replace(/"/g, '\\"') + '")';
  }

  function listMarkerPresentation(type, marker, markerImage) {
    var listType = normalizeListType(type);
    marker = normalizeListMarker(listType, marker);
    markerImage = String(markerImage || '').trim();
    var base = 'dg-website-block__list';
    if (marker === 'image') {
      var cssUrl = cssUrlValue(markerImage);
      if (!cssUrl) {
        return { className: base, style: 'list-style-type:disc' };
      }
      return {
        className: base + ' dg-website-block__list--custom dg-website-block__list--m-image',
        style: '--ws-list-marker-image:' + cssUrl,
      };
    }
    if (LIST_MARKER_SYMBOL_CLASS[marker]) {
      return {
        className: base + ' dg-website-block__list--custom dg-website-block__list--' + LIST_MARKER_SYMBOL_CLASS[marker],
        style: '',
      };
    }
    return { className: base, style: 'list-style-type:' + marker };
  }

  function listMarkerSelectHtml(type, marker) {
    var listType = normalizeListType(type);
    var selected = normalizeListMarker(listType, marker);
    var html = '<label class="dg-field"><span>' + dgScriptText('Auflistungszeichen') + '</span><select name="marker">';
    function addOptions(rows) {
      rows.forEach(function (option) {
        html += '<option value="' + escapeHtml(option[0]) + '"' + (option[0] === selected ? ' selected' : '') + '>' + escapeHtml(option[1]) + '</option>';
      });
    }
    if (listType === 'ol') {
      addOptions(LIST_MARKER_OL);
    } else {
      html += '<optgroup label="' + dgScriptText('Standard') + '">';
      addOptions(LIST_MARKER_UL_CSS);
      html += '</optgroup><optgroup label="' + dgScriptText('Symbole') + '">';
      addOptions(LIST_MARKER_UL_SYMBOLS);
      html += '</optgroup><optgroup label="' + dgScriptText('Medien') + '">';
      html += '<option value="image"' + (selected === 'image' ? ' selected' : '') + '>' + dgScriptText('Eigenes Bild …') + '</option>';
      html += '</optgroup>';
    }
    return html + '</select></label>';
  }

  var ADV_DISPLAY = ['block', 'inline', 'inline-block', 'flex', 'none'];
  var ADV_VISIBILITY = ['visible', 'hidden'];
  var ADV_TEXT_ALIGN = ['left', 'center', 'right', 'justify'];
  var ADV_BORDER_STYLE = ['none', 'solid', 'dashed', 'dotted'];
  var ADV_BG_SIZE = ['cover', 'contain', 'auto'];
  var ADV_BG_REPEAT = ['no-repeat', 'repeat', 'repeat-x', 'repeat-y'];
  var ADV_BG_POS = ['center', 'top', 'bottom', 'left', 'right'];
  var ADV_TEXT_DECORATION = ['none', 'underline', 'line-through', 'overline'];
  var ADV_INTERACTION_COLOR_KEYS = ['color', 'background', 'borderColor'];

  function advPickEnum(value, allowed) {
    value = String(value || '').trim();
    return allowed.indexOf(value) !== -1 ? value : '';
  }

  function advSanitizeOpacity(value) {
    value = String(value || '').trim();
    if (value === '' || isNaN(Number(value))) return '';
    var n = Number(value);
    if (n < 0 || n > 1) return '';
    return String(Math.round(n * 1000) / 1000);
  }

  function advSanitizeLength(value) {
    value = String(value || '').trim();
    if (value === '') return '';
    if (/^auto$/i.test(value)) return 'auto';
    if (value === '0') return '0';
    var parts = value.split(/\s+/);
    if (!parts.length || parts.length > 4) return '';
    var clean = [];
    for (var i = 0; i < parts.length; i++) {
      var part = parts[i];
      if (/^auto$/i.test(part)) {
        clean.push('auto');
        continue;
      }
      if (part === '0') {
        clean.push('0');
        continue;
      }
      var m = part.match(/^(-?\d+(?:\.\d+)?)(px|%|rem|em)$/i);
      if (!m) return '';
      clean.push(m[1] + m[2].toLowerCase());
    }
    return clean.join(' ');
  }

  function advSanitizeColor(value) {
    value = String(value || '').trim();
    if (!value) return '';
    if (/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/.test(value)) {
      return value.toLowerCase();
    }
    var m = value.match(/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*(0|1|0?\.\d+)\s*)?\)$/i);
    if (!m) return '';
    var r = parseInt(m[1], 10);
    var g = parseInt(m[2], 10);
    var b = parseInt(m[3], 10);
    if (r > 255 || g > 255 || b > 255) return '';
    if (m[4] != null && m[4] !== '') {
      var a = Number(m[4]);
      if (a < 0 || a > 1) return '';
      var aFmt = String(Math.round(a * 1000) / 1000);
      return 'rgba(' + r + ',' + g + ',' + b + ',' + aFmt + ')';
    }
    return 'rgb(' + r + ',' + g + ',' + b + ')';
  }

  function advSanitizeBgImageUrl(value) {
    value = String(value || '').trim();
    if (!value) return '';
    var wrapped = value.match(/^url\(\s*['"]?(.*?)['"]?\s*\)$/i);
    if (wrapped) value = String(wrapped[1] || '').trim();
    if (!value || /[\s'"<>\\]|javascript:/i.test(value) || value.length > 500) return '';
    if (value.indexOf('/media/') === 0 || value.indexOf('/app/media') === 0) return value;
    if (/^https?:\/\/[a-z0-9.-]+(?::\d+)?(?:\/\S*)?$/i.test(value)) return value;
    return '';
  }

  function advSanitizeBgSize(value) {
    value = String(value || '').trim();
    if (!value) return '';
    var lower = value.toLowerCase();
    if (ADV_BG_SIZE.indexOf(lower) !== -1) return lower;
    var parts = value.split(/\s+/);
    if (!parts.length || parts.length > 2) return '';
    var clean = [];
    for (var i = 0; i < parts.length; i++) {
      var len = advSanitizeLength(parts[i]);
      if (!len || /\s/.test(len)) return '';
      clean.push(len);
    }
    return clean.join(' ');
  }

  function advSanitizeBgPosition(value) {
    value = String(value || '').trim();
    if (!value) return '';
    var parts = value.toLowerCase().split(/\s+/);
    if (!parts.length || parts.length > 2) return '';
    var clean = [];
    for (var i = 0; i < parts.length; i++) {
      if (ADV_BG_POS.indexOf(parts[i]) !== -1) {
        clean.push(parts[i]);
        continue;
      }
      var len = advSanitizeLength(parts[i]);
      if (!len || /\s/.test(len)) return '';
      clean.push(len);
    }
    return clean.join(' ');
  }

  function advSanitizeId(value) {
    value = String(value || '').trim();
    if (!/^[A-Za-z][A-Za-z0-9_:-]*$/.test(value) || value.length > 64) return '';
    return value;
  }

  function advSanitizeClassList(value) {
    value = String(value || '').trim();
    if (!value) return '';
    var tokens = value.split(/\s+/);
    var clean = [];
    tokens.forEach(function (token) {
      if (!/^[A-Za-z_][A-Za-z0-9_-]*$/.test(token) || token.length > 40) return;
      if (clean.indexOf(token) === -1) clean.push(token);
    });
    return clean.slice(0, 8).join(' ');
  }

  function advSanitizePlain(value, maxLen) {
    value = String(value || '').replace(/<[^>]*>/g, '').replace(/[\x00-\x1F\x7F]/g, '').trim();
    if (!value) return '';
    return value.length > maxLen ? value.slice(0, maxLen) : value;
  }

  function normalizeAdvanced(raw) {
    if (!raw || typeof raw !== 'object') return {};
    var out = {};
    var displayIn = raw.display && typeof raw.display === 'object' ? raw.display : {};
    var display = {};
    var d = advPickEnum(displayIn.display, ADV_DISPLAY);
    if (d) display.display = d;
    var v = advPickEnum(displayIn.visibility, ADV_VISIBILITY);
    if (v) display.visibility = v;
    var op = advSanitizeOpacity(displayIn.opacity);
    if (op !== '') display.opacity = op;
    ['width', 'maxWidth', 'margin', 'padding'].forEach(function (key) {
      var len = advSanitizeLength(displayIn[key]);
      if (len) display[key] = len;
    });
    var ta = advPickEnum(displayIn.textAlign, ADV_TEXT_ALIGN);
    if (ta) display.textAlign = ta;
    if (Object.keys(display).length) out.display = display;

    var colorsIn = raw.colors && typeof raw.colors === 'object' ? raw.colors : {};
    var colors = {};
    ['color', 'background'].forEach(function (key) {
      var col = advSanitizeColor(colorsIn[key]);
      if (col) colors[key] = col;
    });
    var bgImg = advSanitizeBgImageUrl(colorsIn.backgroundImage);
    if (bgImg) colors.backgroundImage = bgImg;
    var bgSize = advSanitizeBgSize(colorsIn.backgroundSize);
    if (bgSize) colors.backgroundSize = bgSize;
    var bgPos = advSanitizeBgPosition(colorsIn.backgroundPosition);
    if (bgPos) colors.backgroundPosition = bgPos;
    var bgRepeat = advPickEnum(String(colorsIn.backgroundRepeat || '').toLowerCase(), ADV_BG_REPEAT);
    if (bgRepeat) colors.backgroundRepeat = bgRepeat;
    if (Object.keys(colors).length) out.colors = colors;

    var borderIn = raw.border && typeof raw.border === 'object' ? raw.border : {};
    var border = {};
    var bw = advSanitizeLength(borderIn.width);
    if (bw) border.width = bw;
    var bs = advPickEnum(borderIn.style, ADV_BORDER_STYLE);
    var bc = advSanitizeColor(borderIn.color);
    if (bs && bs !== 'none') border.style = bs;
    else if (bs === 'none' && (bw || bc)) border.style = 'none';
    if (bc) border.color = bc;
    var br = advSanitizeLength(borderIn.radius);
    if (br) border.radius = br;
    ['radiusTL', 'radiusTR', 'radiusBR', 'radiusBL'].forEach(function (rk) {
      var rv = advSanitizeLength(borderIn[rk]);
      if (rv) border[rk] = rv;
    });
    ['top', 'right', 'bottom', 'left'].forEach(function (side) {
      var sw = advSanitizeLength(borderIn[side + 'Width']);
      if (sw) border[side + 'Width'] = sw;
      var ss = advPickEnum(borderIn[side + 'Style'], ADV_BORDER_STYLE);
      var sc = advSanitizeColor(borderIn[side + 'Color']);
      if (ss && ss !== 'none') border[side + 'Style'] = ss;
      else if (ss === 'none' && (sw || sc)) border[side + 'Style'] = 'none';
      if (sc) border[side + 'Color'] = sc;
    });
    if (Object.keys(border).length) out.border = border;

    var attrsIn = raw.attrs && typeof raw.attrs === 'object' ? raw.attrs : {};
    var attrs = {};
    var id = advSanitizeId(attrsIn.id);
    if (id) attrs.id = id;
    var cls = advSanitizeClassList(attrsIn.className);
    if (cls) attrs.className = cls;
    var title = advSanitizePlain(attrsIn.title, 200);
    if (title) attrs.title = title;
    var aria = advSanitizePlain(attrsIn.ariaLabel, 200);
    if (aria) attrs.ariaLabel = aria;
    if (Object.keys(attrs).length) out.attrs = attrs;

    ['hover', 'visited'].forEach(function (state) {
      var stateIn = raw[state] && typeof raw[state] === 'object' ? raw[state] : {};
      var stateOut = {};
      ADV_INTERACTION_COLOR_KEYS.forEach(function (ck) {
        var col = advSanitizeColor(stateIn[ck]);
        if (col) stateOut[ck] = col;
      });
      var td = advPickEnum(stateIn.textDecoration, ADV_TEXT_DECORATION);
      if (td) stateOut.textDecoration = td;
      var iop = advSanitizeOpacity(stateIn.opacity);
      if (iop !== '') stateOut.opacity = iop;
      if (Object.keys(stateOut).length) out[state] = stateOut;
    });

    return out;
  }

  function hasInteractionStyles(advanced) {
    var adv = normalizeAdvanced(advanced);
    return !!(adv.hover && Object.keys(adv.hover).length) || !!(adv.visited && Object.keys(adv.visited).length);
  }

  function interactionClassName(blockId, advanced) {
    var adv = normalizeAdvanced(advanced);
    if (!hasInteractionStyles(adv)) return '';
    var id = String(blockId || '').replace(/[^A-Za-z0-9_-]/g, '');
    if (!id) {
      id = 'x' + String(JSON.stringify({ hover: adv.hover || {}, visited: adv.visited || {} }).length);
    }
    if (id.length > 40) id = id.slice(0, 40);
    return 'ws-adv-h-' + id;
  }

  function interactionDeclarations(state) {
    state = state || {};
    var parts = [];
    if (state.color) parts.push('color:' + state.color);
    if (state.background) parts.push('background-color:' + state.background);
    if (state.borderColor) parts.push('border-color:' + state.borderColor);
    if (state.textDecoration) parts.push('text-decoration:' + state.textDecoration);
    if (state.opacity != null && state.opacity !== '') parts.push('opacity:' + state.opacity);
    return parts.join(';');
  }

  function toInteractionCss(className, advanced) {
    if (!/^ws-adv-h-[A-Za-z0-9_-]+$/.test(className)) return '';
    var adv = normalizeAdvanced(advanced);
    var chunks = [];
    var hoverDecl = interactionDeclarations(adv.hover);
    var visitedDecl = interactionDeclarations(adv.visited);
    var hoverSel = '.' + className + ' a:hover,.' + className + ' .ws-btn:hover,.' + className + ' .dg-website-block__btn:hover';
    var visitedSel = '.' + className + ' a:visited,.' + className + ' .ws-btn:visited,.' + className + ' .dg-website-block__btn:visited';
    if (hoverDecl) chunks.push(hoverSel + '{' + hoverDecl + '}');
    if (visitedDecl) chunks.push(visitedSel + '{' + visitedDecl + '}');
    return chunks.join('');
  }

  function collectInteractionCss(layout) {
    var css = '';
    (layout.rows || []).forEach(function (row) {
      (row.columns || []).forEach(function (col) {
        (col.blocks || []).forEach(function (block) {
          if (!block || (block.type !== 'button' && block.type !== 'text' && block.type !== 'heading')) return;
          var cls = interactionClassName(block.id, block.advanced);
          if (cls) css += toInteractionCss(cls, block.advanced);
        });
      });
    });
    return css;
  }

  function advancedIsActive(advanced) {
    return Object.keys(normalizeAdvanced(advanced)).length > 0;
  }

  function advancedToInlineCss(advanced) {
    var adv = normalizeAdvanced(advanced);
    var parts = [];
    var display = adv.display || {};
    if (display.display) parts.push('display:' + display.display);
    if (display.visibility) parts.push('visibility:' + display.visibility);
    if (display.opacity != null && display.opacity !== '') parts.push('opacity:' + display.opacity);
    if (display.width) parts.push('width:' + display.width);
    if (display.maxWidth) parts.push('max-width:' + display.maxWidth);
    if (display.margin) parts.push('margin:' + display.margin);
    if (display.padding) parts.push('padding:' + display.padding);
    if (display.textAlign) parts.push('text-align:' + display.textAlign);
    var colors = adv.colors || {};
    if (colors.color) parts.push('color:' + colors.color);
    if (colors.background) parts.push('background-color:' + colors.background);
    if (colors.backgroundImage) parts.push('background-image:url("' + colors.backgroundImage + '")');
    if (colors.backgroundSize) parts.push('background-size:' + colors.backgroundSize);
    if (colors.backgroundPosition) parts.push('background-position:' + colors.backgroundPosition);
    if (colors.backgroundRepeat) parts.push('background-repeat:' + colors.backgroundRepeat);
    var border = adv.border || {};
    var sides = ['top', 'right', 'bottom', 'left'];
    var hasSide = false;
    sides.forEach(function (side) {
      var sw = border[side + 'Width'] || '';
      var ss = border[side + 'Style'] || '';
      var sc = border[side + 'Color'] || '';
      if (!sw && !ss && !sc) return;
      hasSide = true;
      if (ss === 'none') {
        parts.push('border-' + side + ':none');
        return;
      }
      parts.push(
        'border-' + side + ':' +
          (sw || '1px') + ' ' +
          (ss || 'solid') + ' ' +
          (sc || '#000000')
      );
    });
    if (!hasSide) {
      if (border.style === 'none') {
        parts.push('border:none');
      } else if (border.width || border.style || border.color) {
        parts.push(
          'border:' +
            (border.width || '1px') + ' ' +
            (border.style || 'solid') + ' ' +
            (border.color || '#000000')
        );
      }
    }
    var corners = [border.radiusTL || '', border.radiusTR || '', border.radiusBR || '', border.radiusBL || ''];
    var hasCorner = corners.some(function (c) { return !!c; });
    if (hasCorner) {
      parts.push(
        'border-radius:' +
          (corners[0] || '0') + ' ' +
          (corners[1] || '0') + ' ' +
          (corners[2] || '0') + ' ' +
          (corners[3] || '0')
      );
    } else if (border.radius) {
      parts.push('border-radius:' + border.radius);
    }
    return parts.join(';');
  }

  function advancedExtraClass(advanced, blockId) {
    var adv = normalizeAdvanced(advanced);
    var parts = [];
    if (adv.attrs && adv.attrs.className) parts.push(adv.attrs.className);
    var ix = interactionClassName(blockId || '', adv);
    if (ix) parts.push(ix);
    return parts.join(' ');
  }

  function advancedAttrHtml(advanced) {
    var adv = normalizeAdvanced(advanced);
    var attrs = adv.attrs || {};
    var html = '';
    if (attrs.id) html += ' id="' + escapeHtml(attrs.id) + '"';
    if (attrs.title) html += ' title="' + escapeHtml(attrs.title) + '"';
    if (attrs.ariaLabel) html += ' aria-label="' + escapeHtml(attrs.ariaLabel) + '"';
    return html;
  }

  function getAdvancedValue(advanced, group, key) {
    var adv = advanced && typeof advanced === 'object' ? advanced : {};
    var g = adv[group] && typeof adv[group] === 'object' ? adv[group] : {};
    return g[key] != null ? String(g[key]) : '';
  }

  function setAdvancedValue(block, group, key, value) {
    if (!block.advanced || typeof block.advanced !== 'object') {
      block.advanced = {};
    }
    if (!block.advanced[group] || typeof block.advanced[group] !== 'object') {
      block.advanced[group] = {};
    }
    var trimmed = String(value == null ? '' : value).trim();
    if (trimmed === '') {
      delete block.advanced[group][key];
      if (!Object.keys(block.advanced[group]).length) {
        delete block.advanced[group];
      }
    } else {
      block.advanced[group][key] = trimmed;
    }
    block.advanced = normalizeAdvanced(block.advanced);
    if (!Object.keys(block.advanced).length) {
      delete block.advanced;
    }
  }

  var advancedPopoverEl = null;
  var advancedPopoverTab = 'display';

  function closeAdvancedPopover() {
    if (!advancedPopoverEl) return;
    advancedPopoverEl.hidden = true;
    advancedPopoverEl.setAttribute('aria-hidden', 'true');
  }

  function ensureAdvancedPopover() {
    if (advancedPopoverEl) return advancedPopoverEl;
    advancedPopoverEl = document.createElement('div');
    advancedPopoverEl.id = 'dg-website-advanced-popover';
    advancedPopoverEl.className = 'dg-website-advanced-popover';
    advancedPopoverEl.hidden = true;
    advancedPopoverEl.setAttribute('role', 'dialog');
    advancedPopoverEl.setAttribute('aria-modal', 'false');
    advancedPopoverEl.setAttribute('aria-label', dgScriptText('Erweiterte Einstellungen'));
    advancedPopoverEl.setAttribute('aria-hidden', 'true');
    document.body.appendChild(advancedPopoverEl);

    advancedPopoverEl.addEventListener('click', function (event) {
      var tabBtn = event.target.closest('[data-adv-tab]');
      if (tabBtn) {
        advancedPopoverTab = tabBtn.getAttribute('data-adv-tab') || 'display';
        refreshAdvancedPopoverContent();
        return;
      }
      if (event.target.closest('[data-adv-close]')) {
        closeAdvancedPopover();
        return;
      }
      var mediaBtn = event.target.closest('[data-media-pick]');
      if (mediaBtn) {
        event.preventDefault();
        openMediaPicker(mediaBtn.getAttribute('data-media-pick') || 'src');
        return;
      }
      if (event.target.closest('[data-adv-clear-bg-image]') && selected.blockId) {
        event.preventDefault();
        var layout = parseLayout();
        var block = findBlock(layout, selected.blockId);
        if (!block) return;
        setAdvancedValue(block, 'colors', 'backgroundImage', '');
        persist(layout);
        render({ keepInspector: true });
        refreshAdvancedPopoverContent();
        syncAdvancedLivePreview(block);
      }
    });

    advancedPopoverEl.addEventListener('input', function (event) {
      var field = event.target.closest('[data-adv-group][data-adv-key]');
      if (!field || !selected.blockId) return;
      var layout = parseLayout();
      var block = findBlock(layout, selected.blockId);
      if (!block) return;
      var group = field.getAttribute('data-adv-group');
      var key = field.getAttribute('data-adv-key');
      setAdvancedValue(block, group, key, field.value);
      persist(layout);
      render({ keepInspector: true });
      updateAdvancedPreviewSwatch(block);
      updateAdvancedButtonBadge();
      syncAdvancedLivePreview(block);
      var stored = getAdvancedValue(block.advanced, group, key);
      advancedPopoverEl.querySelectorAll('[data-adv-group="' + group + '"][data-adv-key="' + key + '"]').forEach(function (el) {
        if (el === field) return;
        if (el.type === 'color') {
          el.value = stored || (key === 'background' ? '#ffffff' : '#333333');
        } else {
          el.value = stored;
        }
      });
    });

    advancedPopoverEl.addEventListener('change', function (event) {
      var field = event.target.closest('[data-adv-group][data-adv-key]');
      if (!field || !selected.blockId) return;
      var layout = parseLayout();
      var block = findBlock(layout, selected.blockId);
      if (!block) return;
      var group = field.getAttribute('data-adv-group');
      var key = field.getAttribute('data-adv-key');
      setAdvancedValue(block, group, key, field.value);
      persist(layout);
      render({ keepInspector: true });
      updateAdvancedPreviewSwatch(block);
      updateAdvancedButtonBadge();
      syncAdvancedLivePreview(block);
      var stored = getAdvancedValue(block.advanced, group, key);
      advancedPopoverEl.querySelectorAll('[data-adv-group="' + group + '"][data-adv-key="' + key + '"]').forEach(function (el) {
        if (el === field) return;
        if (el.type === 'color') {
          el.value = stored || (key === 'background' ? '#ffffff' : '#333333');
        } else {
          el.value = stored;
        }
      });
    });

    window.addEventListener('message', function (event) {
      if (event.origin !== window.location.origin) return;
      var data = event.data;
      if (!data || data.source !== 'dg-website-preview-frame') return;
      if (!advancedPopoverEl || advancedPopoverEl.hidden) return;
      var frame = advancedPopoverEl.querySelector('[data-adv-live-frame]');
      var status = advancedPopoverEl.querySelector('[data-adv-live-status]');
      if (data.type === 'advanced-preview-ready' && frame) {
        frame.setAttribute('data-ready', '1');
        if (selected.blockId) {
          var layout = parseLayout();
          var block = findBlock(layout, selected.blockId);
          if (block) syncAdvancedLivePreview(block);
        }
        return;
      }
      if (data.type === 'advanced-preview-result' && status) {
        if (data.found) {
          status.textContent = dgScriptText('Nur gewählter Block (echte Website-Styles).');
        } else {
          status.textContent = dgScriptText('Block in gespeicherter Vorschau nicht gefunden — Seite speichern.');
        }
      }
    });

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') closeAdvancedPopover();
    });

    document.addEventListener('mousedown', function (event) {
      if (!advancedPopoverEl || advancedPopoverEl.hidden) return;
      if (advancedPopoverEl.contains(event.target)) return;
      if (event.target.closest('[data-open-advanced]')) return;
      closeAdvancedPopover();
    });

    return advancedPopoverEl;
  }

  function advSelectHtml(group, key, value, options) {
    var html = '<label class="dg-field"><span>' + escapeHtml(options.label) + '</span><select data-adv-group="' +
      escapeHtml(group) + '" data-adv-key="' + escapeHtml(key) + '">';
    (options.choices || []).forEach(function (choice) {
      html += '<option value="' + escapeHtml(choice.value) + '"' +
        (String(value) === String(choice.value) ? ' selected' : '') + '>' +
        escapeHtml(choice.label) + '</option>';
    });
    html += '</select></label>';
    return html;
  }

  function advInputHtml(group, key, value, options) {
    options = options || {};
    return '<label class="dg-field"><span>' + escapeHtml(options.label || key) + '</span>' +
      '<input data-adv-group="' + escapeHtml(group) + '" data-adv-key="' + escapeHtml(key) + '"' +
      (options.type ? ' type="' + escapeHtml(options.type) + '"' : '') +
      (options.placeholder ? ' placeholder="' + escapeHtml(options.placeholder) + '"' : '') +
      (options.min != null ? ' min="' + escapeHtml(String(options.min)) + '"' : '') +
      (options.max != null ? ' max="' + escapeHtml(String(options.max)) + '"' : '') +
      (options.step != null ? ' step="' + escapeHtml(String(options.step)) + '"' : '') +
      ' value="' + escapeHtml(value || '') + '">' +
      (options.hint ? '<small class="dg-field-hint">' + escapeHtml(options.hint) + '</small>' : '') +
      '</label>';
  }

  function updateAdvancedPreviewSwatch(block) {
    if (!advancedPopoverEl) return;
    var swatch = advancedPopoverEl.querySelector('[data-adv-swatch]');
    if (!swatch) return;
    var css = advancedToInlineCss(block && block.advanced);
    swatch.setAttribute('style', css || 'background:#fff;border:1px dashed #ccc;');
    swatch.textContent = advancedIsActive(block && block.advanced) ? dgScriptText('Stil') : dgScriptText('Standard');
  }

  function getAdvancedPreviewUrl() {
    var slug = '';
    if (slugInput && slugInput.value) {
      slug = sanitizeSlug(slugInput.value);
    } else if (previewLink) {
      var path = previewLink.getAttribute('data-preview-path') || previewLink.getAttribute('href') || '';
      var m = path.match(/\/vorschau\/([a-z0-9-]+)/);
      if (m) slug = m[1];
    }
    if (!slug) return '';
    return '/vorschau/' + encodeURIComponent(slug) + '?frame=1';
  }

  function buildAdvancedPreviewPayload(block) {
    var adv = normalizeAdvanced(block && block.advanced);
    var attrs = adv.attrs || {};
    return {
      source: 'dg-website-builder',
      type: 'advanced-preview',
      blockId: block && block.id ? String(block.id) : '',
      css: advancedToInlineCss(adv),
      className: (attrs.className || ''),
      attrs: {
        id: attrs.id || '',
        title: attrs.title || '',
        ariaLabel: attrs.ariaLabel || '',
      },
    };
  }

  function syncAdvancedLivePreview(block) {
    if (!advancedPopoverEl) return;
    var frame = advancedPopoverEl.querySelector('[data-adv-live-frame]');
    var status = advancedPopoverEl.querySelector('[data-adv-live-status]');
    var url = getAdvancedPreviewUrl();
    if (!url) {
      if (status) {
        status.textContent = dgScriptText('Keine Vorschau-URL — bitte Slug setzen und Seite speichern.');
        status.hidden = false;
      }
      return;
    }
    if (!frame) return;
    if (!block || !block.id) return;

    var send = function () {
      try {
        frame.contentWindow.postMessage(buildAdvancedPreviewPayload(block), window.location.origin);
      } catch (e) { /* ignore */ }
    };

    if (frame.getAttribute('data-ready') === '1') {
      send();
      return;
    }
    // Frame noch nicht bereit: nach load senden
    frame.addEventListener('load', function onLoad() {
      frame.removeEventListener('load', onLoad);
      frame.setAttribute('data-ready', '1');
      // Bridge meldet ready — zusätzlich kurz verzögert syncen
      setTimeout(send, 50);
    }, { once: true });
  }

  function ensureAdvancedLivePreview(block) {
    if (!advancedPopoverEl) return;
    var wrap = advancedPopoverEl.querySelector('[data-adv-live-wrap]');
    if (!wrap) return;
    var url = getAdvancedPreviewUrl();
    var status = wrap.querySelector('[data-adv-live-status]');
    var frame = wrap.querySelector('[data-adv-live-frame]');
    var openLink = wrap.querySelector('[data-adv-open-preview]');

    if (!url) {
      if (frame) frame.hidden = true;
      if (status) {
        status.hidden = false;
        status.textContent = dgScriptText('Echte Website-Vorschau erst nach gesetztem Slug und Speichern.');
      }
      if (openLink) openLink.hidden = true;
      return;
    }

    if (openLink) {
      openLink.hidden = false;
      openLink.setAttribute('href', url.replace('?frame=1', '').replace('&frame=1', ''));
    }

    if (!frame) {
      frame = document.createElement('iframe');
      frame.className = 'dg-website-advanced-popover__frame';
      frame.setAttribute('data-adv-live-frame', '1');
      frame.setAttribute('title', dgScriptText('Echte Website-Vorschau'));
      frame.setAttribute('loading', 'lazy');
      wrap.appendChild(frame);
    }

    frame.hidden = false;
    if (status) {
      status.hidden = false;
      status.textContent = dgScriptText('Nur gewählter Block — Live-Styles (Texte/neue Blöcke erst nach Speichern).');
    }

    var currentSrc = frame.getAttribute('src') || '';
    if (currentSrc !== url) {
      frame.removeAttribute('data-ready');
      frame.setAttribute('src', url);
    }
    syncAdvancedLivePreview(block);
  }

  function updateAdvancedButtonBadge() {
    if (!inspector) return;
    var btn = inspector.querySelector('[data-open-advanced]');
    if (!btn || !selected.blockId) return;
    var layout = parseLayout();
    var block = findBlock(layout, selected.blockId);
    var badge = btn.querySelector('[data-adv-badge]');
    if (!badge) return;
    badge.hidden = !(block && advancedIsActive(block.advanced));
  }

  function refreshAdvancedPopoverContent() {
    if (!advancedPopoverEl || !selected.blockId) return;
    var layout = parseLayout();
    var block = findBlock(layout, selected.blockId);
    if (!block) {
      closeAdvancedPopover();
      return;
    }
    var adv = block.advanced || {};
    var tab = advancedPopoverTab;
    var tabs = [
      { id: 'display', label: dgScriptText('Anzeige') },
      { id: 'colors', label: dgScriptText('Farben') },
      { id: 'border', label: dgScriptText('Rahmen') },
      { id: 'attrs', label: dgScriptText('Attribute') },
    ];
    var blockType = block && block.type;
    var showHoverTab = blockType === 'button' || blockType === 'text' || blockType === 'heading';
    if (showHoverTab) {
      tabs.push({ id: 'hover', label: dgScriptText('Hover') });
    }
    if (tab === 'hover' && !showHoverTab) {
      tab = 'display';
      advancedPopoverTab = 'display';
    }

    if (!advancedPopoverEl.querySelector('[data-adv-shell]')) {
      advancedPopoverEl.innerHTML =
        '<div data-adv-shell="1">' +
          '<div class="dg-website-advanced-popover__head">' +
            '<strong>' + dgScriptText('Erweiterte Einstellungen') + '</strong>' +
            '<button type="button" class="dg-website-advanced-popover__close" data-adv-close aria-label="' + dgScriptText('Schließen') + '">&times;</button>' +
          '</div>' +
          '<div class="dg-website-advanced-popover__tabs" role="tablist" data-adv-tabs></div>' +
          '<div class="dg-website-advanced-popover__preview">' +
            '<div class="dg-website-advanced-popover__swatch" data-adv-swatch>' + dgScriptText('Stil') + '</div>' +
            '<div class="dg-website-advanced-popover__live" data-adv-live-wrap>' +
              '<p class="dg-field-hint" data-adv-live-status></p>' +
              '<a class="dg-website-advanced-popover__open" data-adv-open-preview href="#" target="_blank" rel="noopener">' + dgScriptText('Vorschau in neuem Tab') + '</a>' +
            '</div>' +
          '</div>' +
          '<div class="dg-website-advanced-popover__body" data-adv-body></div>' +
        '</div>';
    }

    var tabsEl = advancedPopoverEl.querySelector('[data-adv-tabs]');
    var bodyEl = advancedPopoverEl.querySelector('[data-adv-body]');
    if (tabsEl) {
      var tabsHtml = '';
      tabs.forEach(function (t) {
        tabsHtml += '<button type="button" role="tab" class="dg-website-advanced-popover__tab' +
          (t.id === tab ? ' is-active' : '') + '" data-adv-tab="' + escapeHtml(t.id) + '"' +
          ' aria-selected="' + (t.id === tab ? 'true' : 'false') + '">' + escapeHtml(t.label) + '</button>';
      });
      tabsEl.innerHTML = tabsHtml;
    }

    var html = '';
    if (tab === 'display') {
      html += advSelectHtml('display', 'display', getAdvancedValue(adv, 'display', 'display'), {
        label: dgScriptText('Display'),
        choices: [
          { value: '', label: dgScriptText('— Standard —') },
          { value: 'block', label: 'block' },
          { value: 'inline', label: 'inline' },
          { value: 'inline-block', label: 'inline-block' },
          { value: 'flex', label: 'flex' },
          { value: 'none', label: dgScriptText('none (verstecken)') },
        ],
      });
      html += advSelectHtml('display', 'visibility', getAdvancedValue(adv, 'display', 'visibility'), {
        label: dgScriptText('Sichtbarkeit'),
        choices: [
          { value: '', label: dgScriptText('— Standard —') },
          { value: 'visible', label: dgScriptText('sichtbar') },
          { value: 'hidden', label: dgScriptText('versteckt') },
        ],
      });
      html += advInputHtml('display', 'opacity', getAdvancedValue(adv, 'display', 'opacity'), {
        label: dgScriptText('Deckkraft (0–1)'), type: 'number', min: '0', max: '1', step: '0.05', placeholder: '1',
      });
      html += advInputHtml('display', 'width', getAdvancedValue(adv, 'display', 'width'), {
        label: dgScriptText('Breite'), placeholder: dgScriptText('z. B. 100% oder 320px'), hint: dgScriptText('Einheiten: px, %, rem, em, auto'),
      });
      html += advInputHtml('display', 'maxWidth', getAdvancedValue(adv, 'display', 'maxWidth'), {
        label: dgScriptText('Max. Breite'), placeholder: dgScriptText('z. B. 720px'),
      });
      html += advInputHtml('display', 'margin', getAdvancedValue(adv, 'display', 'margin'), {
        label: dgScriptText('Außenabstand'), placeholder: dgScriptText('z. B. 16px oder 8px 0'),
      });
      html += advInputHtml('display', 'padding', getAdvancedValue(adv, 'display', 'padding'), {
        label: dgScriptText('Innenabstand'), placeholder: dgScriptText('z. B. 12px'),
      });
      html += advSelectHtml('display', 'textAlign', getAdvancedValue(adv, 'display', 'textAlign'), {
        label: dgScriptText('Textausrichtung'),
        choices: [
          { value: '', label: dgScriptText('— Standard —') },
          { value: 'left', label: dgScriptText('links') },
          { value: 'center', label: dgScriptText('zentriert') },
          { value: 'right', label: dgScriptText('rechts') },
          { value: 'justify', label: dgScriptText('blocksatz') },
        ],
      });
    } else if (tab === 'colors') {
      html += advInputHtml('colors', 'color', getAdvancedValue(adv, 'colors', 'color') || '#333333', {
        label: dgScriptText('Textfarbe'), type: 'color',
      });
      html += advInputHtml('colors', 'color', getAdvancedValue(adv, 'colors', 'color'), {
        label: dgScriptText('Textfarbe (Hex / RGBA)'), placeholder: dgScriptText('#333 oder rgba(0,0,0,0.5)'),
        hint: dgScriptText('Hex (#rgb, #rrggbb, #rrggbbaa) oder rgba(r,g,b,a)'),
      });
      html += advInputHtml('colors', 'background', getAdvancedValue(adv, 'colors', 'background') || '#ffffff', {
        label: dgScriptText('Hintergrund'), type: 'color',
      });
      html += advInputHtml('colors', 'background', getAdvancedValue(adv, 'colors', 'background'), {
        label: dgScriptText('Hintergrund (Hex / RGBA)'), placeholder: dgScriptText('#fff oder rgba(255,255,255,0.8)'),
        hint: dgScriptText('Hex oder rgba — benannte Farben (red) werden verworfen'),
      });
      html += '<p class="dg-field-hint" style="margin-top:8px;font-weight:600;">' + dgScriptText('Hintergrundbild') + '</p>';
      html += advInputHtml('colors', 'backgroundImage', getAdvancedValue(adv, 'colors', 'backgroundImage'), {
        label: dgScriptText('Bild-URL'), placeholder: dgScriptText('/media/… oder https://…'),
        hint: dgScriptText('Nur /media/…, /app/media… oder http(s)-URL'),
      });
      html += '<div class="dg-website-image-tools" style="margin-bottom:10px;">' +
        '<button type="button" class="dg-button" data-media-pick="adv.backgroundImage">' + dgScriptText('Aus Mediathek') + '</button>' +
        '<button type="button" class="dg-button" data-adv-clear-bg-image style="margin-left:6px;">' + dgScriptText('Bild entfernen') + '</button>' +
        '</div>';
      html += advSelectHtml('colors', 'backgroundSize', getAdvancedValue(adv, 'colors', 'backgroundSize'), {
        label: dgScriptText('Größe'),
        choices: [
          { value: '', label: dgScriptText('— Standard —') },
          { value: 'cover', label: dgScriptText('cover (ausfüllen)') },
          { value: 'contain', label: dgScriptText('contain (einpassen)') },
          { value: 'auto', label: 'auto' },
        ],
      });
      html += advInputHtml('colors', 'backgroundSize', getAdvancedValue(adv, 'colors', 'backgroundSize'), {
        label: dgScriptText('Größe (frei)'), placeholder: dgScriptText('cover oder 100% 50%'),
        hint: dgScriptText('cover / contain / auto oder 1–2 Längen (px/%)'),
      });
      html += advSelectHtml('colors', 'backgroundPosition', getAdvancedValue(adv, 'colors', 'backgroundPosition'), {
        label: dgScriptText('Position'),
        choices: [
          { value: '', label: dgScriptText('— Standard —') },
          { value: 'center', label: 'center' },
          { value: 'top', label: 'top' },
          { value: 'bottom', label: 'bottom' },
          { value: 'left', label: 'left' },
          { value: 'right', label: 'right' },
          { value: 'center top', label: 'center top' },
          { value: 'left top', label: 'left top' },
          { value: 'right bottom', label: 'right bottom' },
        ],
      });
      html += advSelectHtml('colors', 'backgroundRepeat', getAdvancedValue(adv, 'colors', 'backgroundRepeat'), {
        label: dgScriptText('Wiederholen'),
        choices: [
          { value: '', label: dgScriptText('— Standard —') },
          { value: 'no-repeat', label: 'no-repeat' },
          { value: 'repeat', label: 'repeat' },
          { value: 'repeat-x', label: 'repeat-x' },
          { value: 'repeat-y', label: 'repeat-y' },
        ],
      });
    } else if (tab === 'border') {
      var borderStyleChoices = [
        { value: '', label: dgScriptText('— Standard —') },
        { value: 'none', label: dgScriptText('ohne') },
        { value: 'solid', label: dgScriptText('durchgezogen') },
        { value: 'dashed', label: dgScriptText('gestrichelt') },
        { value: 'dotted', label: dgScriptText('gepunktet') },
      ];
      html += '<p class="dg-field-hint">' + dgScriptText('Alle Seiten (wird ignoriert, wenn Einzel-Seiten gesetzt sind)') + '</p>';
      html += advInputHtml('border', 'width', getAdvancedValue(adv, 'border', 'width'), {
        label: dgScriptText('Stärke alle'), placeholder: '1px',
      });
      html += advSelectHtml('border', 'style', getAdvancedValue(adv, 'border', 'style'), {
        label: dgScriptText('Stil alle'), choices: borderStyleChoices,
      });
      html += advInputHtml('border', 'color', getAdvancedValue(adv, 'border', 'color'), {
        label: dgScriptText('Farbe alle (Hex / RGBA)'), placeholder: dgScriptText('#ccc oder rgba(0,0,0,0.2)'),
      });
      html += advInputHtml('border', 'radius', getAdvancedValue(adv, 'border', 'radius'), {
        label: dgScriptText('Radius alle / Shorthand'), placeholder: dgScriptText('8px oder 8px 4px'),
        hint: dgScriptText('1–4 Längen (oben-links → oben-rechts → unten-rechts → unten-links)'),
      });
      html += '<p class="dg-field-hint" style="margin-top:10px;">' + dgScriptText('Radius je Ecke (überschreibt „Radius alle“, wenn gesetzt)') + '</p>';
      html += advInputHtml('border', 'radiusTL', getAdvancedValue(adv, 'border', 'radiusTL'), {
        label: dgScriptText('Radius oben links'), placeholder: '8px',
      });
      html += advInputHtml('border', 'radiusTR', getAdvancedValue(adv, 'border', 'radiusTR'), {
        label: dgScriptText('Radius oben rechts'), placeholder: '8px',
      });
      html += advInputHtml('border', 'radiusBR', getAdvancedValue(adv, 'border', 'radiusBR'), {
        label: dgScriptText('Radius unten rechts'), placeholder: '8px',
      });
      html += advInputHtml('border', 'radiusBL', getAdvancedValue(adv, 'border', 'radiusBL'), {
        label: dgScriptText('Radius unten links'), placeholder: '8px',
      });
      [
        { side: 'top', label: dgScriptText('Oben') },
        { side: 'right', label: dgScriptText('Rechts') },
        { side: 'bottom', label: dgScriptText('Unten') },
        { side: 'left', label: dgScriptText('Links') },
      ].forEach(function (sideDef) {
        html += '<p class="dg-field-hint" style="margin-top:10px;font-weight:600;">' + dgScriptText('Seite ') + escapeHtml(sideDef.label) + '</p>';
        html += advInputHtml('border', sideDef.side + 'Width', getAdvancedValue(adv, 'border', sideDef.side + 'Width'), {
          label: dgScriptText('Stärke') + ' ' + sideDef.label, placeholder: '1px',
        });
        html += advSelectHtml('border', sideDef.side + 'Style', getAdvancedValue(adv, 'border', sideDef.side + 'Style'), {
          label: dgScriptText('Stil') + ' ' + sideDef.label, choices: borderStyleChoices,
        });
        html += advInputHtml('border', sideDef.side + 'Color', getAdvancedValue(adv, 'border', sideDef.side + 'Color'), {
          label: dgScriptText('Farbe') + ' ' + sideDef.label, placeholder: dgScriptText('#ccc oder rgba(…)'),
        });
      });
    } else if (tab === 'hover') {
      var decoChoices = [
        { value: '', label: dgScriptText('— Standard —') },
        { value: 'none', label: dgScriptText('keine') },
        { value: 'underline', label: dgScriptText('unterstrichen') },
        { value: 'line-through', label: dgScriptText('durchgestrichen') },
        { value: 'overline', label: dgScriptText('überstrichen') },
      ];
      html += '<p class="dg-field-hint">' + dgScriptText('Wirkt auf Buttons und Links im Block (nicht auf den ganzen Wrapper).') + '</p>';
      html += '<p class="dg-field-hint" style="margin-top:8px;font-weight:600;">' + dgScriptText('Hover') + '</p>';
      html += advInputHtml('hover', 'color', getAdvancedValue(adv, 'hover', 'color') || '#0066cc', {
        label: dgScriptText('Textfarbe'), type: 'color',
      });
      html += advInputHtml('hover', 'color', getAdvancedValue(adv, 'hover', 'color'), {
        label: dgScriptText('Textfarbe (Hex / RGBA)'), placeholder: dgScriptText('#06c oder rgba(…)'),
      });
      html += advInputHtml('hover', 'background', getAdvancedValue(adv, 'hover', 'background') || '#ffffff', {
        label: dgScriptText('Hintergrund'), type: 'color',
      });
      html += advInputHtml('hover', 'background', getAdvancedValue(adv, 'hover', 'background'), {
        label: dgScriptText('Hintergrund (Hex / RGBA)'), placeholder: dgScriptText('#fff oder rgba(…)'),
      });
      html += advInputHtml('hover', 'borderColor', getAdvancedValue(adv, 'hover', 'borderColor'), {
        label: dgScriptText('Rahmenfarbe'), placeholder: dgScriptText('#ccc oder rgba(…)'),
      });
      html += advSelectHtml('hover', 'textDecoration', getAdvancedValue(adv, 'hover', 'textDecoration'), {
        label: dgScriptText('Textverzierung'), choices: decoChoices,
      });
      html += advInputHtml('hover', 'opacity', getAdvancedValue(adv, 'hover', 'opacity'), {
        label: dgScriptText('Deckkraft (0–1)'), type: 'number', min: '0', max: '1', step: '0.05', placeholder: '1',
      });
      html += '<p class="dg-field-hint" style="margin-top:12px;font-weight:600;">' + dgScriptText('Visited (besuchter Link)') + '</p>';
      html += advInputHtml('visited', 'color', getAdvancedValue(adv, 'visited', 'color') || '#551a8b', {
        label: dgScriptText('Textfarbe'), type: 'color',
      });
      html += advInputHtml('visited', 'color', getAdvancedValue(adv, 'visited', 'color'), {
        label: dgScriptText('Textfarbe (Hex / RGBA)'), placeholder: '#551a8b',
      });
      html += advInputHtml('visited', 'background', getAdvancedValue(adv, 'visited', 'background'), {
        label: dgScriptText('Hintergrund (Hex / RGBA)'), placeholder: dgScriptText('#fff oder rgba(…)'),
      });
      html += advInputHtml('visited', 'borderColor', getAdvancedValue(adv, 'visited', 'borderColor'), {
        label: dgScriptText('Rahmenfarbe'), placeholder: '#ccc',
      });
      html += advSelectHtml('visited', 'textDecoration', getAdvancedValue(adv, 'visited', 'textDecoration'), {
        label: dgScriptText('Textverzierung'), choices: decoChoices,
      });
      html += advInputHtml('visited', 'opacity', getAdvancedValue(adv, 'visited', 'opacity'), {
        label: dgScriptText('Deckkraft (0–1)'), type: 'number', min: '0', max: '1', step: '0.05', placeholder: '1',
      });
    } else {
      html += advInputHtml('attrs', 'id', getAdvancedValue(adv, 'attrs', 'id'), {
        label: dgScriptText('HTML-ID'), placeholder: 'mein-block', hint: dgScriptText('Buchstabe am Anfang, dann Buchstaben/Zahlen/_/-/:'),
      });
      html += advInputHtml('attrs', 'className', getAdvancedValue(adv, 'attrs', 'className'), {
        label: dgScriptText('CSS-Klassen'), placeholder: 'mein-block highlight', hint: dgScriptText('Nur sichere Klassen-Namen, leerzeichengetrennt'),
      });
      html += advInputHtml('attrs', 'title', getAdvancedValue(adv, 'attrs', 'title'), {
        label: 'title', placeholder: dgScriptText('Hinweistext'),
      });
      html += advInputHtml('attrs', 'ariaLabel', getAdvancedValue(adv, 'attrs', 'ariaLabel'), {
        label: 'aria-label', placeholder: dgScriptText('Barrierefreier Name'),
      });
    }

    if (bodyEl) bodyEl.innerHTML = html;
    updateAdvancedPreviewSwatch(block);
    ensureAdvancedLivePreview(block);
  }

  function openAdvancedPopover(anchor) {
    var pop = ensureAdvancedPopover();
    advancedPopoverTab = 'display';
    refreshAdvancedPopoverContent();
    pop.hidden = false;
    pop.setAttribute('aria-hidden', 'false');
    var rect = anchor.getBoundingClientRect();
    var width = Math.min(380, window.innerWidth - 24);
    var left = Math.min(window.innerWidth - width - 12, Math.max(12, rect.left + rect.width - width));
    var top = rect.bottom + 8;
    if (top + 460 > window.innerHeight) {
      top = Math.max(12, rect.top - 8 - Math.min(460, window.innerHeight - 24));
    }
    pop.style.width = width + 'px';
    pop.style.left = left + 'px';
    pop.style.top = top + 'px';
  }

  function advancedButtonHtml(block) {
    var active = advancedIsActive(block && block.advanced);
    return '<div class="dg-form-actions dg-website-inspector-actions" style="margin-top:4px;padding-top:8px;">' +
      '<button type="button" class="dg-button" data-open-advanced>' +
      dgScriptText('Erweiterte Einstellungen') +
      '<span class="dg-website-advanced-badge" data-adv-badge' + (active ? '' : ' hidden') + '>' + dgScriptText('aktiv') + '</span>' +
      '</button></div>';
  }

  function embedUrl(url) {
    url = String(url || '').trim();
    var m;
    m = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([\w-]+)/);
    if (m) return 'https://www.youtube-nocookie.com/embed/' + m[1];
    m = url.match(/vimeo\.com\/(\d+)/);
    if (m) return 'https://player.vimeo.com/video/' + m[1];
    return '';
  }

  function sanitizeSlug(value) {
    return String(value || '')
      .toLowerCase()
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '');
  }

  function updatePreviewLink() {
    if (!previewLink || !slugInput) return;
    var slug = sanitizeSlug(slugInput.value);
    if (!slug) {
      previewLink.setAttribute('href', '#');
      previewLink.setAttribute('aria-disabled', 'true');
      return;
    }
    var path = '/vorschau/' + slug;
    previewLink.setAttribute('href', path);
    previewLink.setAttribute('data-preview-path', path);
    previewLink.removeAttribute('aria-disabled');
  }

  function plusBtn(side, attrs) {
    return '<button type="button" class="dg-website-plus dg-website-plus--' + side + '" ' + attrs + ' title="' + dgScriptText('Hier einfügen') + '" aria-label="' + dgScriptText('Hier einfügen') + '">+</button>';
  }

  function pickerMenuHtml() {
    return '<div class="dg-website-insert-menu" data-insert-menu hidden>' +
      blockTypes.map(function (type) {
        return '<button type="button" class="dg-website-insert-menu__item" data-insert-type="' + escapeHtml(type) + '">' +
          escapeHtml(typeLabels[type]) + '</button>';
      }).join('') +
      '</div>';
  }

  function renderBlock(block) {
    var isSelected = selected.blockId === block.id;
    var selectedClass = isSelected ? ' is-selected' : '';
    var extraClass = advancedExtraClass(block.advanced, block.id);
    if (extraClass) selectedClass += ' ' + extraClass;
    var styleCss = advancedToInlineCss(block.advanced);
    var attrHtml = advancedAttrHtml(block.advanced);
    var html = '<div class="dg-website-block' + selectedClass + '" data-block-id="' + escapeHtml(block.id) + '"' +
      (styleCss ? ' style="' + escapeHtml(styleCss) + '"' : '') +
      attrHtml + '>';

    if (!readOnly && isSelected) {
      html += '<div class="dg-website-plus-wrap" data-plus-wrap>';
      html += plusBtn('top', 'data-insert-at="block-before" data-block-id="' + escapeHtml(block.id) + '"');
      html += plusBtn('bottom', 'data-insert-at="block-after" data-block-id="' + escapeHtml(block.id) + '"');
      html += plusBtn('left', 'data-insert-at="col-before" data-block-id="' + escapeHtml(block.id) + '"');
      html += plusBtn('right', 'data-insert-at="col-after" data-block-id="' + escapeHtml(block.id) + '"');
      html += pickerMenuHtml();
      html += '</div>';
    }

    switch (block.type) {
      case 'heading':
        var level = normalizeHeadingLevel(block.level);
        var headingStyle = headingFontSizeStyle(block);
        html += '<p class="dg-website-block__heading dg-website-block__heading--' + level + '"' +
          (headingStyle ? ' style="' + escapeHtml(headingStyle) + '"' : '') + '>' +
          (renderInlineMarkupHtml(block.text) || '<span class="dg-field-hint">' + dgScriptText('Überschrift') + '</span>') + '</p>';
        break;
      case 'list':
        var listType = normalizeListType(block.list_type);
        var listPresent = listMarkerPresentation(listType, block.marker, block.marker_image);
        var entries = listItems(block.items);
        if (entries.length) {
          html += '<' + listType + ' class="' + escapeHtml(listPresent.className) + '"';
          if (listPresent.style) {
            html += ' style="' + escapeHtml(listPresent.style) + '"';
          }
          html += '>';
          entries.forEach(function (entry) {
            html += '<li>' + renderInlineMarkupHtml(entry) + '</li>';
          });
          html += '</' + listType + '>';
        } else {
          html += '<div class="dg-website-block__image-placeholder">' + dgScriptText('Liste — Einträge rechts zeilenweise pflegen') + '</div>';
        }
        break;
      case 'image':
        html += block.src
          ? '<img class="dg-website-block__image" src="' + escapeHtml(block.src) + '" alt="' + escapeHtml(block.alt) + '">'
          : '<div class="dg-website-block__image-placeholder">' + dgScriptText('Bild — Mediathek, URL oder Upload rechts') + '</div>';
        break;
      case 'button':
        var btnPending = !!block.pending || !String(block.url || '').trim() || String(block.url || '') === '#' || String(block.url || '').toLowerCase() === 'pending';
        html += '<span class="dg-website-block__btn"' + (btnPending ? ' style="opacity:0.45;border-style:dashed;" title="' + dgScriptText('Öffentlich unsichtbar (kein Link)') + '"' : '') + '>'
          + escapeHtml(block.label || block.text || dgScriptText('Button'))
          + (btnPending ? ' ' + dgScriptText('· versteckt') : '')
          + '</span>';
        break;
      case 'spacer':
        html += '<div class="dg-website-block__spacer" style="height:' + (parseInt(block.height, 10) || 24) + 'px"></div>';
        break;
      case 'video':
        if ((block.label || '').trim()) {
          html += '<p class="dg-website-block__video-label" style="font-weight:600;margin:0 0 6px;">' + escapeHtml(block.label) + '</p>';
        }
        var vUrl = String(block.url || '').trim();
        var isMp4 = /\.mp4(\?|$)/i.test(vUrl) || vUrl.indexOf('/media/') === 0 || vUrl.indexOf('/app/media') === 0;
        if (isMp4 && vUrl) {
          html += '<div class="dg-website-block__video"><video controls playsinline style="width:100%;max-width:100%;border-radius:6px;background:#111;" src="' + escapeHtml(vUrl) + '"></video></div>';
        } else {
          var embed = embedUrl(block.url);
          html += embed
            ? '<div class="dg-website-block__video"><iframe src="' + escapeHtml(embed) + '" frameborder="0" allowfullscreen style="width:100%;aspect-ratio:16/9;border-radius:6px;"></iframe></div>'
            : '<div class="dg-website-block__image-placeholder">' + dgScriptText('Video — aus Videobibliothek wählen oder URL eintragen') + '</div>';
        }
        if ((block.caption || '').trim()) {
          html += '<p class="dg-field-hint" style="margin-top:6px;">' + escapeHtml(block.caption) + '</p>';
        }
        break;
      case 'online_booking':
        html += '<div class="dg-website-block__booking-preview" style="padding:16px;background:#f0f4f8;border:2px dashed #94a3b8;border-radius:8px;text-align:center;">'
          + '<strong>' + dgScriptText('Online-Terminbuchung') + '</strong><br>'
          + '<span style="color:#64748b;font-size:0.9em;">' + dgScriptText('Leistung · Termin · Kontakt — live auf der Website') + '</span></div>';
        break;
      case 'price_list':
        html += '<div class="dg-website-block__booking-preview" style="padding:16px;background:#f0f4f8;border:2px dashed #94a3b8;border-radius:8px;text-align:center;">'
          + '<strong>' + dgScriptText('Preisliste (live)') + '</strong><br>'
          + '<span style="color:#64748b;font-size:0.9em;">' + dgScriptText('Artikel &amp; Leistungen aus dem CRM — gruppiert nach Bereich') + '</span></div>';
        break;
      case 'divider':
        var style = block.style || 'solid';
        var color = block.color || '#ddd';
        html += '<hr class="dg-website-block__divider" style="border:none;border-top:2px ' + escapeHtml(style) + ' ' + escapeHtml(color) + ';margin:8px 0;">';
        break;
      case 'html':
        html += block.code
          ? '<div class="dg-website-block__html-preview" style="padding:8px;background:#f8f8f8;border:1px dashed #ccc;border-radius:4px;font-size:0.85em;font-family:monospace;white-space:pre-wrap;">' + escapeHtml(block.code).substring(0, 200) + '</div>'
          : '<div class="dg-website-block__image-placeholder">' + dgScriptText('HTML — Code rechts eingeben') + '</div>';
        break;
      case 'contact':
        html += '<div class="dg-website-block__contact-preview" style="padding:12px;background:#f5f5f5;border:1px solid #ddd;border-radius:6px;text-align:center;color:#888;">'
          + dgScriptText('Altes Kontaktformular — beim Speichern → Formular') + (block.email ? ' (' + escapeHtml(block.email) + ')' : '') + '</div>';
        break;
      case 'form':
        html += '<div class="dg-website-block__contact-preview" style="padding:12px;background:#f5f5f5;border:1px solid #ddd;border-radius:6px;text-align:center;color:#888;">'
          + dgScriptText('Formular') + (block.form_id ? ' #' + escapeHtml(String(block.form_id)) : ' ' + dgScriptText('— bitte rechts auswählen')) + '</div>';
        break;
      case 'gallery':
        var imgs = block.images || [];
        html += '<div class="dg-website-block__gallery" style="display:flex;gap:4px;flex-wrap:wrap;">';
        if (imgs.length) {
          imgs.forEach(function (img) {
            html += '<img src="' + escapeHtml(img.src) + '" alt="' + escapeHtml(img.alt || '') + '" style="width:80px;height:60px;object-fit:cover;border-radius:4px;">';
          });
        } else {
          html += '<div class="dg-website-block__image-placeholder" style="width:100%;">' + dgScriptText('Galerie — Bilder rechts hinzufügen') + '</div>';
        }
        html += '</div>';
        break;
      default:
        var textHtml = renderInlineMarkupHtml(block.text) || '<span class="dg-field-hint">' + dgScriptText('Text') + '</span>';
        if (block.quote) {
          html += '<blockquote class="dg-website-block__quote">' + textHtml + '</blockquote>';
        } else {
          html += '<p class="dg-website-block__text">' + textHtml + '</p>';
        }
    }
    return html + '</div>';
  }

  function render(options) {
    var layout = parseLayout();
    if (!layout.rows.length) {
      canvas.innerHTML = '<div class="dg-website-canvas-empty">' + dgScriptText('Noch keine Zeile. Links unter „Zeile“ eine Spaltenanzahl wählen — oder hier starten.') + '</div>';
    } else {
      var ixCss = collectInteractionCss(layout);
      canvas.innerHTML = (ixCss ? '<style data-ws-adv-ix>' + ixCss + '</style>' : '') + layout.rows.map(function (row, rowIndex) {
        var rowHtml = '';
        if (!readOnly && rowIndex === 0) {
          rowHtml += '<div class="dg-website-row-gap">' +
            plusBtn('row', 'data-insert-at="row-before" data-row-id="' + escapeHtml(row.id) + '"') +
            '</div>';
        }
        rowHtml += '<div class="dg-website-row" data-row-id="' + escapeHtml(row.id) + '">' +
          (row.columns || []).map(function (col) {
            var colSelected = selected.colId === col.id && !selected.blockId;
            var selectedClass = colSelected ? ' is-selected' : '';
            var blocks = col.blocks || [];
            var inner = blocks.length
              ? blocks.map(renderBlock).join('')
              : '<p class="dg-website-col__hint">' + dgScriptText('Leere Spalte — Block links wählen oder + nutzen') + '</p>';
            var colHtml = '<div class="dg-website-col' + selectedClass + '" data-col-id="' + escapeHtml(col.id) + '" style="flex:' + (col.width || 12) + '">';
            if (!readOnly && colSelected) {
              colHtml += '<div class="dg-website-plus-wrap dg-website-plus-wrap--col" data-plus-wrap>';
              colHtml += plusBtn('top', 'data-insert-at="row-before" data-row-id="' + escapeHtml(row.id) + '"');
              colHtml += plusBtn('bottom', 'data-insert-at="row-after" data-row-id="' + escapeHtml(row.id) + '"');
              colHtml += plusBtn('left', 'data-insert-at="col-before" data-col-id="' + escapeHtml(col.id) + '"');
              colHtml += plusBtn('right', 'data-insert-at="col-after" data-col-id="' + escapeHtml(col.id) + '"');
              colHtml += plusBtn('center', 'data-insert-at="block-into" data-col-id="' + escapeHtml(col.id) + '"');
              colHtml += pickerMenuHtml();
              colHtml += '</div>';
            }
            colHtml += inner + '</div>';
            return colHtml;
          }).join('') +
          '</div>';
        rowHtml += '<div class="dg-website-row-gap">' +
          (!readOnly
            ? plusBtn('row', 'data-insert-at="row-after" data-row-id="' + escapeHtml(row.id) + '"')
            : '') +
          '</div>';
        return rowHtml;
      }).join('');
    }
    applyPageStylePreview(layout);
    if (!(options && options.keepInspector)) {
      renderInspector();
    }
    updatePaletteHint();
  }

  function updatePaletteHint() {
    var hint = builder.querySelector('[data-palette-hint]');
    if (!hint) return;
    if (pendingInsert) {
      hint.textContent = dgScriptText('Einfügestelle aktiv — jetzt links einen Blocktyp wählen.');
      return;
    }
    if (selected.blockId) {
      hint.textContent = dgScriptText('Block markiert: Plus-Zeichen nutzen oder Block links wählen (wird darunter eingefügt).');
      return;
    }
    if (selected.colId) {
      hint.textContent = dgScriptText('Spalte markiert: Block links wählen oder Plus in der Mitte.');
      return;
    }
    hint.textContent = dgScriptText('Spalte oder Block in der Vorschau anklicken, dann Block wählen — oder Plus-Zeichen nutzen.');
  }

  function fieldHtml(label, name, value, extra) {
    extra = extra || '';
    return '<label class="dg-field"><span>' + escapeHtml(label) + '</span>' +
      '<input name="' + escapeHtml(name) + '" value="' + escapeHtml(value || '') + '" ' + extra + '>' +
      '</label>';
  }

  function textareaHtml(label, name, value, rows) {
    return '<label class="dg-field"><span>' + escapeHtml(label) + '</span>' +
      '<textarea name="' + escapeHtml(name) + '" rows="' + (rows || 4) + '">' + escapeHtml(value) + '</textarea></label>';
  }

  /** Kuratierte Zeichen für Inspector (W3) — eingefügt als Unicode, nicht als Entity-Markup. */
  var CHAR_PICKER_GROUPS = [
    {
      id: 'symbols',
      label: dgScriptText('HTML-Symbole'),
      chars: [
        '©', '®', '™', '€', '£', '¥', '§', '¶', '†', '‡', '•', '…', '–', '—',
        '′', '″', '°', '±', '×', '÷', '≠', '≤', '≥', '∞', '≈', '√', '∑',
        '←', '→', '↑', '↓', '↔', '★', '☆', '♥', '♠', '♣', '♦', '✓', '✗',
      ],
    },
    {
      id: 'entities',
      label: dgScriptText('Sonderzeichen'),
      chars: [
        '«', '»', '‹', '›', '„', '“', '”', '‘', '’', '‚', '‛',
        '¡', '¿', '¢', '¤', '¦', '¨', '´', '¸', '¯', '¬',
        'ª', 'º', 'æ', 'Æ', 'œ', 'Œ', 'ß', 'ø', 'Ø', 'å', 'Å',
      ],
    },
    {
      id: 'emoji',
      label: dgScriptText('Emojis'),
      chars: [
        '😀', '😊', '🙂', '😉', '👍', '👋', '🙏', '💪',
        '✅', '❌', '⚠️', '❗', '❓', 'ℹ️', '💡', '📌',
        '📞', '✉️', '📍', '🏠', '⭐', '❤️', '🔥', '🎉', '🚀', '🛒',
      ],
    },
  ];

  var charPickerState = { fieldName: 'text', start: 0, end: 0 };

  function charPickerToolbarHtml(fieldName) {
    var html = '<div class="dg-website-char-picker" data-char-picker-for="' + escapeHtml(fieldName) + '">' +
      '<button type="button" class="dg-button dg-website-char-picker__btn" data-char-picker-toggle title="' + dgScriptText('Zeichen einfügen') + '" aria-expanded="false" aria-haspopup="true">Ω</button>' +
      '<div class="dg-website-char-picker__menu" data-char-picker-menu hidden>';
    CHAR_PICKER_GROUPS.forEach(function (group) {
      html += '<div class="dg-website-char-picker__group">' +
        '<div class="dg-website-char-picker__group-label">' + escapeHtml(group.label) + '</div>' +
        '<div class="dg-website-char-picker__grid">';
      group.chars.forEach(function (ch) {
        html += '<button type="button" class="dg-website-char-picker__char" data-char-insert="' +
          escapeHtml(ch) + '" title="' + escapeHtml(ch) + '">' + escapeHtml(ch) + '</button>';
      });
      html += '</div></div>';
    });
    html += '</div></div>';
    return html;
  }

  function isSafeContentHref(url) {
    url = String(url || '').trim();
    if (!url) return false;
    if (/^https?:\/\//i.test(url)) return true;
    if (/^mailto:[^\s<>"']+$/i.test(url)) return true;
    if (url.charAt(0) === '/' && url.charAt(1) !== '/') return true;
    return false;
  }

  /** Canvas-Vorschau: gleiche Marker wie WebsiteContent (W4). */
  function renderInlineMarkupHtml(text) {
    text = String(text || '');
    if (!text) return '';
    var out = '';
    var re = /\*\*(.+?)\*\*|\[([^\[\]]+)\]\(([^)]+)\)/g;
    var last = 0;
    var m;
    while ((m = re.exec(text)) !== null) {
      if (m.index > last) out += escapeHtml(text.slice(last, m.index));
      if (m[1] != null) {
        out += '<strong>' + escapeHtml(m[1]) + '</strong>';
      } else if (m[2] != null) {
        var href = String(m[3] || '').trim();
        if (isSafeContentHref(href)) {
          out += '<a href="' + escapeHtml(href) + '">' + escapeHtml(m[2]) + '</a>';
        } else {
          out += escapeHtml(m[2]);
        }
      } else {
        out += escapeHtml(m[0]);
      }
      last = m.index + m[0].length;
    }
    if (last < text.length) out += escapeHtml(text.slice(last));
    return out;
  }

  function formatToolbarHtml(fieldName) {
    return '<div class="dg-website-format-toolbar" data-format-for="' + escapeHtml(fieldName) + '">' +
      '<button type="button" class="dg-button dg-website-format-toolbar__btn" data-format-bold title="' + dgScriptText('Fett (**…**)') + '" aria-label="' + dgScriptText('Fett') + '"><strong>B</strong></button>' +
      '<button type="button" class="dg-button dg-website-format-toolbar__btn" data-format-link title="' + dgScriptText('Link ([Text](URL))') + '" aria-label="' + dgScriptText('Link') + '">' + dgScriptText('Link') + '</button>' +
      '</div>';
  }

  function textFieldWithCharPicker(label, name, value, options) {
    options = options || {};
    var field = options.textarea
      ? textareaHtml(label, name, value, options.rows || 6)
      : fieldHtml(label, name, value, options.extra || '');
    return '<div class="dg-website-char-field">' +
      '<div class="dg-website-char-field__toolbar">' +
      '<span class="dg-website-char-field__toolbar-label">' + dgScriptText('Format') + '</span>' +
      formatToolbarHtml(name) +
      '<span class="dg-website-char-field__toolbar-label">' + dgScriptText('Zeichen') + '</span>' +
      charPickerToolbarHtml(name) +
      '</div>' +
      field +
      '</div>';
  }

  function wrapSelectionWithMarkers(fieldName, before, after, placeholder) {
    if (!inspector || !selected.blockId) return;
    var field = inspector.querySelector('input[name="' + fieldName + '"], textarea[name="' + fieldName + '"]');
    if (!field) return;
    rememberCharPickerSelection(field);
    var value = String(field.value || '');
    var start = charPickerState.start;
    var end = charPickerState.end;
    if (start < 0) start = 0;
    if (end < start) end = start;
    if (start > value.length) start = value.length;
    if (end > value.length) end = value.length;
    var selectedText = value.slice(start, end);
    if (!selectedText) selectedText = placeholder || '';
    var insert = before + selectedText + after;
    field.value = value.slice(0, start) + insert + value.slice(end);
    var selStart = start + before.length;
    var selEnd = selStart + selectedText.length;
    try {
      field.focus();
      field.setSelectionRange(selStart, selEnd);
    } catch (e) { /* ignore */ }
    charPickerState.fieldName = fieldName;
    charPickerState.start = selStart;
    charPickerState.end = selEnd;
    field.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function applyFormatBold(fieldName) {
    wrapSelectionWithMarkers(fieldName, '**', '**', 'fett');
  }

  function applyFormatLink(fieldName) {
    if (!inspector || !selected.blockId) return;
    var field = inspector.querySelector('input[name="' + fieldName + '"], textarea[name="' + fieldName + '"]');
    if (!field) return;
    rememberCharPickerSelection(field);
    var url = window.prompt(dgScriptText('Link-URL (https://, mailto: oder /pfad):'), 'https://');
    if (url == null) return;
    url = String(url).trim();
    if (!isSafeContentHref(url)) {
      window.alert(dgScriptText('Nur http(s)://, mailto: oder relative Pfade ab / sind erlaubt.'));
      return;
    }
    var value = String(field.value || '');
    var start = charPickerState.start;
    var end = charPickerState.end;
    var label = value.slice(start, end) || 'Linktext';
    var insert = '[' + label + '](' + url + ')';
    field.value = value.slice(0, start) + insert + value.slice(end);
    var caret = start + insert.length;
    try {
      field.focus();
      field.setSelectionRange(caret, caret);
    } catch (e) { /* ignore */ }
    charPickerState.fieldName = fieldName;
    charPickerState.start = caret;
    charPickerState.end = caret;
    field.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function rememberCharPickerSelection(field) {
    if (!field || !field.name) return;
    if (!(field.tagName === 'INPUT' || field.tagName === 'TEXTAREA')) return;
    charPickerState.fieldName = field.name;
    try {
      charPickerState.start = field.selectionStart != null ? field.selectionStart : field.value.length;
      charPickerState.end = field.selectionEnd != null ? field.selectionEnd : field.value.length;
    } catch (e) {
      charPickerState.start = field.value.length;
      charPickerState.end = field.value.length;
    }
  }

  function insertCharAtCursor(ch) {
    if (!inspector || !selected.blockId) return;
    var name = charPickerState.fieldName || 'text';
    var field = inspector.querySelector('input[name="' + name + '"], textarea[name="' + name + '"]');
    if (!field) return;
    var value = String(field.value || '');
    var start = charPickerState.start;
    var end = charPickerState.end;
    if (start < 0) start = 0;
    if (end < start) end = start;
    if (start > value.length) start = value.length;
    if (end > value.length) end = value.length;
    field.value = value.slice(0, start) + ch + value.slice(end);
    var caret = start + ch.length;
    try {
      field.focus();
      field.setSelectionRange(caret, caret);
    } catch (e) { /* ignore */ }
    charPickerState.start = caret;
    charPickerState.end = caret;
    field.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function closeAllCharPickerMenus() {
    if (!inspector) return;
    inspector.querySelectorAll('[data-char-picker-menu]').forEach(function (menu) {
      menu.hidden = true;
    });
    inspector.querySelectorAll('[data-char-picker-toggle]').forEach(function (btn) {
      btn.setAttribute('aria-expanded', 'false');
    });
  }

  function moveButtons() {
    return '<div class="dg-form-actions dg-website-inspector-actions" style="margin-bottom:8px;">' +
      '<button type="button" class="dg-button" data-move-block="up" title="' + dgScriptText('Nach oben') + '">↑</button>' +
      '<button type="button" class="dg-button" data-move-block="down" title="' + dgScriptText('Nach unten') + '">↓</button>' +
      '</div>';
  }

  function imageUploadHtml(name) {
    return '<div class="dg-website-image-tools">' +
      '<label class="dg-field"><span>' + dgScriptText('Bild hochladen') + '</span>' +
      '<input type="file" accept="image/*" data-upload-image="' + escapeHtml(name) + '" style="font-size:0.9rem;">' +
      '</label>' +
      '<button type="button" class="dg-button" data-media-pick="' + escapeHtml(name) + '">' + dgScriptText('Aus Mediathek') + '</button>' +
      '</div>';
  }

  function videoPickerHtml(name) {
    return '<div class="dg-website-image-tools">' +
      '<button type="button" class="dg-button" data-video-pick="' + escapeHtml(name) + '">' + dgScriptText('Aus Videobibliothek') + '</button>' +
      '</div>';
  }

  function applyImageSelection(targetField, item) {
    var layout = parseLayout();
    var url = item.url || '';
    var alt = item.alt_text || item.title || '';

    if (targetField === 'page_style.page.backgroundImage' || targetField === 'page_style.content.backgroundImage') {
      var psTarget = targetField === 'page_style.page.backgroundImage' ? 'page' : 'content';
      setPageStyleValue(layout, psTarget, 'backgroundImage', url);
      if (!getPageStyleValue(layout, psTarget, 'backgroundSize')) {
        setPageStyleValue(layout, psTarget, 'backgroundSize', 'cover');
      }
      if (!getPageStyleValue(layout, psTarget, 'backgroundRepeat')) {
        setPageStyleValue(layout, psTarget, 'backgroundRepeat', 'no-repeat');
      }
      if (!getPageStyleValue(layout, psTarget, 'backgroundPosition')) {
        setPageStyleValue(layout, psTarget, 'backgroundPosition', 'center');
      }
      persist(layout);
      render();
      return;
    }

    var block = findBlock(layout, selected.blockId);
    if (!block) return;
    if (targetField === 'gallery_add') {
      block.images = block.images || [];
      block.images.push({ src: url, alt: alt });
    } else if (targetField === 'adv.backgroundImage') {
      setAdvancedValue(block, 'colors', 'backgroundImage', url);
      if (!getAdvancedValue(block.advanced, 'colors', 'backgroundSize')) {
        setAdvancedValue(block, 'colors', 'backgroundSize', 'cover');
      }
      if (!getAdvancedValue(block.advanced, 'colors', 'backgroundRepeat')) {
        setAdvancedValue(block, 'colors', 'backgroundRepeat', 'no-repeat');
      }
      if (!getAdvancedValue(block.advanced, 'colors', 'backgroundPosition')) {
        setAdvancedValue(block, 'colors', 'backgroundPosition', 'center');
      }
    } else {
      block[targetField] = url;
      if (targetField === 'src' && alt && !(block.alt || '').trim()) {
        block.alt = alt;
      }
    }
    persist(layout);
    if (targetField === 'adv.backgroundImage') {
      render({ keepInspector: true });
      if (advancedPopoverEl && !advancedPopoverEl.hidden) {
        refreshAdvancedPopoverContent();
        syncAdvancedLivePreview(block);
      }
    } else {
      render();
    }
  }

  function ensureMediaPicker() {
    var modal = document.getElementById('dg-website-media-picker');
    if (modal) return modal;

    modal = document.createElement('div');
    modal.id = 'dg-website-media-picker';
    modal.className = 'dg-modal';
    modal.hidden = true;
    modal.setAttribute('aria-hidden', 'true');
    modal.innerHTML =
      '<div class="dg-modal__backdrop" data-media-picker-close></div>' +
      '<div class="dg-modal__dialog dg-website-media-picker__dialog" role="dialog" aria-modal="true" aria-labelledby="dg-website-media-picker-title">' +
        '<header class="dg-modal__head">' +
          '<h2 id="dg-website-media-picker-title">' + dgScriptText('Mediathek') + '</h2>' +
          '<button type="button" class="dg-modal__close" data-media-picker-close aria-label="' + dgScriptText('Schließen') + '">&times;</button>' +
        '</header>' +
        '<div class="dg-website-media-picker__toolbar">' +
          '<label class="dg-field dg-website-media-picker__search"><span class="dg-visually-hidden">' + dgScriptText('Suchen') + '</span>' +
            '<input type="search" placeholder="' + dgScriptText('Suchen …') + '" data-media-picker-search>' +
          '</label>' +
          '<a class="dg-button" href="/app?page=bilder" target="_blank" rel="noopener">' + dgScriptText('Zur Media-Bibliothek') + '</a>' +
        '</div>' +
        '<div class="dg-website-media-picker__body" data-media-picker-body>' +
          '<p class="dg-field-hint">' + dgScriptText('Lade Mediathek …') + '</p>' +
        '</div>' +
        '<footer class="dg-modal__foot">' +
          '<button type="button" class="dg-button" data-media-picker-close>' + dgScriptText('Abbrechen') + '</button>' +
        '</footer>' +
      '</div>';
    document.body.appendChild(modal);

    modal.addEventListener('click', function (event) {
      if (event.target.closest('[data-media-picker-close]')) {
        closeMediaPicker();
        return;
      }
      var pick = event.target.closest('[data-media-pick-id]');
      if (!pick) return;
      var mediaId = pick.getAttribute('data-media-pick-id') || '';
      var item = (mediaPickerCache || []).find(function (row) { return row.media_id === mediaId; });
      if (!item || !mediaPickerTarget) return;
      applyImageSelection(mediaPickerTarget, item);
      closeMediaPicker();
    });

    var search = modal.querySelector('[data-media-picker-search]');
    if (search) {
      search.addEventListener('input', function () {
        renderMediaPickerItems(search.value);
      });
    }

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') closeMediaPicker();
    });

    return modal;
  }

  var mediaPickerTarget = '';
  var mediaPickerCache = null;
  var videoPickerTarget = '';
  var videoPickerCache = null;

  function closeMediaPicker() {
    var modal = document.getElementById('dg-website-media-picker');
    if (!modal) return;
    modal.hidden = true;
    modal.setAttribute('aria-hidden', 'true');
    mediaPickerTarget = '';
  }

  function openMediaPicker(targetField) {
    mediaPickerTarget = targetField;
    var modal = ensureMediaPicker();
    modal.hidden = false;
    modal.setAttribute('aria-hidden', 'false');
    var search = modal.querySelector('[data-media-picker-search]');
    if (search) search.value = '';
    loadMediaPickerItems();
  }

  function loadMediaPickerItems() {
    var body = document.querySelector('[data-media-picker-body]');
    if (!body) return;
    body.innerHTML = '<p class="dg-field-hint">' + dgScriptText('Lade Mediathek …') + '</p>';

    var cfg = window.dgWebsiteBuilder || {};
    var url = cfg.mediaListUrl || '/api/media?action=list';
    fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (res) {
        if (!res.ok) throw new Error(dgScriptText('Liste nicht ladbar'));
        return res.json();
      })
      .then(function (data) {
        var payload = data && data.data ? data.data : data;
        mediaPickerCache = Array.isArray(payload.items) ? payload.items : [];
        renderMediaPickerItems('');
      })
      .catch(function () {
        body.innerHTML = '<p class="dg-field-hint">' + dgScriptText('Mediathek konnte nicht geladen werden. Haben Sie Admin-Rechte?') + '</p>';
      });
  }

  function renderMediaPickerItems(query) {
    var body = document.querySelector('[data-media-picker-body]');
    if (!body) return;
    var items = mediaPickerCache || [];
    var q = String(query || '').trim().toLowerCase();
    if (q) {
      items = items.filter(function (item) {
        var hay = [item.title, item.original_name, item.alt_text, item.media_id].join(' ').toLowerCase();
        return hay.indexOf(q) !== -1;
      });
    }
    if (!items.length) {
      body.innerHTML = '<p class="dg-field-hint">' + dgScriptText('Keine Bilder gefunden. Laden Sie welche unter Media hoch.') + '</p>';
      return;
    }
    var html = '<div class="dg-website-media-picker__grid">';
    items.forEach(function (item) {
      var label = item.title || item.original_name || item.media_id;
      var isSvg = (item.mime_type === 'image/svg+xml') || String(item.extension || '').toLowerCase() === 'svg';
      html += '<button type="button" class="dg-website-media-picker__item" data-media-pick-id="' + escapeHtml(item.media_id) + '" title="' + escapeHtml(label) + '">' +
        '<img src="' + escapeHtml(item.preview_url || item.url) + '" alt="" loading="lazy"' + (isSvg ? ' class="dg-media-thumb--svg"' : '') + '>' +
        '<span>' + escapeHtml(label) + '</span>' +
        '</button>';
    });
    html += '</div>';
    body.innerHTML = html;
  }

  function closeVideoPicker() {
    var modal = document.getElementById('dg-website-video-picker');
    if (!modal) return;
    modal.hidden = true;
    modal.setAttribute('aria-hidden', 'true');
    videoPickerTarget = '';
  }

  function ensureVideoPicker() {
    var modal = document.getElementById('dg-website-video-picker');
    if (modal) return modal;

    modal = document.createElement('div');
    modal.id = 'dg-website-video-picker';
    modal.className = 'dg-modal';
    modal.hidden = true;
    modal.setAttribute('aria-hidden', 'true');
    modal.innerHTML =
      '<div class="dg-modal__backdrop" data-video-picker-close></div>' +
      '<div class="dg-modal__dialog dg-website-media-picker__dialog" role="dialog" aria-modal="true" aria-labelledby="dg-website-video-picker-title">' +
        '<header class="dg-modal__head">' +
          '<h2 id="dg-website-video-picker-title">' + dgScriptText('Videobibliothek') + '</h2>' +
          '<button type="button" class="dg-modal__close" data-video-picker-close aria-label="' + dgScriptText('Schließen') + '">&times;</button>' +
        '</header>' +
        '<div class="dg-website-media-picker__toolbar">' +
          '<label class="dg-field dg-website-media-picker__search"><span class="dg-visually-hidden">' + dgScriptText('Suchen') + '</span>' +
            '<input type="search" placeholder="' + dgScriptText('Suchen …') + '" data-video-picker-search>' +
          '</label>' +
          '<a class="dg-button" href="/app?page=akademie&view=admin" target="_blank" rel="noopener">' + dgScriptText('Zur Akademie') + '</a>' +
        '</div>' +
        '<div class="dg-website-media-picker__body" data-video-picker-body>' +
          '<p class="dg-field-hint">' + dgScriptText('Lade Videobibliothek …') + '</p>' +
        '</div>' +
        '<footer class="dg-modal__foot">' +
          '<button type="button" class="dg-button" data-video-picker-close>' + dgScriptText('Abbrechen') + '</button>' +
        '</footer>' +
      '</div>';
    document.body.appendChild(modal);

    modal.addEventListener('click', function (event) {
      if (event.target.closest('[data-video-picker-close]')) {
        closeVideoPicker();
        return;
      }
      var pick = event.target.closest('[data-video-pick-id]');
      if (!pick) return;
      var videoId = pick.getAttribute('data-video-pick-id') || '';
      var item = (videoPickerCache || []).find(function (row) { return row.id === videoId; });
      if (!item || !videoPickerTarget) return;
      applyVideoSelection(videoPickerTarget, item);
      closeVideoPicker();
    });

    var search = modal.querySelector('[data-video-picker-search]');
    if (search) {
      search.addEventListener('input', function () {
        renderVideoPickerItems(search.value);
      });
    }

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') closeVideoPicker();
    });

    return modal;
  }

  function openVideoPicker(targetField) {
    videoPickerTarget = targetField;
    var modal = ensureVideoPicker();
    modal.hidden = false;
    modal.setAttribute('aria-hidden', 'false');
    var search = modal.querySelector('[data-video-picker-search]');
    if (search) search.value = '';
    loadVideoPickerItems();
  }

  function loadVideoPickerItems() {
    var body = document.querySelector('[data-video-picker-body]');
    if (!body) return;
    body.innerHTML = '<p class="dg-field-hint">' + dgScriptText('Lade Videobibliothek …') + '</p>';

    var cfg = window.dgWebsiteBuilder || {};
    var url = cfg.videoListUrl || '/api/website-videos?action=list';
    fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (res) {
        if (!res.ok) throw new Error(dgScriptText('Liste nicht ladbar'));
        return res.json();
      })
      .then(function (data) {
        videoPickerCache = Array.isArray(data.items) ? data.items : [];
        renderVideoPickerItems('');
      })
      .catch(function () {
        body.innerHTML = '<p class="dg-field-hint">' + dgScriptText('Videobibliothek konnte nicht geladen werden.') + '</p>';
      });
  }

  function formatVideoDuration(sec) {
    var n = parseInt(sec, 10);
    if (!n || n < 1) return '';
    var m = Math.floor(n / 60);
    var s = n % 60;
    return m + ':' + String(s).padStart(2, '0');
  }

  function renderVideoPickerItems(query) {
    var body = document.querySelector('[data-video-picker-body]');
    if (!body) return;
    var items = videoPickerCache || [];
    var q = String(query || '').trim().toLowerCase();
    if (q) {
      items = items.filter(function (item) {
        var hay = [item.title, item.url, item.source].join(' ').toLowerCase();
        return hay.indexOf(q) !== -1;
      });
    }
    if (!items.length) {
      body.innerHTML = '<p class="dg-field-hint">' + dgScriptText('Keine Videos gefunden. Akademie-Videos unter Akademie → Admin oder MP4 in der Mediathek.') + '</p>';
      return;
    }
    var html = '<div class="dg-website-media-picker__grid dg-website-video-picker__grid">';
    items.forEach(function (item) {
      var label = item.title || dgScriptText('Video');
      var meta = dgScriptText('Mediathek');
      if (item.source === 'academy' || item.source === 'academy-missing') meta = dgScriptText('Akademie');
      if (item.source === 'kern' || item.source === 'kern-missing') meta = dgScriptText('Kern-Katalog');
      if (item.playable === false) meta += ' ' + dgScriptText('· Datei fehlt');
      var dur = formatVideoDuration(item.duration_sec);
      if (dur) meta += ' · ' + dur;
      html += '<button type="button" class="dg-website-media-picker__item dg-website-video-picker__item" data-video-pick-id="' + escapeHtml(item.id) + '" title="' + escapeHtml(label) + '">' +
        '<span class="dg-website-video-picker__icon" aria-hidden="true">▶</span>' +
        '<span>' + escapeHtml(label) + '</span>' +
        '<small>' + escapeHtml(meta) + '</small>' +
        '</button>';
    });
    html += '</div>';
    body.innerHTML = html;
  }

  function applyVideoSelection(targetField, item) {
    var layout = parseLayout();
    var block = findBlock(layout, selected.blockId);
    if (!block) return;
    block[targetField] = item.url || '';
    if (!(block.label || '').trim() && item.title) {
      block.label = item.title;
    }
    persist(layout);
    render();
  }

  function renderInspector() {
    if (!inspector) return;
    closeAdvancedPopover();
    var layout = parseLayout();

    if (selected.blockId) {
      var block = findBlock(layout, selected.blockId);
      if (!block) {
        inspector.innerHTML = '<p class="dg-field-hint">' + dgScriptText('Block nicht gefunden.') + '</p>';
        return;
      }
      var html = '<p class="dg-field-hint">' + escapeHtml(typeLabels[block.type] || block.type) + '</p>';
      html += moveButtons();

      switch (block.type) {
        case 'heading':
          html += textFieldWithCharPicker(dgScriptText('Text'), 'text', block.text);
          var curLevel = normalizeHeadingLevel(block.level);
          var prevForSuggest = null;
          flattenBlocks(layout).some(function (b) {
            if (b.id === block.id) return true;
            if (b.type === 'heading') prevForSuggest = b;
            return false;
          });
          var suggested = suggestHeadingLevel(prevForSuggest, layout, block.id);
          html += '<label class="dg-field"><span>' + dgScriptText('Überschriften-Ebene') + '</span><select name="level">';
          HEADING_LEVELS.forEach(function (lv) {
            var label = lv.toUpperCase();
            if (lv === 'h1') label += ' ' + dgScriptText('— Seitentitel');
            html += '<option value="' + lv + '"' + (curLevel === lv ? ' selected' : '') + '>' + label + '</option>';
          });
          html += '</select></label>';
          if (suggested !== curLevel) {
            html += '<p class="dg-field-hint">' + dgScriptText('Vorschlag (Suchmaschinen):') + ' <strong>' + suggested.toUpperCase() + '</strong> ' +
              '<button type="button" class="dg-button dg-button--small" data-apply-heading-suggest="' +
              escapeHtml(suggested) + '">' + dgScriptText('Übernehmen') + '</button></p>';
          } else {
            html += '<p class="dg-field-hint">' + dgScriptText('Ebene passt zum üblichen Aufbau (eine H1, danach ohne Sprung).') + '</p>';
          }
          headingSeoHints(layout, block).forEach(function (hint) {
            html += '<p class="dg-field-hint">' + escapeHtml(hint) + '</p>';
          });
          var sizePreset = normalizeHeadingSizePreset(block.size_preset);
          html += '<label class="dg-field"><span>' + dgScriptText('Textgröße') + '</span><select name="size_preset">' +
            '<option value=""' + (sizePreset === '' ? ' selected' : '') + '>' + dgScriptText('Standard (für diese Ebene)') + '</option>' +
            '<option value="large"' + (sizePreset === 'large' ? ' selected' : '') + '>' + dgScriptText('Groß (125 %)') + '</option>' +
            '<option value="medium"' + (sizePreset === 'medium' ? ' selected' : '') + '>' + dgScriptText('Mittel (100 %)') + '</option>' +
            '<option value="small"' + (sizePreset === 'small' ? ' selected' : '') + '>' + dgScriptText('Klein (80 %)') + '</option>' +
            '<option value="custom"' + (sizePreset === 'custom' ? ' selected' : '') + '>' + dgScriptText('Eigene Größe') + '</option>' +
            '</select></label>';
          if (sizePreset === 'custom') {
            var sizeUnit = String(block.font_size_unit || '%').toLowerCase() === 'px' ? 'px' : '%';
            html += '<div class="dg-form-grid">' +
              '<label class="dg-field"><span>' + dgScriptText('Wert') + '</span><input type="number" name="font_size" min="1" max="500" step="any" value="' +
              escapeHtml(String(block.font_size || '')) + '"></label>' +
              '<label class="dg-field"><span>' + dgScriptText('Einheit') + '</span><select name="font_size_unit">' +
              '<option value="%"' + (sizeUnit === '%' ? ' selected' : '') + '>' + dgScriptText('% der Ebenen-Größe') + '</option>' +
              '<option value="px"' + (sizeUnit === 'px' ? ' selected' : '') + '>' + dgScriptText('Pixel (px)') + '</option>' +
              '</select></label></div>' +
              '<p class="dg-field-hint">' + dgScriptText('Prozent bezieht sich auf die Standardgröße von') + ' ' + curLevel.toUpperCase() + '.</p>';
          }
          break;
        case 'list':
          var inspectorListType = normalizeListType(block.list_type);
          html += textareaHtml(dgScriptText('Einträge (eine Zeile je Punkt)'), 'items', block.items || '', 8);
          html += '<label class="dg-field"><span>' + dgScriptText('Listentyp') + '</span><select name="list_type">' +
            '<option value="ul"' + (inspectorListType === 'ul' ? ' selected' : '') + '>' + dgScriptText('Aufzählung') + '</option>' +
            '<option value="ol"' + (inspectorListType === 'ol' ? ' selected' : '') + '>' + dgScriptText('Nummeriert') + '</option>' +
            '</select></label>';
          html += listMarkerSelectHtml(inspectorListType, block.marker);
          if (normalizeListMarker(inspectorListType, block.marker) === 'image') {
            html += fieldHtml(dgScriptText('Marker-Bild (URL)'), 'marker_image', block.marker_image || '');
            html += imageUploadHtml('marker_image');
            html += '<p class="dg-field-hint">' + dgScriptText('Kleines Bild als Aufzählungszeichen (Mediathek oder Upload). Empfohlen: quadratisch, ca. 32–64 px.') + '</p>';
          }
          html += '<p class="dg-field-hint">' + dgScriptText('Jede Zeile wird als eigener Listenpunkt ausgegeben. **Fett** und [Link](https://…) sind wie im Textblock möglich.') + '</p>';
          break;
        case 'image':
          html += fieldHtml(dgScriptText('Bild-URL'), 'src', block.src);
          html += imageUploadHtml('src');
          html += fieldHtml(dgScriptText('Alternativtext'), 'alt', block.alt);
          break;
        case 'button':
          html += textFieldWithCharPicker(dgScriptText('Beschriftung'), 'label', block.label || block.text);
          html += fieldHtml(dgScriptText('Link'), 'url', block.url);
          html += '<label class="dg-field">' + dgScriptText('Plattform') + '<select name="platform">'
            + '<option value=""' + (!block.platform ? ' selected' : '') + '>—</option>'
            + '<option value="android"' + (block.platform === 'android' ? ' selected' : '') + '>Android</option>'
            + '<option value="ios"' + (block.platform === 'ios' ? ' selected' : '') + '>Apple</option>'
            + '<option value="windows"' + (block.platform === 'windows' ? ' selected' : '') + '>Windows</option>'
            + '</select></label>';
          html += '<label class="dg-field dg-field--inline"><span>'
            + '<input type="checkbox" name="pending" value="1"' + (block.pending || !String(block.url || '').trim() || String(block.url || '').toLowerCase() === 'pending' ? ' checked' : '') + '> '
            + dgScriptText('Öffentlich unsichtbar (kein Store-Link)') + '</span></label>';
          html += '<p class="dg-field-hint">' + dgScriptText('Apple-/Android-Buttons ohne Link bleiben auf der Website unsichtbar, bis die URL gesetzt und „unsichtbar“ aus ist.') + '</p>';
          break;
        case 'spacer':
          html += fieldHtml(dgScriptText('Höhe (px)'), 'height', String(block.height || 24), 'type="number" min="8" max="160"');
          break;
        case 'video':
          html += fieldHtml(dgScriptText('Label (optional)'), 'label', block.label);
          html += fieldHtml(dgScriptText('Video-URL (YouTube, Vimeo oder MP4)'), 'url', block.url);
          html += videoPickerHtml('url');
          html += fieldHtml(dgScriptText('Beschriftung unter dem Video'), 'caption', block.caption);
          html += '<p class="dg-field-hint">' + dgScriptText('Akademie-Videos über „Aus Videobibliothek“ — oder URL manuell eintragen.') + '</p>';
          break;
        case 'online_booking':
          html += '<p class="dg-field-hint">' + dgScriptText('Systemblock: zeigt das öffentliche Buchungsformular. Auf Terminkalender-Seiten bitte nicht entfernen.') + '</p>';
          break;
        case 'price_list':
          html += '<p class="dg-field-hint">' + dgScriptText('Systemblock: zeigt aktive Artikel und Leistungen live aus dem Katalog.') + ' '
            + dgScriptText('Gruppierung nach Kalender-Bereich; ohne Bereich in Tabellen „Artikel“ und „Leistungen“.') + ' '
            + dgScriptText('Änderungen im CRM erscheinen automatisch auf der Website.') + '</p>';
          break;
        case 'divider':
          html += '<label class="dg-field"><span>' + dgScriptText('Stil') + '</span><select name="style">' +
            '<option value="solid"' + (block.style === 'solid' ? ' selected' : '') + '>' + dgScriptText('Durchgezogen') + '</option>' +
            '<option value="dashed"' + (block.style === 'dashed' ? ' selected' : '') + '>' + dgScriptText('Gestrichelt') + '</option>' +
            '<option value="dotted"' + (block.style === 'dotted' ? ' selected' : '') + '>' + dgScriptText('Gepunktet') + '</option>' +
            '</select></label>';
          html += fieldHtml(dgScriptText('Farbe'), 'color', block.color || '#ddd', 'type="color"');
          break;
        case 'html':
          html += textareaHtml(dgScriptText('HTML-Code'), 'code', block.code, 8);
          break;
        case 'contact':
          html += '<p class="dg-field-hint">' + dgScriptText('Dieses klassische Kontaktformular wird beim Speichern der Seite automatisch in einen Formular-Block überführt.') + '</p>';
          html += fieldHtml(dgScriptText('Empfänger-E-Mail'), 'email', block.email, 'type="email"');
          html += fieldHtml(dgScriptText('Betreff'), 'subject', block.subject);
          break;
        case 'form':
          html += '<label class="dg-field"><span>' + dgScriptText('Formular') + '</span><select name="form_id">';
          html += '<option value="0">' + dgScriptText('— Bitte wählen —') + '</option>';
          var forms = (window.dgWebsiteBuilder && window.dgWebsiteBuilder.forms) || [];
          forms.forEach(function (f) {
            html += '<option value="' + escapeHtml(String(f.id)) + '"' + (String(block.form_id) === String(f.id) ? ' selected' : '') + '>'
              + escapeHtml(f.title || ('#' + f.id)) + '</option>';
          });
          html += '</select></label>';
          html += '<p class="dg-field-hint"><a href="/app?page=website-formulare" target="_blank" rel="noopener">' + dgScriptText('Formulare verwalten') + '</a></p>';
          break;
        case 'gallery':
          var imgs = block.images || [];
          html += '<p class="dg-field-hint">' + dgScriptTpl('{count} Bilder', { count: imgs.length }) + '</p>';
          html += '<label class="dg-field"><span>' + dgScriptText('Bild hinzufügen (URL)') + '</span>' +
            '<input name="gallery_add_url" placeholder="https://...">' +
            '</label>';
          html += imageUploadHtml('gallery_add');
          html += '<button type="button" class="dg-button" data-gallery-add style="margin-top:4px;">' + dgScriptText('Bild hinzufügen') + '</button>';
          if (imgs.length) {
            html += '<div style="margin-top:8px;">';
            imgs.forEach(function (img, i) {
              html += '<div style="display:flex;gap:4px;align-items:center;margin-bottom:4px;">' +
                '<img src="' + escapeHtml(img.src) + '" style="width:40px;height:30px;object-fit:cover;border-radius:3px;">' +
                '<span style="flex:1;font-size:0.85em;overflow:hidden;text-overflow:ellipsis;">' + escapeHtml(img.src.split('/').pop()) + '</span>' +
                '<button type="button" class="dg-button dg-button--danger" data-gallery-remove="' + i + '" style="padding:2px 6px;font-size:0.8em;">×</button>' +
                '</div>';
            });
            html += '</div>';
          }
          break;
        default:
          html += textFieldWithCharPicker(dgScriptText('Text'), 'text', block.text, { textarea: true, rows: 6 });
          html += '<label class="dg-field dg-field--inline"><span>' +
            '<input type="checkbox" name="quote" value="1"' + (block.quote ? ' checked' : '') + '> ' + dgScriptText('Als Zitat darstellen') + '' +
            '</span></label>';
      }

      var protectBooking = builderCfg.isOnlineBookingPage && block.type === 'online_booking';
      html += advancedButtonHtml(block);
      if (!protectBooking) {
        html += '<div class="dg-form-actions dg-website-inspector-actions">' +
          '<button type="button" class="dg-button dg-button--danger" data-remove-block>' + dgScriptText('Block entfernen') + '</button>' +
          '</div>';
      }
      inspector.innerHTML = html;
      return;
    }
    if (selected.colId) {
      var colPosHint = findColumnPosition(layout, selected.colId);
      var colBlockCount = colPosHint && colPosHint.col.blocks ? colPosHint.col.blocks.length : 0;
      var rowColCount = colPosHint && colPosHint.row.columns ? colPosHint.row.columns.length : 0;
      var colHint = colBlockCount
        ? (colBlockCount === 1 ? dgScriptTpl('Spalte ausgewählt ({count} Block). Plus nutzen oder links einen Block wählen.', { count: colBlockCount }) : dgScriptTpl('Spalte ausgewählt ({count} Blöcke). Plus nutzen oder links einen Block wählen.', { count: colBlockCount }))
        : dgScriptText('Leere Spalte ausgewählt. Plus in der Mitte nutzen oder links einen Block wählen.');
      var colRemoveLabel = rowColCount <= 1
        ? dgScriptText('Spalte entfernen (entfernt auch die Zeile)')
        : dgScriptText('Spalte entfernen');
      inspector.innerHTML = pageStyleInspectorHtml() +
        '<h3 class="dg-subsection-title">' + dgScriptText('Spalte') + '</h3>' +
        '<p class="dg-field-hint">' + escapeHtml(colHint) + '</p>' +
        '<div class="dg-form-actions dg-website-inspector-actions">' +
        '<button type="button" class="dg-button dg-button--danger" data-remove-col>' + escapeHtml(colRemoveLabel) + '</button>' +
        (rowColCount > 1
          ? '<button type="button" class="dg-button dg-button--ghost" data-remove-row>' + dgScriptText('Ganze Zeile entfernen') + '</button>'
          : '') +
        '</div>';
      return;
    }
    inspector.innerHTML = pageStyleInspectorHtml() +
      '<p class="dg-field-hint" style="margin-top:12px;">' + dgScriptText('Oder einen Block bzw. eine Spalte in der Vorschau auswählen.') + '</p>';
  }

  function ensureSelection(layout) {
    if (selected.colId && findColumn(layout, selected.colId)) return;
    var firstRow = layout.rows[0];
    var firstCol = firstRow && firstRow.columns ? firstRow.columns[0] : null;
    selected = {
      type: firstCol ? 'column' : '',
      rowId: firstRow ? firstRow.id : '',
      colId: firstCol ? firstCol.id : '',
      blockId: '',
    };
  }

  function applyHeadingSuggestion(layout, block, afterBlockId, beforeBlockId, beforeColId) {
    if (!block || block.type !== 'heading') return block;
    var prev = findPreviousHeadingForInsert(layout, afterBlockId || '', beforeBlockId || '', beforeColId || '');
    block.level = suggestHeadingLevel(prev, layout, block.id);
    return block;
  }

  function insertBlockAt(layout, type) {
    var block = defaultBlock(type);
    var slot = pendingInsert;

    if (slot && (slot.mode === 'block-before' || slot.mode === 'block-after') && slot.blockId) {
      var pos = findBlockPosition(layout, slot.blockId);
      if (pos) {
        var at = slot.mode === 'block-before' ? pos.index : pos.index + 1;
        if (slot.mode === 'block-after') {
          applyHeadingSuggestion(layout, block, slot.blockId, '', '');
        } else {
          applyHeadingSuggestion(layout, block, '', slot.blockId, '');
        }
        pos.col.blocks.splice(at, 0, block);
        selected = { type: 'block', rowId: pos.row.id, colId: pos.col.id, blockId: block.id };
        pendingInsert = null;
        return block;
      }
    }

    if (slot && slot.mode === 'block-into' && slot.colId) {
      var colInto = findColumn(layout, slot.colId);
      var colPos = findColumnPosition(layout, slot.colId);
      if (colInto) {
        colInto.blocks = colInto.blocks || [];
        var lastInCol = colInto.blocks.length ? colInto.blocks[colInto.blocks.length - 1] : null;
        if (lastInCol) {
          applyHeadingSuggestion(layout, block, lastInCol.id, '', '');
        } else {
          applyHeadingSuggestion(layout, block, '', '', colInto.id);
        }
        colInto.blocks.push(block);
        selected = {
          type: 'block',
          rowId: colPos ? colPos.row.id : selected.rowId,
          colId: colInto.id,
          blockId: block.id,
        };
        pendingInsert = null;
        return block;
      }
    }

    // Palette click with selected block: insert after selection
    if (selected.blockId) {
      var afterPos = findBlockPosition(layout, selected.blockId);
      if (afterPos) {
        applyHeadingSuggestion(layout, block, selected.blockId, '', '');
        afterPos.col.blocks.splice(afterPos.index + 1, 0, block);
        selected = { type: 'block', rowId: afterPos.row.id, colId: afterPos.col.id, blockId: block.id };
        pendingInsert = null;
        return block;
      }
    }

    ensureSelection(layout);
    var col = findColumn(layout, selected.colId);
    if (!col) return null;
    col.blocks = col.blocks || [];
    var lastBlock = col.blocks.length ? col.blocks[col.blocks.length - 1] : null;
    if (lastBlock) {
      applyHeadingSuggestion(layout, block, lastBlock.id, '', '');
    } else {
      applyHeadingSuggestion(layout, block, '', '', col.id);
    }
    col.blocks.push(block);
    selected.blockId = block.id;
    selected.type = 'block';
    pendingInsert = null;
    return block;
  }

  function insertColumnBeside(layout, refColId, side) {
    var pos = findColumnPosition(layout, refColId);
    if (!pos) return null;
    var newCol = { id: uid('col'), width: 6, blocks: [] };
    var at = side === 'before' ? pos.colIndex : pos.colIndex + 1;
    pos.row.columns.splice(at, 0, newCol);
    redistributeWidths(pos.row.columns);
    selected = { type: 'column', rowId: pos.row.id, colId: newCol.id, blockId: '' };
    pendingInsert = { mode: 'block-into', colId: newCol.id, rowId: pos.row.id };
    return newCol;
  }

  function insertRowBeside(layout, refRowId, side, widths) {
    widths = widths || [12];
    var rowIndex = -1;
    layout.rows.forEach(function (row, i) {
      if (row.id === refRowId) rowIndex = i;
    });
    if (rowIndex < 0) return null;
    var row = {
      id: uid('row'),
      columns: widths.map(function (width) {
        return { id: uid('col'), width: width, blocks: [] };
      }),
    };
    var at = side === 'before' ? rowIndex : rowIndex + 1;
    layout.rows.splice(at, 0, row);
    selected = { type: 'column', rowId: row.id, colId: row.columns[0].id, blockId: '' };
    pendingInsert = { mode: 'block-into', colId: row.columns[0].id, rowId: row.id };
    return row;
  }

  function closeInsertMenus() {
    canvas.querySelectorAll('[data-insert-menu]').forEach(function (el) {
      el.hidden = true;
    });
  }

  function openInsertMenu(plusBtn) {
    closeInsertMenus();
    var wrap = plusBtn.closest('[data-plus-wrap]') || plusBtn.parentElement;
    var menu = wrap && wrap.querySelector('[data-insert-menu]');
    if (!menu) {
      // row-gap plus buttons have no wrap menu — create floating one
      return false;
    }
    menu.hidden = false;
    return true;
  }

  function uploadImage(file, callback) {
    var formData = new FormData();
    formData.append('file', file);
    formData.append('_csrf', document.querySelector('input[name="_csrf"]')?.value || '');
    formData.append('website_image_upload', '1');

    var xhr = new XMLHttpRequest();
    xhr.open('POST', '/app?page=website-seite-form&action=upload', true);
    xhr.onload = function () {
      if (xhr.status === 200) {
        try {
          var resp = JSON.parse(xhr.responseText);
          if (resp.url) callback(resp.url, resp);
        } catch (e) { /* ignore parse errors */ }
      }
    };
    xhr.send(formData);
  }

  // ── Canvas click / plus ───────────────────────────────────────

  canvas.addEventListener('click', function (event) {
    if (readOnly) return;

    var insertTypeBtn = event.target.closest('[data-insert-type]');
    if (insertTypeBtn) {
      event.preventDefault();
      event.stopPropagation();
      var layout = parseLayout();
      var type = insertTypeBtn.getAttribute('data-insert-type');
      insertBlockAt(layout, type);
      persist(layout);
      closeInsertMenus();
      render();
      return;
    }

    var plus = event.target.closest('[data-insert-at]');
    if (plus) {
      event.preventDefault();
      event.stopPropagation();
      var mode = plus.getAttribute('data-insert-at');
      var layout2 = parseLayout();

      if (mode === 'col-before' || mode === 'col-after') {
        var refCol = plus.getAttribute('data-col-id');
        if (!refCol && plus.getAttribute('data-block-id')) {
          var bpos = findBlockPosition(layout2, plus.getAttribute('data-block-id'));
          refCol = bpos ? bpos.col.id : '';
        }
        if (refCol) {
          insertColumnBeside(layout2, refCol, mode === 'col-before' ? 'before' : 'after');
          persist(layout2);
          render();
          // immediately open block picker via pending + palette hint
          return;
        }
      }

      if (mode === 'row-before' || mode === 'row-after') {
        var refRow = plus.getAttribute('data-row-id');
        if (refRow) {
          insertRowBeside(layout2, refRow, mode === 'row-before' ? 'before' : 'after', [12]);
          persist(layout2);
          render();
          return;
        }
      }

      // block-before / block-after / block-into → show type menu
      pendingInsert = {
        mode: mode,
        blockId: plus.getAttribute('data-block-id') || '',
        colId: plus.getAttribute('data-col-id') || '',
        rowId: plus.getAttribute('data-row-id') || '',
      };
      if (!openInsertMenu(plus)) {
        // row gap: no menu — use palette
        updatePaletteHint();
        return;
      }
      updatePaletteHint();
      return;
    }

    var blockEl = event.target.closest('[data-block-id]');
    var colEl = event.target.closest('[data-col-id]');
    var rowEl = event.target.closest('[data-row-id]');
    pendingInsert = null;
    closeInsertMenus();
    if (blockEl && !event.target.closest('[data-plus-wrap]')) {
      selected = {
        type: 'block',
        rowId: rowEl ? rowEl.getAttribute('data-row-id') : '',
        colId: colEl ? colEl.getAttribute('data-col-id') : '',
        blockId: blockEl.getAttribute('data-block-id'),
      };
    } else if (colEl) {
      selected = {
        type: 'column',
        rowId: rowEl ? rowEl.getAttribute('data-row-id') : '',
        colId: colEl.getAttribute('data-col-id'),
        blockId: '',
      };
    }
    render();
  });

  // ── Builder palette / inspector actions ───────────────────────

  builder.addEventListener('click', function (event) {
    if (readOnly) return;

    var addBlock = event.target.closest('[data-add-block]');
    var insertPatternBtn = event.target.closest('[data-insert-pattern]');
    var addRow = event.target.closest('[data-add-row]');
    var removeBlock = event.target.closest('[data-remove-block]');
    var removeCol = event.target.closest('[data-remove-col]');
    var removeRow = event.target.closest('[data-remove-row]');
    var moveBlock = event.target.closest('[data-move-block]');
    var galleryAdd = event.target.closest('[data-gallery-add]');
    var galleryRemove = event.target.closest('[data-gallery-remove]');
    var layout = parseLayout();

    if (insertPatternBtn) {
      insertPatternRows(layout, insertPatternBtn.getAttribute('data-insert-pattern') || '');
      persist(layout);
      render();
      return;
    }

    var editPageStyle = event.target.closest('[data-edit-page-style]');
    if (editPageStyle) {
      event.preventDefault();
      selected = { type: '', rowId: '', colId: '', blockId: '' };
      pendingInsert = null;
      closeInsertMenus();
      render();
      return;
    }

    if (addBlock) {
      var type = addBlock.getAttribute('data-add-block');
      if (!layout.rows.length) {
        layout.rows.push({
          id: uid('row'),
          columns: [{ id: uid('col'), width: 12, blocks: [] }],
        });
        selected = {
          type: 'column',
          rowId: layout.rows[0].id,
          colId: layout.rows[0].columns[0].id,
          blockId: '',
        };
      }
      insertBlockAt(layout, type);
      persist(layout);
      render();
      return;
    }

    if (addRow) {
      var widths = (addRow.getAttribute('data-add-row') || '12').split('-').map(function (n) {
        return parseInt(n, 10) || 12;
      });
      var insertIndex = layout.rows.length;
      if (selected.rowId) {
        layout.rows.forEach(function (row, i) {
          if (row.id === selected.rowId) insertIndex = i + 1;
        });
      }
      var row = {
        id: uid('row'),
        columns: widths.map(function (width) {
          return { id: uid('col'), width: width, blocks: [] };
        }),
      };
      layout.rows.splice(insertIndex, 0, row);
      selected = { type: 'column', rowId: row.id, colId: row.columns[0].id, blockId: '' };
      pendingInsert = null;
      persist(layout);
      render();
      return;
    }

    if (removeBlock && selected.blockId) {
      var doomed = findBlock(layout, selected.blockId);
      if (doomed && doomed.type === 'online_booking' && builderCfg.isOnlineBookingPage) {
        window.alert(dgScriptText('Der Block Online-Terminbuchung kann auf dieser Seite nicht entfernt werden.'));
        return;
      }
      layout.rows.forEach(function (row) {
        (row.columns || []).forEach(function (col) {
          col.blocks = (col.blocks || []).filter(function (block) {
            return block.id !== selected.blockId;
          });
        });
      });
      selected.blockId = '';
      persist(layout);
      render();
      return;
    }

    if (removeCol && selected.colId) {
      var colPos = findColumnPosition(layout, selected.colId);
      if (!colPos) return;
      var colBlocks = colPos.col.blocks || [];
      if (builderCfg.isOnlineBookingPage) {
        var hasProtected = colBlocks.some(function (block) {
          return block && block.type === 'online_booking';
        });
        if (hasProtected) {
          window.alert(dgScriptText('Diese Spalte enthält die Online-Terminbuchung und kann auf dieser Seite nicht entfernt werden.'));
          return;
        }
      }
      if (colBlocks.length && !window.confirm(dgScriptTpl(colBlocks.length === 1 ? 'Spalte mit {count} Block wirklich entfernen?' : 'Spalte mit {count} Blöcken wirklich entfernen?', { count: colBlocks.length }))) {
        return;
      }
      if (colPos.row.columns.length <= 1) {
        layout.rows = layout.rows.filter(function (r) {
          return r.id !== colPos.row.id;
        });
        selected = { type: '', rowId: '', colId: '', blockId: '' };
      } else {
        colPos.row.columns.splice(colPos.colIndex, 1);
        redistributeWidths(colPos.row.columns);
        var nextCol = colPos.row.columns[Math.min(colPos.colIndex, colPos.row.columns.length - 1)];
        selected = {
          type: 'column',
          rowId: colPos.row.id,
          colId: nextCol ? nextCol.id : '',
          blockId: '',
        };
      }
      persist(layout);
      render();
      return;
    }

    if (removeRow && selected.rowId) {
      var rowToRemove = null;
      layout.rows.forEach(function (row) {
        if (row.id === selected.rowId) rowToRemove = row;
      });
      if (builderCfg.isOnlineBookingPage && rowToRemove) {
        var rowHasProtected = (rowToRemove.columns || []).some(function (col) {
          return (col.blocks || []).some(function (block) {
            return block && block.type === 'online_booking';
          });
        });
        if (rowHasProtected) {
          window.alert(dgScriptText('Diese Zeile enthält die Online-Terminbuchung und kann auf dieser Seite nicht entfernt werden.'));
          return;
        }
      }
      layout.rows = layout.rows.filter(function (row) {
        return row.id !== selected.rowId;
      });
      selected = { type: '', rowId: '', colId: '', blockId: '' };
      persist(layout);
      render();
      return;
    }

    if (moveBlock && selected.blockId) {
      var dir = moveBlock.getAttribute('data-move-block');
      var pos = findBlockPosition(layout, selected.blockId);
      if (!pos) return;
      var blocks = pos.col.blocks;
      var idx = pos.index;
      var newIdx = dir === 'up' ? idx - 1 : idx + 1;
      if (newIdx < 0 || newIdx >= blocks.length) return;
      var tmp = blocks[idx];
      blocks[idx] = blocks[newIdx];
      blocks[newIdx] = tmp;
      persist(layout);
      render();
      return;
    }

    if (galleryAdd && selected.blockId) {
      var gBlock = findBlock(layout, selected.blockId);
      if (!gBlock || gBlock.type !== 'gallery') return;
      gBlock.images = gBlock.images || [];
      var urlInput = inspector.querySelector('[name="gallery_add_url"]');
      var url = urlInput ? urlInput.value.trim() : '';
      if (url) {
        gBlock.images.push({ src: url, alt: '' });
        persist(layout);
        render();
      }
      return;
    }

    if (galleryRemove && selected.blockId) {
      var gIdx = parseInt(galleryRemove.getAttribute('data-gallery-remove'), 10);
      var gBlock2 = findBlock(layout, selected.blockId);
      if (!gBlock2 || gBlock2.type !== 'gallery') return;
      gBlock2.images = gBlock2.images || [];
      gBlock2.images.splice(gIdx, 1);
      persist(layout);
      render();
      return;
    }
  });

  if (inspector) {
    inspector.addEventListener('focusin', function (event) {
      var field = event.target;
      if (!field || !field.name) return;
      if (field.tagName === 'TEXTAREA') {
        rememberCharPickerSelection(field);
        return;
      }
      if (field.tagName !== 'INPUT') return;
      var inputType = String(field.type || 'text').toLowerCase();
      if (inputType !== 'text' && inputType !== 'search') return;
      rememberCharPickerSelection(field);
    });

    inspector.addEventListener('keyup', function (event) {
      var field = event.target;
      if (field && (field.tagName === 'INPUT' || field.tagName === 'TEXTAREA') && field.name) {
        rememberCharPickerSelection(field);
      }
    });

    inspector.addEventListener('mouseup', function (event) {
      var field = event.target;
      if (field && (field.tagName === 'INPUT' || field.tagName === 'TEXTAREA') && field.name) {
        rememberCharPickerSelection(field);
      }
    });

    inspector.addEventListener('mousedown', function (event) {
      if (event.target.closest('[data-char-picker-toggle], [data-char-insert], .dg-website-char-picker__menu, [data-format-bold], [data-format-link]')) {
        var active = document.activeElement;
        if (active && inspector.contains(active) && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA')) {
          rememberCharPickerSelection(active);
        }
        event.preventDefault();
      }
    });

    inspector.addEventListener('input', function (event) {
      var field = event.target;
      var pageStyleField = field.closest('[data-page-style-target][data-page-style-key]');
      if (pageStyleField) {
        if (pageStyleField.type === 'checkbox' || pageStyleField.type === 'radio') return;
        var layoutPs = parseLayout();
        var psTarget = pageStyleField.getAttribute('data-page-style-target');
        var psKey = pageStyleField.getAttribute('data-page-style-key');
        setPageStyleValue(layoutPs, psTarget, psKey, pageStyleField.value);
        persist(layoutPs);
        applyPageStylePreview(layoutPs);
        syncPageStyleFieldPeers(psTarget, psKey, getPageStyleValue(layoutPs, psTarget, psKey));
        return;
      }
      if (!field.name || !selected.blockId) return;
      if (field.type === 'checkbox' || field.type === 'radio') return;
      var layout = parseLayout();
      var block = findBlock(layout, selected.blockId);
      if (!block) return;
      if (field.name === 'form_id') {
        block.form_id = parseInt(field.value, 10) || 0;
      } else {
        block[field.name] = field.value;
      }
      persist(layout);
      render({ keepInspector: true });
    });

    inspector.addEventListener('change', function (event) {
      var pageStyleSelect = event.target.closest('select[data-page-style-target][data-page-style-key]');
      if (pageStyleSelect) {
        var layoutPsCh = parseLayout();
        var psTargetCh = pageStyleSelect.getAttribute('data-page-style-target');
        var psKeyCh = pageStyleSelect.getAttribute('data-page-style-key');
        setPageStyleValue(layoutPsCh, psTargetCh, psKeyCh, pageStyleSelect.value);
        persist(layoutPsCh);
        applyPageStylePreview(layoutPsCh);
        syncPageStyleFieldPeers(psTargetCh, psKeyCh, getPageStyleValue(layoutPsCh, psTargetCh, psKeyCh));
        return;
      }
      var quoteBox = event.target.closest('input[name="quote"][type="checkbox"]');
      if (quoteBox && selected.blockId) {
        var layoutQ = parseLayout();
        var blockQ = findBlock(layoutQ, selected.blockId);
        if (blockQ) {
          if (quoteBox.checked) blockQ.quote = true;
          else delete blockQ.quote;
          persist(layoutQ);
          render({ keepInspector: true });
        }
        return;
      }
      var pendingBox = event.target.closest('input[name="pending"][type="checkbox"]');
      if (pendingBox && selected.blockId) {
        var layoutP = parseLayout();
        var blockP = findBlock(layoutP, selected.blockId);
        if (blockP) {
          if (pendingBox.checked) {
            blockP.pending = true;
            if (!String(blockP.url || '').trim() || String(blockP.url) === '#') {
              blockP.url = 'pending';
            }
          } else {
            delete blockP.pending;
            if (String(blockP.url || '').toLowerCase() === 'pending') {
              blockP.url = '';
            }
          }
          persist(layoutP);
          render({ keepInspector: true });
        }
        return;
      }
      var platformSelect = event.target.closest('select[name="platform"]');
      if (platformSelect && selected.blockId) {
        var layoutPl = parseLayout();
        var blockPl = findBlock(layoutPl, selected.blockId);
        if (blockPl) {
          var pv = String(platformSelect.value || '').trim();
          if (pv) blockPl.platform = pv;
          else delete blockPl.platform;
          persist(layoutPl);
          render({ keepInspector: true });
        }
        return;
      }
      var listSelect = event.target.closest('select[name="list_type"], select[name="marker"]');
      if (listSelect && selected.blockId) {
        var layoutLs = parseLayout();
        var blockLs = findBlock(layoutLs, selected.blockId);
        if (blockLs) {
          if (listSelect.name === 'list_type') {
            blockLs.list_type = normalizeListType(listSelect.value);
            blockLs.marker = normalizeListMarker(blockLs.list_type, blockLs.marker);
            if (blockLs.list_type === 'ol') delete blockLs.marker_image;
          } else {
            blockLs.marker = normalizeListMarker(blockLs.list_type, listSelect.value);
            if (blockLs.marker !== 'image') delete blockLs.marker_image;
          }
          persist(layoutLs);
          render({ keepInspector: true });
        }
        return;
      }
      var headingSelect = event.target.closest('select[name="level"], select[name="size_preset"], select[name="font_size_unit"]');
      if (headingSelect && selected.blockId) {
        var layoutHd = parseLayout();
        var blockHd = findBlock(layoutHd, selected.blockId);
        if (blockHd && blockHd.type === 'heading') {
          if (headingSelect.name === 'level') {
            blockHd.level = normalizeHeadingLevel(headingSelect.value);
          } else if (headingSelect.name === 'size_preset') {
            var sp = normalizeHeadingSizePreset(headingSelect.value);
            if (sp === '') {
              delete blockHd.size_preset;
              delete blockHd.font_size;
              delete blockHd.font_size_unit;
            } else {
              blockHd.size_preset = sp;
              if (sp !== 'custom') {
                delete blockHd.font_size;
                delete blockHd.font_size_unit;
              } else if (!blockHd.font_size_unit) {
                blockHd.font_size_unit = '%';
              }
            }
          } else {
            blockHd.font_size_unit = String(headingSelect.value || '%').toLowerCase() === 'px' ? 'px' : '%';
          }
          persist(layoutHd);
          render();
        }
        return;
      }
      var select = event.target.closest('select[name="form_id"]');
      if (select && selected.blockId) {
        var layout = parseLayout();
        var block = findBlock(layout, selected.blockId);
        if (block) {
          block.form_id = parseInt(select.value, 10) || 0;
          persist(layout);
          render({ keepInspector: true });
        }
      }
      var fileInput = event.target.closest('[data-upload-image]');
      if (!fileInput || !fileInput.files || !fileInput.files[0]) return;
      var targetField = fileInput.getAttribute('data-upload-image');

      uploadImage(fileInput.files[0], function (url, meta) {
        var layout = parseLayout();
        var block = findBlock(layout, selected.blockId);
        if (!block) return;

        if (targetField === 'gallery_add') {
          block.images = block.images || [];
          block.images.push({ src: url, alt: (meta && meta.alt) || '' });
        } else {
          block[targetField] = url;
          if (targetField === 'src' && meta && meta.alt && !(block.alt || '').trim()) {
            block.alt = meta.alt;
          }
        }
        persist(layout);
        render();
      });
    });

    inspector.addEventListener('click', function (event) {
      var clearPageBg = event.target.closest('[data-page-style-clear-bg]');
      if (clearPageBg) {
        event.preventDefault();
        var clearTarget = clearPageBg.getAttribute('data-page-style-clear-bg');
        var layoutClear = parseLayout();
        setPageStyleValue(layoutClear, clearTarget, 'backgroundImage', '');
        persist(layoutClear);
        render({ keepInspector: true });
        return;
      }
      var applySuggest = event.target.closest('[data-apply-heading-suggest]');
      if (applySuggest && selected.blockId) {
        event.preventDefault();
        var layoutSg = parseLayout();
        var blockSg = findBlock(layoutSg, selected.blockId);
        if (blockSg && blockSg.type === 'heading') {
          blockSg.level = normalizeHeadingLevel(applySuggest.getAttribute('data-apply-heading-suggest'));
          persist(layoutSg);
          render();
        }
        return;
      }
      var formatBold = event.target.closest('[data-format-bold]');
      if (formatBold) {
        event.preventDefault();
        var fmtFor = formatBold.closest('[data-format-for]');
        var fmtName = fmtFor ? fmtFor.getAttribute('data-format-for') : 'text';
        applyFormatBold(fmtName || 'text');
        return;
      }
      var formatLink = event.target.closest('[data-format-link]');
      if (formatLink) {
        event.preventDefault();
        var linkFor = formatLink.closest('[data-format-for]');
        var linkName = linkFor ? linkFor.getAttribute('data-format-for') : 'text';
        applyFormatLink(linkName || 'text');
        return;
      }
      var pickerToggle = event.target.closest('[data-char-picker-toggle]');
      if (pickerToggle) {
        event.preventDefault();
        var picker = pickerToggle.closest('[data-char-picker-for]');
        var menu = picker ? picker.querySelector('[data-char-picker-menu]') : null;
        var forName = picker ? picker.getAttribute('data-char-picker-for') : '';
        if (forName) charPickerState.fieldName = forName;
        var wasOpen = menu && !menu.hidden;
        closeAllCharPickerMenus();
        if (menu && !wasOpen) {
          menu.hidden = false;
          pickerToggle.setAttribute('aria-expanded', 'true');
        }
        return;
      }
      var charBtn = event.target.closest('[data-char-insert]');
      if (charBtn) {
        event.preventDefault();
        var ch = charBtn.getAttribute('data-char-insert') || '';
        var pickerFor = charBtn.closest('[data-char-picker-for]');
        if (pickerFor && pickerFor.getAttribute('data-char-picker-for')) {
          charPickerState.fieldName = pickerFor.getAttribute('data-char-picker-for');
        }
        if (ch) insertCharAtCursor(ch);
        return;
      }
      if (!event.target.closest('.dg-website-char-picker')) {
        closeAllCharPickerMenus();
      }
      var advBtn = event.target.closest('[data-open-advanced]');
      if (advBtn) {
        event.preventDefault();
        openAdvancedPopover(advBtn);
        return;
      }
      var pickBtn = event.target.closest('[data-media-pick]');
      if (pickBtn) {
        event.preventDefault();
        openMediaPicker(pickBtn.getAttribute('data-media-pick') || 'src');
        return;
      }
      var videoBtn = event.target.closest('[data-video-pick]');
      if (!videoBtn) return;
      event.preventDefault();
      openVideoPicker(videoBtn.getAttribute('data-video-pick') || 'url');
    });
  }

  if (titleInput && slugInput && !readOnly) {
    slugInput.addEventListener('input', function () {
      slugTouched = true;
      updatePreviewLink();
    });
    titleInput.addEventListener('input', function () {
      if (slugTouched) return;
      slugInput.value = sanitizeSlug(titleInput.value);
      updatePreviewLink();
    });
  }

  // Hint element
  var paletteHint = builder.querySelector('.dg-website-builder__palette .dg-field-hint');
  if (paletteHint) {
    paletteHint.setAttribute('data-palette-hint', '1');
  }

  var patternList = document.getElementById('dg-website-pattern-list');
  if (patternList && builderCfg.patterns) {
    Object.keys(builderCfg.patterns).forEach(function (key) {
      var pattern = builderCfg.patterns[key];
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'dg-website-tool';
      btn.setAttribute('data-insert-pattern', key);
      btn.textContent = pattern.label || key;
      if (pattern.description) {
        btn.title = pattern.description;
      }
      patternList.appendChild(btn);
    });
  }

  updatePreviewLink();
  render();
})();
